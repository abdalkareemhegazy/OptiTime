<?php

namespace App\Http\Controllers\Api;

use App\Actions\Identity\AttemptLoginAction;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\PasswordPolicy;
use App\Services\Identity\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class AuthController extends Controller
{
    private const OTP_TTL_MINUTES = 10;

    private const OTP_MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly SessionService $sessions,
        private readonly PasswordPolicy $passwords,
    ) {}

    /**
     * Sign in with an e-mail, a university number or an employee number.
     *
     * Answers with the signed-in session, or — when the account uses
     * two-factor sign-in — with `requires_2fa` and a challenge token for
     * `POST /auth/2fa/challenge`. The old body (`email` + `password`) is
     * still accepted.
     */
    public function login(Request $request, AttemptLoginAction $attempt): JsonResponse
    {
        $data = $request->validate([
            'identifier' => 'required_without:email|nullable|string|max:190',
            'email' => 'required_without:identifier|nullable|string|max:190',
            'password' => 'required|string|max:191',
        ]);

        $identifier = (string) ($data['identifier'] ?? $data['email'] ?? '');

        return response()->json($attempt->handle($request, $identifier, (string) $data['password']));
    }

    /** Who is signed in: the account, its roles and reach, and its security state. */
    public function me(Request $request): JsonResponse
    {
        return response()->json($this->sessions->payload($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = SessionService::currentToken($user);
        $token?->delete();

        AuditLogger::record(
            action: 'auth.logout',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        return response()->json(['signed_out' => true]);
    }

    /** Ends every session of this account, or every other one. */
    public function logoutAll(Request $request): JsonResponse
    {
        $data = $request->validate(['keep_current' => 'sometimes|boolean']);
        $user = $request->user();
        $current = SessionService::currentToken($user);

        $query = AccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id);
        if (($data['keep_current'] ?? false) && $current) {
            $query->whereKeyNot($current->getKey());
        }
        $ended = $query->delete();

        AuditLogger::record(
            action: 'auth.sessions_ended',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['count' => $ended, 'kept_current' => (bool) ($data['keep_current'] ?? false)],
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        return response()->json(['ended' => $ended]);
    }

    /**
     * Changes the password of the signed-in account.
     *
     * Also the way out of a forced change: it clears `must_change_password`.
     * Every other device is signed out, since a password change is usually a
     * reaction to somebody else knowing the old one.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => PasswordPolicy::rules(),
        ]);
        $user = $request->user();
        if (! Hash::check((string) $request->input('current_password'), (string) $user->password_hash)) {
            throw BusinessRuleException::of('AUTH_CURRENT_PASSWORD_INVALID', 422, errors: [
                'current_password' => [BusinessRuleException::messageFor('AUTH_CURRENT_PASSWORD_INVALID')],
            ]);
        }

        $this->passwords->apply($user, (string) $request->input('password'));
        $this->endOtherSessions($user);

        AuditLogger::record(
            action: 'auth.password_changed',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );

        return response()->json($this->sessions->payload($user->fresh() ?? $user));
    }

    public function requestRegisterOtp(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => PasswordPolicy::rules(),
            'department_id' => 'nullable|uuid|exists:departments,id',
        ]);

        $email = strtolower(trim((string) $payload['email']));
        $this->issueOtp($email, 'register', [
            'full_name' => (string) $payload['full_name'],
            'email' => $email,
            'password_hash' => Hash::make((string) $payload['password']),
            'department_id' => $payload['department_id'] ?? null,
        ]);

        return response()->json(['sent' => true]);
    }

    public function verifyRegisterOtp(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => 'required|email|max:190',
            'otp' => 'required|string|size:6',
        ]);

        $email = strtolower(trim((string) $payload['email']));
        $otpRow = $this->consumeOtpOrFail($email, 'register', (string) $payload['otp']);
        $registration = json_decode((string) $otpRow->payload_json, true);
        if (! is_array($registration)) {
            throw BusinessRuleException::of('AUTH_OTP_INVALID', 422, errors: ['otp' => [BusinessRuleException::messageFor('AUTH_OTP_INVALID')]]);
        }

        $role = Role::query()->where('code', 'student')->firstOrFail();

        $user = DB::transaction(function () use ($registration, $email, $role) {
            if (User::query()->where('email', $email)->exists()) {
                throw BusinessRuleException::of('AUTH_EMAIL_TAKEN', 409, errors: ['email' => [BusinessRuleException::messageFor('AUTH_EMAIL_TAKEN')]]);
            }

            $number = $this->generateUniversityNumber();
            $user = User::query()->create([
                'role_id' => $role->id,
                'department_id' => $registration['department_id'] ?? null,
                'full_name' => $registration['full_name'] ?? '',
                'email' => $email,
                'username' => $number,
                'user_type' => UserType::Student->value,
                'status' => UserStatus::Active->value,
                'password_hash' => $registration['password_hash'] ?? '',
                'password_updated_at' => now(),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            UserSetting::query()->create(['user_id' => $user->id]);
            Student::query()->create([
                'user_id' => $user->id,
                'university_number' => $number,
                'completed_hours' => 0,
                'year_level' => 1,
                'study_status' => 'regular',
            ]);

            return $user;
        });

        $token = $this->sessions->issue($user, $request);

        AuditLogger::record(
            action: 'auth.registered',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $email, 'role' => 'student'],
            request: $request,
            subject: (string) ($user->full_name ?: $email),
        );

        return response()->json($this->sessions->payload($user, $token->plainTextToken));
    }

    /** Always answers the same, so the form cannot be used to find accounts. */
    public function requestForgotPasswordOtp(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => 'required|email|max:190',
        ]);

        $email = strtolower(trim((string) $payload['email']));
        $user = User::query()->where('email', $email)->first();
        if ($user && $user->statusEnum()->allowsAccess()) {
            $this->issueOtp($email, 'forgot_password', ['user_id' => (string) $user->id], quiet: true);
        }

        return response()->json(['sent' => true]);
    }

    /**
     * Sets a new password from an e-mailed code. Also lifts a sign-in lock and
     * signs every device out: whoever held the old password is locked out now.
     */
    public function resetPasswordWithOtp(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'email' => 'required|email|max:190',
            'otp' => 'required|string|size:6',
            'password' => PasswordPolicy::rules(),
        ]);

        $email = strtolower(trim((string) $payload['email']));
        $this->consumeOtpOrFail($email, 'forgot_password', (string) $payload['otp']);

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            throw BusinessRuleException::of('AUTH_OTP_INVALID', 422, errors: ['otp' => [BusinessRuleException::messageFor('AUTH_OTP_INVALID')]]);
        }

        $this->passwords->apply($user, (string) $payload['password']);
        $changes = ['failed_login_attempts' => 0, 'locked_until' => null];
        if ($user->statusEnum() === UserStatus::Locked) {
            $changes['status'] = UserStatus::Active->value;
        }
        $user->forceFill($changes)->save();
        $user->tokens()->delete();

        AuditLogger::record(
            action: 'auth.password_reset',
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $email, 'by' => 'email_code'],
            request: $request,
            subject: (string) ($user->full_name ?: $email),
        );

        return response()->json(['reset' => true]);
    }

    /**
     * Sends a six-digit code. With `$quiet`, a mail failure is reported but not
     * shown, so the forgot-password answer stays the same for every address.
     *
     * @param  array<string, mixed>  $payload
     */
    public function issueOtp(string $email, string $purpose, array $payload, bool $quiet = false): void
    {
        $otp = (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(self::OTP_TTL_MINUTES);

        DB::table('auth_otps')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->delete();

        DB::table('auth_otps')->insert([
            'id' => (string) Str::uuid(),
            'email' => $email,
            'purpose' => $purpose,
            'otp_hash' => Hash::make($otp),
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'attempts' => 0,
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            Mail::raw(
                __('mail.otp.body', ['code' => $otp, 'minutes' => self::OTP_TTL_MINUTES]),
                static function ($message) use ($email, $purpose): void {
                    $message->to($email)->subject(__('mail.otp.subject.'.$purpose));
                }
            );
        } catch (Throwable $e) {
            report($e);
            if (! $quiet) {
                throw BusinessRuleException::of('GEN_MAIL_FAILED', 503);
            }
        }
    }

    private function consumeOtpOrFail(string $email, string $purpose, string $otp): object
    {
        $otpRow = DB::table('auth_otps')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->orderByDesc('created_at')
            ->first();

        if (! $otpRow || now()->greaterThan($otpRow->expires_at)) {
            throw BusinessRuleException::of('AUTH_OTP_EXPIRED', 422, errors: ['otp' => [BusinessRuleException::messageFor('AUTH_OTP_EXPIRED')]]);
        }

        if ((int) $otpRow->attempts >= self::OTP_MAX_ATTEMPTS) {
            DB::table('auth_otps')->where('id', $otpRow->id)->delete();
            throw BusinessRuleException::of('AUTH_OTP_ATTEMPTS_EXCEEDED', 422, errors: ['otp' => [BusinessRuleException::messageFor('AUTH_OTP_ATTEMPTS_EXCEEDED')]]);
        }

        if (! Hash::check($otp, (string) $otpRow->otp_hash)) {
            DB::table('auth_otps')
                ->where('id', $otpRow->id)
                ->update([
                    'attempts' => (int) $otpRow->attempts + 1,
                    'updated_at' => now(),
                ]);

            throw BusinessRuleException::of('AUTH_OTP_INVALID', 422, errors: ['otp' => [BusinessRuleException::messageFor('AUTH_OTP_INVALID')]]);
        }

        DB::table('auth_otps')->where('id', $otpRow->id)->delete();

        return $otpRow;
    }

    private function endOtherSessions(User $user): void
    {
        $current = SessionService::currentToken($user);
        AccessToken::query()
            ->where('tokenable_type', $user->getMorphClass())
            ->where('tokenable_id', $user->id)
            ->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))
            ->delete();
    }

    private function generateUniversityNumber(): string
    {
        do {
            $value = 'STU-'.random_int(100000, 999999);
        } while (
            Student::query()->where('university_number', $value)->exists()
            || User::query()->where('username', $value)->exists()
        );

        return $value;
    }
}

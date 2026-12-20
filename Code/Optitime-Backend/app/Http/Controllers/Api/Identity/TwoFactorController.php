<?php

namespace App\Http\Controllers\Api\Identity;

use App\Actions\Identity\AttemptLoginAction;
use App\Actions\Identity\CompleteSignInAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Identity\SessionService;
use App\Services\Identity\TwoFactorService;
use App\Services\System\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Two-factor sign-in: turning it on and off, the second step of signing in,
 * and confirming who you are before a sensitive action (step-up).
 */
class TwoFactorController extends Controller
{
    /** A secret waits here between "set up" and "confirm". */
    private const PENDING_MINUTES = 15;

    private const CHALLENGE_MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SessionService $sessions,
    ) {}

    /**
     * Starts setting up: a new secret and the link for the authenticator app.
     * Nothing changes on the account until the first code is confirmed.
     */
    public function setup(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            throw BusinessRuleException::of('AUTH_2FA_ALREADY_ENABLED', 409);
        }

        $secret = $this->twoFactor->generateSecret();
        Cache::put($this->pendingKey($user), encrypt($secret), now()->addMinutes(self::PENDING_MINUTES));

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $this->twoFactor->otpauthUri($user, $secret),
            'expires_in' => self::PENDING_MINUTES * 60,
        ]);
    }

    /** Turns it on once the app shows a matching code; hands out recovery codes. */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:10']);
        $user = $request->user();
        if ($user->hasTwoFactorEnabled()) {
            throw BusinessRuleException::of('AUTH_2FA_ALREADY_ENABLED', 409);
        }

        $pending = Cache::get($this->pendingKey($user));
        if (! is_string($pending)) {
            throw BusinessRuleException::of('AUTH_2FA_NOT_STARTED', 409);
        }
        $secret = decrypt($pending);

        if ($this->twoFactor->verify($secret, (string) $data['code']) === null) {
            throw BusinessRuleException::of('AUTH_2FA_INVALID', 422, errors: [
                'code' => [BusinessRuleException::messageFor('AUTH_2FA_INVALID')],
            ]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();
        Cache::forget($this->pendingKey($user));
        // Proving the code just now is as good as confirming identity.
        $this->sessions->markSteppedUp($user);

        $this->audit($request, $user, 'auth.two_factor_enabled');

        return response()->json([
            'recovery_codes' => $codes,
            'session' => $this->sessions->payload($user->fresh() ?? $user),
        ]);
    }

    /** Turns it off. Refused when a role this account holds requires it. */
    public function disable(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            throw BusinessRuleException::of('AUTH_2FA_NOT_ENABLED', 409);
        }
        if ($user->requiresTwoFactor()) {
            throw BusinessRuleException::of('AUTH_2FA_REQUIRED_BY_ROLE', 409);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->audit($request, $user, 'auth.two_factor_disabled');

        return response()->json($this->sessions->payload($user->fresh() ?? $user));
    }

    /** A fresh set of recovery codes; the old ones stop working. */
    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            throw BusinessRuleException::of('AUTH_2FA_NOT_ENABLED', 409);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        $this->audit($request, $user, 'auth.recovery_codes_regenerated');

        return response()->json(['recovery_codes' => $codes]);
    }

    /** How many unused recovery codes are left, without revealing them. */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'enabled' => $user->hasTwoFactorEnabled(),
            'required' => $user->requiresTwoFactor(),
            'confirmed_at' => $user->two_factor_confirmed_at,
            'recovery_codes_left' => count((array) ($user->two_factor_recovery_codes ?? [])),
        ]);
    }

    /** The second step of signing in: a code from the app, or a recovery code. */
    public function challenge(Request $request, CompleteSignInAction $complete): JsonResponse
    {
        $data = $request->validate([
            'challenge_token' => 'required|string|max:200',
            'code' => 'required_without:recovery_code|nullable|string|max:10',
            'recovery_code' => 'required_without:code|nullable|string|max:40',
        ]);

        $key = AttemptLoginAction::challengeKey((string) $data['challenge_token']);
        $challenge = Cache::get($key);
        $user = is_array($challenge) ? User::query()->find($challenge['user_id'] ?? null) : null;
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            Cache::forget($key);
            throw BusinessRuleException::of('AUTH_2FA_CHALLENGE_EXPIRED', 401);
        }

        $usedRecovery = filled($data['recovery_code'] ?? null);
        $passed = $usedRecovery
            ? $this->twoFactor->useRecoveryCode($user, (string) $data['recovery_code'])
            : $this->twoFactor->verifyForUser($user, (string) $data['code']);

        if (! $passed) {
            $challenge['attempts'] = (int) ($challenge['attempts'] ?? 0) + 1;
            if ($challenge['attempts'] >= self::CHALLENGE_MAX_ATTEMPTS) {
                Cache::forget($key);
            } else {
                Cache::put($key, $challenge, now()->addMinutes((int) SettingsService::value('security.two_factor_challenge_minutes')));
            }
            AttemptLoginAction::recordAttempt($request, (string) ($challenge['identifier'] ?? $user->email), $user, false, '2fa_failed');

            throw BusinessRuleException::of('AUTH_2FA_INVALID', 401, details: [
                'attempts_left' => max(0, self::CHALLENGE_MAX_ATTEMPTS - $challenge['attempts']),
            ]);
        }

        Cache::forget($key);
        $session = $complete->handle(
            $user,
            $request,
            (string) ($challenge['identifier'] ?? $user->email),
            $usedRecovery ? 'recovery_code' : 'totp',
        );
        $this->sessions->markSteppedUp($user);

        if ($usedRecovery) {
            $session['security']['recovery_codes_left'] = count((array) ($user->fresh()?->two_factor_recovery_codes ?? []));
        }

        return response()->json($session);
    }

    /**
     * Confirms who you are for the next few minutes on this device: with a
     * two-factor code (or recovery code) when two-factor sign-in is on, with
     * the password otherwise.
     */
    public function stepUp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'nullable|string|max:10',
            'recovery_code' => 'nullable|string|max:40',
            'password' => 'nullable|string|max:191',
        ]);
        $user = $request->user();

        $passed = match (true) {
            $user->hasTwoFactorEnabled() && filled($data['code'] ?? null) => $this->twoFactor->verifyForUser($user, (string) $data['code']),
            $user->hasTwoFactorEnabled() && filled($data['recovery_code'] ?? null) => $this->twoFactor->useRecoveryCode($user, (string) $data['recovery_code']),
            ! $user->hasTwoFactorEnabled() && filled($data['password'] ?? null) => Hash::check((string) $data['password'], (string) $user->password_hash),
            default => false,
        };

        if (! $passed) {
            throw BusinessRuleException::of('AUTH_STEP_UP_INVALID', 422, details: [
                'method' => $user->hasTwoFactorEnabled() ? 'two_factor' : 'password',
            ]);
        }

        $this->sessions->markSteppedUp($user);

        return response()->json([
            'stepped_up' => true,
            'valid_for' => SessionService::stepUpMinutes() * 60,
        ]);
    }

    private function pendingKey(User $user): string
    {
        return 'two-factor:pending:'.$user->id;
    }

    private function audit(Request $request, User $user, string $action): void
    {
        AuditLogger::record(
            action: $action,
            user: $user,
            entity: User::class,
            entityId: $user->id,
            payload: ['email' => $user->email],
            request: $request,
            subject: (string) ($user->full_name ?: $user->email),
        );
    }
}

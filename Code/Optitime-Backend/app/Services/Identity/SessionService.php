<?php

namespace App\Services\Identity;

use App\Enums\ScopeType;
use App\Exceptions\BusinessRuleException;
use App\Models\AccessToken;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Models\UserRole;
use App\Services\System\SettingsService;
use App\Support\Students\StudentDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\NewAccessToken;

/**
 * Signed-in devices and what the interface is told about the person using one.
 *
 * `payload()` is the single description of a signed-in account the API hands
 * out, after sign-in, from `/auth/me`, and when impersonation starts or stops:
 * the account, every role it holds with that role's reach and permissions, the
 * union of permissions, and the security state the screens must react to.
 */
final class SessionService
{
    /**
     * Issues a token for one device and records which device it is. The
     * account is switched onto the new token, so a payload built right after
     * describes the session just created.
     */
    public function issue(User $user, Request $request, ?User $impersonator = null): NewAccessToken
    {
        $device = self::headerText($request->header('X-Device-Name', ''), 60);

        $token = $user->createToken($device !== '' ? $device : 'web');

        /** @var AccessToken $model */
        $model = $token->accessToken;
        $model->forceFill([
            'ip_address' => Str::limit((string) $request->ip(), 45, ''),
            'user_agent' => self::headerText($request->userAgent(), 255),
            'impersonator_id' => $impersonator?->id,
        ])->save();

        $user->withAccessToken($model);

        return $token;
    }

    /**
     * Header text made safe to store and to send back as JSON.
     *
     * HTTP headers are Latin-1: a browser that puts "Chrome · Windows" in a
     * header sends the middle dot as the single byte 0xB7, which is not UTF-8.
     * Stored as it came, it made MySQL refuse the sign-in outright and made
     * every later answer listing the devices fail to encode. Anything that is
     * not valid UTF-8 is read as Latin-1, and control characters are dropped.
     */
    public static function headerText(mixed $value, int $limit): string
    {
        $text = trim((string) $value);
        if ($text !== '' && ! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);

        return Str::limit(trim($text), $limit, '');
    }

    /** The token the current request came in with, when it is a stored one. */
    public static function currentToken(?User $user): ?AccessToken
    {
        $token = $user?->currentAccessToken();

        return $token instanceof AccessToken ? $token : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $user, ?string $plainToken = null): array
    {
        $user->loadMissing([
            'role.permissions:id,code',
            'instructor',
            'student',
            'department:id,faculty_id,code,name_ar,name_en',
        ]);

        $resolver = PermissionResolver::for($user);
        $permissions = $resolver->codes();
        $roles = $this->roles($user, $resolver);
        $token = self::currentToken($user);
        $impersonator = $token?->impersonator_id ? User::query()->find($token->impersonator_id) : null;

        $primary = $user->role;
        $payload = [
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'name_en' => $user->name_en,
                'email' => $user->email,
                'phone' => $user->phone,
                'username' => $user->username,
                // What the person signs in with besides the e-mail: an
                // employee's number, or a student's university number.
                'employee_number' => $user->employee_number,
                'university_number' => $user->student?->university_number,
                'user_type' => $user->user_type,
                'status' => $user->status,
                'locale' => $user->locale,
                'theme' => $user->theme,
                'avatar_url' => $user->avatar_url,
                'department_id' => $user->department_id,
                'department' => $user->department,
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
                'password_updated_at' => $user->password_updated_at,
                'is_protected' => (bool) $user->is_protected,
                // The role the account opens in, in the shape every screen
                // already reads; its permission list is the account's full set.
                'role' => $primary ? [
                    'id' => $primary->id,
                    'code' => $primary->code,
                    'name_ar' => $primary->name_ar,
                    'name_en' => $primary->name_en,
                    'sidebar_color' => $primary->sidebar_color,
                    'scope_level' => $primary->scope_level,
                    'is_active' => (bool) $primary->is_active,
                    'permissions' => array_map(fn (string $code) => ['code' => $code], $permissions),
                ] : null,
                'instructor' => $user->instructor,
                // Without the student's personal record, which the model keeps hidden.
                'student' => $user->student,
                // "MM-DD", for the greeting on a student's birthday; the year stays on the server.
                'birthday' => StudentDetails::birthday($user->student),
            ],
            'roles' => $roles,
            'permissions' => $permissions,
            'security' => [
                'must_change_password' => (bool) $user->must_change_password,
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'two_factor_required' => $resolver->requiresTwoFactor(),
                'two_factor_setup_required' => $resolver->requiresTwoFactor() && ! $user->hasTwoFactorEnabled(),
            ],
            'impersonator' => $impersonator ? [
                'id' => $impersonator->id,
                'full_name' => $impersonator->full_name,
                'name_en' => $impersonator->name_en,
                'email' => $impersonator->email,
            ] : null,
        ];

        if ($plainToken !== null) {
            $payload['token'] = $plainToken;
        }

        return $payload;
    }

    /** Remembers that the holder of this token confirmed who they are. */
    public function markSteppedUp(User $user): void
    {
        Cache::put($this->stepUpKey($user), now()->timestamp, now()->addMinutes(self::stepUpMinutes()));
    }

    /** When this device last confirmed who it is, while that confirmation still counts. */
    public function steppedUpAt(User $user): ?Carbon
    {
        return $this->hasSteppedUp($user) ? now()->setTimestamp((int) Cache::get($this->stepUpKey($user))) : null;
    }

    /**
     * For an action that asks for step-up only in some cases (a route that
     * always asks uses the `step_up` middleware).
     *
     * @throws BusinessRuleException AUTH_STEP_UP_REQUIRED
     */
    public function assertSteppedUp(User $user): void
    {
        if (! $this->hasSteppedUp($user)) {
            throw BusinessRuleException::of('AUTH_STEP_UP_REQUIRED', 403, details: [
                'method' => $user->hasTwoFactorEnabled() ? 'two_factor' : 'password',
            ]);
        }
    }

    public function hasSteppedUp(User $user): bool
    {
        $at = Cache::get($this->stepUpKey($user));

        return is_int($at) && $at >= now()->subMinutes(self::stepUpMinutes())->timestamp;
    }

    public static function stepUpMinutes(): int
    {
        return max(1, (int) SettingsService::value('security.step_up_minutes'));
    }

    /** One confirmation covers one device, not every device the person uses. */
    private function stepUpKey(User $user): string
    {
        $token = $user->currentAccessToken();
        $tokenPart = $token instanceof AccessToken ? (string) $token->getKey() : ($token instanceof HasAbilities ? 'transient' : 'none');

        return 'step-up:'.$user->id.':'.$tokenPart;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function roles(User $user, PermissionResolver $resolver): array
    {
        $assignments = $resolver->assignments();
        $facultyIds = $assignments->where('scope_type', ScopeType::Faculty->value)->pluck('scope_id')->filter()->all();
        $departmentIds = $assignments->where('scope_type', ScopeType::Department->value)->pluck('scope_id')->filter()->all();
        $faculties = $facultyIds ? Faculty::query()->whereIn('id', $facultyIds)->get(['id', 'code', 'name_ar', 'name_en'])->keyBy('id') : collect();
        $departments = $departmentIds ? Department::query()->whereIn('id', $departmentIds)->get(['id', 'code', 'name_ar', 'name_en', 'faculty_id'])->keyBy('id') : collect();

        return $assignments
            ->map(function (UserRole $assignment) use ($user, $faculties, $departments) {
                $scope = match ($assignment->scope_type) {
                    ScopeType::Faculty->value => $faculties->get($assignment->scope_id),
                    ScopeType::Department->value => $departments->get($assignment->scope_id),
                    default => null,
                };
                $role = $assignment->role;

                return [
                    'assignment_id' => $assignment->id,
                    'role_id' => $role->id,
                    'key' => $role->code,
                    'name_ar' => $role->name_ar,
                    'name_en' => $role->name_en,
                    'color' => $role->sidebar_color,
                    'scope_level' => $role->scope_level,
                    'scope_type' => $assignment->scope_type,
                    'scope_id' => $assignment->scope_id,
                    'scope_code' => $scope?->code,
                    'scope_name_ar' => $scope?->name_ar,
                    'scope_name_en' => $scope?->name_en,
                    'starts_at' => $assignment->starts_at,
                    'ends_at' => $assignment->ends_at,
                    'is_primary' => (string) $role->id === (string) $user->role_id,
                    'permissions' => $role->permissions()->pluck('permissions.code')->sort()->values()->all(),
                ];
            })
            // The role the account opens in comes first.
            ->sortByDesc('is_primary')
            ->values()
            ->all();
    }
}

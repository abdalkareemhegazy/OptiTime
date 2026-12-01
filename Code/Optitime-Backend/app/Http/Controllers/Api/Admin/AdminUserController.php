<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\CourseSectionInstructor;
use App\Models\ScheduleSession;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\AuditLogger;
use App\Services\Identity\AdminGuard;
use App\Services\Identity\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    /** What a list row and a detail carry about the account's roles. */
    private const WITH = [
        'role:id,code,name_ar,name_en,sidebar_color,scope_level,is_active',
        'roleAssignments:id,user_id,role_id,scope_type,scope_id,starts_at,ends_at',
        'roleAssignments.role:id,code,name_ar,name_en,sidebar_color,scope_level,is_active',
    ];

    public function __construct(private readonly PasswordPolicy $passwords) {}

    public function index(): JsonResponse
    {
        return response()->json(
            User::query()
                ->with(self::WITH)
                ->withCount(['sectionAssignments'])
                ->orderByDesc('is_protected')
                ->orderBy('full_name')
                ->get()
                ->map(fn (User $user) => $this->present($user))
                ->values()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => PasswordPolicy::rules(false),
            'role_id' => 'required|uuid|exists:roles,id',
        ]);

        $password = (string) $data['password'];
        $mustChange = (bool) ($data['must_change_password'] ?? false);
        unset($data['password'], $data['must_change_password']);
        $data['user_type'] ??= UserType::Staff->value;
        if (! array_key_exists('status', $data)) {
            $data['status'] = ($data['is_active'] ?? true) ? UserStatus::Active->value : UserStatus::Inactive->value;
        }
        unset($data['is_active']);
        // Set at creation, so the new account is not also told its password
        // "changed" the moment it exists.
        $data['password_hash'] = Hash::make($password);
        $data['password_updated_at'] = now();
        $data['must_change_password'] = $mustChange;

        $user = DB::transaction(function () use ($data) {
            $user = User::query()->create($data);
            UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

            return $user;
        });

        AuditLogger::log($request->user(), 'users.create', User::class, $user->id, ['email' => $user->email], $request);

        return response()->json($this->detailed($user->id), 201);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->detailed($id));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = User::query()->with('role')->findOrFail($id);
        $data = $request->validate($this->rules($id) + [
            'full_name' => 'sometimes|string|max:150',
            'email' => 'sometimes|email|max:190|unique:users,email,'.$id,
            'password' => array_merge(['sometimes'], array_slice(PasswordPolicy::rules(false), 1)),
            'role_id' => 'sometimes|uuid|exists:roles,id',
        ]);

        $newStatus = $this->requestedStatus($data, $user);
        $closing = $newStatus !== null && ! UserStatus::from($newStatus)->allowsAccess();
        $changingRole = array_key_exists('role_id', $data) && (string) $data['role_id'] !== (string) $user->role_id;

        // The founding account is what an installation is guaranteed to be
        // reachable through. Its owner may rename it, move its address and
        // change its password; nobody may switch it off or move it to a role
        // that cannot administer the system.
        if ($user->is_protected && ($closing || $changingRole)) {
            throw BusinessRuleException::of('USR_PROTECTED_ACCOUNT', 422);
        }

        // Nobody may switch off or demote their own account: they would be
        // locked out of the screen they are standing on.
        if ($this->isSelf($request, $user) && ($closing || $changingRole)) {
            throw BusinessRuleException::of('USR_SELF_TARGET', 422);
        }

        // The system must keep at least one administrator who can sign in.
        if (($closing || $changingRole) && AdminGuard::isLastActiveAdmin($user)) {
            throw BusinessRuleException::of('USR_LAST_ADMIN', 422);
        }

        $password = $data['password'] ?? null;
        $mustChange = $data['must_change_password'] ?? null;
        unset($data['password'], $data['must_change_password'], $data['is_active']);
        if ($newStatus !== null) {
            $data['status'] = $newStatus;
        }

        // A password an administrator sets for somebody else is temporary; one
        // they set for themselves is simply their new password.
        $forceChangeByDefault = ! $this->isSelf($request, $user);

        DB::transaction(function () use ($user, $data, $password, $mustChange, $forceChangeByDefault) {
            $user->fill($data);
            if ($mustChange !== null && $password === null) {
                $user->must_change_password = (bool) $mustChange;
            }
            // Leaving the locked state from here also lifts the lock itself.
            if (($data['status'] ?? null) === UserStatus::Active->value) {
                $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null]);
            }
            $user->save();

            if ($password !== null) {
                // An administrator's temporary password is replaced at the
                // next sign-in unless they say otherwise.
                $this->passwords->apply($user, (string) $password, $mustChange === null ? $forceChangeByDefault : (bool) $mustChange, false);
            }
        });

        // A closed account's devices are signed out at once.
        if ($closing) {
            $user->tokens()->delete();
        }

        AuditLogger::log(
            $request->user(),
            'users.update',
            User::class,
            $id,
            $data + ($password !== null ? ['password_changed' => true] : []),
            $request,
        );

        return response()->json($this->detailed($id));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = User::query()->with('role')->findOrFail($id);

        if ($user->is_protected) {
            throw BusinessRuleException::of('USR_PROTECTED_ACCOUNT', 422);
        }
        if ($this->isSelf($request, $user)) {
            throw BusinessRuleException::of('USR_SELF_TARGET', 422);
        }
        if (AdminGuard::isLastActiveAdmin($user)) {
            throw BusinessRuleException::of('USR_LAST_ADMIN', 422);
        }

        // An instructor account carries its teaching: deleting it would take the
        // section assignments and their timetable sessions with it.
        $teaching = $this->teachingLoad($user);
        if ($teaching !== null) {
            throw BusinessRuleException::of('USR_HAS_DEPENDENTS', 422, details: $teaching);
        }

        DB::transaction(fn () => $user->delete());
        AuditLogger::log($request->user(), 'users.delete', User::class, $id, ['email' => $user->email], $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function rules(?string $id = null): array
    {
        return [
            'name_en' => 'nullable|string|max:150',
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{5,20}$/'],
            'username' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($id)],
            'user_type' => ['sometimes', Rule::in(UserType::values())],
            'status' => ['sometimes', Rule::in(UserStatus::values())],
            'locale' => ['sometimes', Rule::in(['ar', 'en'])],
            'department_id' => 'nullable|uuid|exists:departments,id',
            'is_active' => 'sometimes|boolean',
            'must_change_password' => 'sometimes|boolean',
        ];
    }

    /**
     * The status the request asks for: the new `status`, or the old on/off
     * switch that the earlier editor sent.
     *
     * @param  array<string, mixed>  $data
     */
    private function requestedStatus(array $data, User $user): ?string
    {
        if (array_key_exists('status', $data)) {
            return (string) $data['status'];
        }
        if (array_key_exists('is_active', $data)) {
            if (! $data['is_active']) {
                return UserStatus::Inactive->value;
            }

            return $user->statusEnum()->allowsAccess() ? null : UserStatus::Active->value;
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function detailed(string $id): array
    {
        return $this->present(
            User::query()->with(self::WITH)->withCount(['sectionAssignments'])->findOrFail($id)
        );
    }

    /** @return array<string, mixed> */
    private function present(User $user): array
    {
        return $user->toArray() + [
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'is_locked' => $user->isLockedOut(),
        ];
    }

    private function isSelf(Request $request, User $user): bool
    {
        return (string) $request->user()?->id === (string) $user->id;
    }

    /**
     * What an instructor account still teaches, or null when nothing depends on it.
     *
     * @return array{sections_count:int, sessions_count:int}|null
     */
    private function teachingLoad(User $user): ?array
    {
        $instructorId = $user->instructor?->id;
        if ($instructorId === null) {
            return null;
        }

        $assignmentIds = CourseSectionInstructor::query()->where('instructor_id', $instructorId)->pluck('id');
        if ($assignmentIds->isEmpty()) {
            return null;
        }

        return [
            'sections_count' => $assignmentIds->count(),
            'sessions_count' => ScheduleSession::query()->whereIn('section_instructor_id', $assignmentIds)->count(),
        ];
    }
}

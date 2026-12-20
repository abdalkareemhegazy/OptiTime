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
use App\Services\Identity\UserDirectory;
use App\Support\Identity\EmployeeNumbers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function __construct(private readonly PasswordPolicy $passwords) {}

    /** A page of the accounts, found and narrowed as the request says, with the whole directory in figures. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(UserDirectory::page($request->validate(UserDirectory::rules()), $this->present(...)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeNumber($request);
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
        $this->checkUnit($data, null);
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
        $this->normalizeNumber($request);
        $data = $request->validate($this->rules($id) + [
            'full_name' => 'sometimes|string|max:150',
            'email' => 'sometimes|email|max:190|unique:users,email,'.$id,
            'password' => array_merge(['sometimes'], array_slice(PasswordPolicy::rules(false), 1)),
            'role_id' => 'sometimes|uuid|exists:roles,id',
        ]);

        $this->checkUnit($data, $user);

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
            'username' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($id),
                // Typed into the same sign-in box as employee numbers.
                EmployeeNumbers::notAnEmployeeNumber($id)],
            // Given by hand, or left out for the next one to be issued.
            'employee_number' => ['sometimes', ...EmployeeNumbers::rules($id)],
            'user_type' => ['sometimes', Rule::in(UserType::values())],
            'status' => ['sometimes', Rule::in(UserStatus::values())],
            'locale' => ['sometimes', Rule::in(['ar', 'en'])],
            'department_id' => 'nullable|uuid|exists:departments,id',
            // The administrative office a staff account works in (Phase 3, step 4).
            'administrative_unit_id' => 'sometimes|nullable|uuid|exists:administrative_units,id',
            'is_active' => 'sometimes|boolean',
            'must_change_password' => 'sometimes|boolean',
        ];
    }

    /** Employee numbers are kept in capitals, as they are compared. */
    private function normalizeNumber(Request $request): void
    {
        if ($request->has('employee_number')) {
            $request->merge(['employee_number' => EmployeeNumbers::normalize($request->input('employee_number'))]);
        }
    }

    /**
     * Only staff work in an administrative unit; a student or applicant
     * account is refused one, and loses the one it had on becoming either.
     *
     * @param  array<string, mixed>  $data
     */
    private function checkUnit(array &$data, ?User $user): void
    {
        $type = (string) ($data['user_type'] ?? $user?->user_type ?? UserType::Staff->value);
        if ($type === UserType::Staff->value) {
            return;
        }
        // Employee numbers are for staff; a student signs in with a university number.
        if (! empty($data['employee_number'])) {
            throw ValidationException::withMessages(['employee_number' => ['staff_only']]);
        }
        if (! empty($data['administrative_unit_id'])) {
            throw BusinessRuleException::of('ORG_UNIT_MEMBER_INELIGIBLE', 422, details: ['user_type' => $type]);
        }
        if ($user?->administrative_unit_id) {
            $data['administrative_unit_id'] = null;
        }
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
            User::query()->with(UserDirectory::WITH)->withCount(['sectionAssignments'])->findOrFail($id)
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

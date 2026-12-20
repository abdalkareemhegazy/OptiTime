<?php

namespace App\Actions\Identity;

use App\Enums\ScopeType;
use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AuditLogger;
use App\Services\Identity\AdminGuard;
use App\Services\Organization\LeadershipSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the roles an account holds with the set given.
 *
 * Each entry is a role, a reach (whole institution, one faculty, one
 * department) and an optional period. A role is only given reaches at its
 * level or wider; the role the account opens in must be one of them. The
 * founding account keeps its global administrator role; nobody removes their
 * own; the last active administrator is never removed.
 */
final class AssignRolesAction
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function handle(User $actor, User $target, array $rows, ?string $primaryRoleId, Request $request): User
    {
        $roles = Role::query()->whereIn('id', array_column($rows, 'role_id'))->get()->keyBy('id');
        $normalized = $this->normalize($rows, $roles);

        $roleIds = array_unique(array_column($normalized, 'role_id'));
        $primary = $primaryRoleId
            ?? (in_array((string) $target->role_id, $roleIds, true) ? (string) $target->role_id : $roleIds[0]);
        if (! in_array($primary, $roleIds, true)) {
            throw BusinessRuleException::of('USR_PRIMARY_ROLE_MISSING', 422, errors: [
                'primary_role_id' => [BusinessRuleException::messageFor('USR_PRIMARY_ROLE_MISSING')],
            ]);
        }

        $adminRoleId = AdminGuard::adminRoleId();
        $willBeAdmin = collect($normalized)->contains(fn (array $row) => $row['role_id'] === $adminRoleId
            && $row['scope_type'] === ScopeType::Global->value
            && $this->inForce($row));
        $wasAdmin = AdminGuard::isAdministrator($target);

        if ($target->is_protected && (! $willBeAdmin || $primary !== $adminRoleId)) {
            throw BusinessRuleException::of('USR_PROTECTED_ACCOUNT', 422);
        }
        if ($wasAdmin && ! $willBeAdmin && (string) $actor->id === (string) $target->id) {
            throw BusinessRuleException::of('USR_SELF_TARGET', 422);
        }
        if ($wasAdmin && ! $willBeAdmin && AdminGuard::isLastActiveAdmin($target)) {
            throw BusinessRuleException::of('USR_LAST_ADMIN', 422);
        }

        $before = $this->summary($target);

        DB::transaction(function () use ($actor, $target, $normalized, $primary) {
            $existing = $target->roleAssignments()->get()->keyBy(fn (UserRole $a) => $a->role_id.'|'.$a->scope_key);
            $wanted = collect($normalized)->keyBy(fn (array $row) => $row['role_id'].'|'.UserRole::keyFor($row['scope_type'], $row['scope_id']));

            foreach ($existing as $key => $assignment) {
                if (! $wanted->has($key)) {
                    $assignment->delete();
                }
            }

            foreach ($wanted as $key => $row) {
                $assignment = $existing->get($key) ?? new UserRole([
                    'user_id' => $target->id,
                    'assigned_by' => $actor->id,
                ]);
                $assignment->fill([
                    'role_id' => $row['role_id'],
                    'scope_type' => $row['scope_type'],
                    'scope_id' => $row['scope_id'],
                    'starts_at' => $row['starts_at'],
                    'ends_at' => $row['ends_at'],
                ]);
                if (! $assignment->exists) {
                    $assignment->user_id = $target->id;
                }
                $assignment->save();
            }

            if ((string) $target->role_id !== $primary) {
                $target->role_id = $primary;
                $target->save();
            }
        });

        // A dean or head changed from this side is changed on the faculty or
        // department too.
        LeadershipSync::afterRolesChanged($target);

        $target->forgetPermissions();
        $target->refresh();

        AuditLogger::record(
            action: 'users.roles_update',
            user: $actor,
            entity: User::class,
            entityId: $target->id,
            payload: ['email' => $target->email, 'roles' => $this->summary($target)],
            request: $request,
            subject: (string) ($target->full_name ?: $target->email),
            before: ['roles' => $before],
            after: ['roles' => $this->summary($target)],
        );

        return $target;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{role_id: string, scope_type: string, scope_id: string|null, starts_at: CarbonImmutable|null, ends_at: CarbonImmutable|null}>
     */
    private function normalize(array $rows, $roles): array
    {
        $out = [];
        $seen = [];
        $errors = [];

        foreach (array_values($rows) as $i => $row) {
            $role = $roles->get($row['role_id'] ?? null);
            if (! $role) {
                $errors["assignments.$i.role_id"][] = __('validation.exists', ['attribute' => __('validation.attributes.role_id')]);

                continue;
            }

            $level = ScopeType::tryFrom((string) $role->scope_level) ?? ScopeType::Global;
            $type = ScopeType::tryFrom((string) ($row['scope_type'] ?? ScopeType::Global->value)) ?? ScopeType::Global;
            if (! in_array($type, $level->assignable(), true)) {
                $errors["assignments.$i.scope_type"][] = BusinessRuleException::messageFor('USR_SCOPE_INVALID');

                continue;
            }

            $scopeId = $type === ScopeType::Global ? null : (string) ($row['scope_id'] ?? '');
            if ($type === ScopeType::Faculty && ! Faculty::query()->whereKey($scopeId)->exists()) {
                $errors["assignments.$i.scope_id"][] = __('validation.exists', ['attribute' => __('validation.attributes.faculty_id')]);

                continue;
            }
            if ($type === ScopeType::Department && ! Department::query()->whereKey($scopeId)->exists()) {
                $errors["assignments.$i.scope_id"][] = __('validation.exists', ['attribute' => __('validation.attributes.department_id')]);

                continue;
            }

            $key = $role->id.'|'.UserRole::keyFor($type->value, $scopeId);
            if (isset($seen[$key])) {
                $errors["assignments.$i.role_id"][] = __('validation.distinct', ['attribute' => __('validation.attributes.role_id')]);

                continue;
            }
            $seen[$key] = true;

            $out[] = [
                'role_id' => (string) $role->id,
                'scope_type' => $type->value,
                'scope_id' => $scopeId,
                'starts_at' => filled($row['starts_at'] ?? null) ? CarbonImmutable::parse($row['starts_at']) : null,
                'ends_at' => filled($row['ends_at'] ?? null) ? CarbonImmutable::parse($row['ends_at']) : null,
            ];
        }

        if ($errors !== []) {
            throw BusinessRuleException::of('GEN_VALIDATION_FAILED', 422, errors: $errors);
        }

        return $out;
    }

    /** @param array{starts_at: CarbonImmutable|null, ends_at: CarbonImmutable|null} $row */
    private function inForce(array $row): bool
    {
        $now = now();

        return ($row['starts_at'] === null || $row['starts_at']->lte($now))
            && ($row['ends_at'] === null || $row['ends_at']->gt($now));
    }

    /** @return array<int, string> e.g. "dean@faculty:ENG" */
    private function summary(User $user): array
    {
        return $user->roleAssignments()->with('role:id,code')->get()
            ->map(fn (UserRole $a) => ($a->role?->code ?? '?').'@'.$a->scope_key)
            ->sort()
            ->values()
            ->all();
    }
}

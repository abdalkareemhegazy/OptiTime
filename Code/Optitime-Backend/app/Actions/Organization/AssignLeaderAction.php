<?php

namespace App\Actions\Organization;

use App\Enums\ScopeType;
use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Names the dean of a faculty or the head of a department (plan:
 * `AssignDeanAction`, `AssignHeadAction`).
 *
 * Leading is two things kept together: the faculty or department says who
 * leads it, and that person holds the `dean` or `department_head` role over
 * it — which is what their permissions are read from. The person replaced
 * loses that one assignment and nothing else; someone whose only role it was
 * is left an employee rather than an account with no role at all.
 *
 * An end date makes it an acting appointment: the role lapses then, while the
 * faculty or department still names them until someone else is named.
 */
final class AssignLeaderAction
{
    public const DEAN = 'dean';

    public const HEAD = 'department_head';

    /** What becomes of someone who loses their only role. */
    private const FALLBACK_ROLE = 'employee';

    public function handle(
        ?User $actor,
        Faculty|Department $unit,
        ?User $person,
        ?CarbonImmutable $endsAt = null,
        ?Request $request = null,
    ): Faculty|Department {
        [$roleCode, $scope, $column, $action] = $unit instanceof Faculty
            ? [self::DEAN, ScopeType::Faculty, 'dean_user_id', 'faculties.dean_assign']
            : [self::HEAD, ScopeType::Department, 'head_user_id', 'departments.head_assign'];

        $role = Role::query()->where('code', $roleCode)->firstOrFail();
        if ($person) {
            $this->assertEligible($person);
        }
        // An acting appointment that has already ended would name a leader
        // who holds no role at all.
        if ($endsAt && $endsAt->lte(now())) {
            throw BusinessRuleException::of('GEN_VALIDATION_FAILED', 422, errors: [
                'ends_at' => [__('validation.after', ['attribute' => 'ends_at', 'date' => now()->toDateString()])],
            ]);
        }

        $previous = $unit->{$column} ? User::query()->find($unit->{$column}) : null;
        $scopeKey = UserRole::keyFor($scope->value, (string) $unit->id);

        DB::transaction(function () use ($actor, $unit, $person, $endsAt, $role, $scope, $column, $previous, $scopeKey) {
            if ($previous && (! $person || (string) $previous->id !== (string) $person->id)) {
                $this->withdraw($previous, $role, $scopeKey);
            }

            if ($person) {
                $assignment = UserRole::query()->firstOrNew([
                    'user_id' => $person->id,
                    'role_id' => $role->id,
                    'scope_key' => $scopeKey,
                ]);
                $assignment->fill([
                    'scope_type' => $scope->value,
                    'scope_id' => (string) $unit->id,
                    'starts_at' => $assignment->exists ? $assignment->starts_at : null,
                    'ends_at' => $endsAt,
                ]);
                if (! $assignment->exists) {
                    $assignment->assigned_by = $actor?->id;
                }
                $assignment->save();
            }

            $unit->forceFill([$column => $person?->id])->save();
        });

        $previous?->forgetPermissions();
        $person?->forgetPermissions();

        AuditLogger::record(
            action: $action,
            user: $actor,
            entity: $unit::class,
            entityId: $unit->id,
            payload: [
                'code' => $unit->code,
                'leader_id' => $person?->id,
                'leader' => $person?->full_name,
                'ends_at' => $endsAt?->toIso8601String(),
            ],
            request: $request,
            subject: $unit->code.' — '.$unit->name_ar,
            before: ['leader' => $previous?->full_name],
            after: ['leader' => $person?->full_name, 'ends_at' => $endsAt?->toIso8601String()],
        );

        return $unit->fresh();
    }

    /** Staff only, and an account that can still sign in. */
    private function assertEligible(User $person): void
    {
        $type = (string) ($person->user_type ?? UserType::Staff->value);
        $allowed = $person->statusEnum()->allowsAccess() && $type === UserType::Staff->value;
        if (! $allowed) {
            throw BusinessRuleException::of('ORG_LEADER_INELIGIBLE', 422, details: [
                'user_type' => $type,
                'status' => $person->status ?? UserStatus::Active->value,
            ]);
        }
    }

    /**
     * Takes one assignment away. The account must still open in a role it
     * holds, so its primary role moves to another of its roles, or to
     * employee when this was the only one.
     */
    private function withdraw(User $user, Role $role, string $scopeKey): void
    {
        UserRole::query()
            ->where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->where('scope_key', $scopeKey)
            ->delete();

        $remaining = UserRole::query()->where('user_id', $user->id)->get();
        if ($remaining->contains(fn (UserRole $a) => (string) $a->role_id === (string) $user->role_id)) {
            return;
        }

        $next = $remaining->first();
        if (! $next) {
            $fallback = Role::query()->where('code', self::FALLBACK_ROLE)->firstOrFail();
            $next = UserRole::query()->create([
                'user_id' => $user->id,
                'role_id' => $fallback->id,
                'scope_type' => ScopeType::Global->value,
            ]);
        }

        $user->forceFill(['role_id' => $next->role_id])->save();
    }
}

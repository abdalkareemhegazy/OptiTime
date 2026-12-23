<?php

namespace App\Actions\Organization;

use App\Enums\UserType;
use App\Exceptions\BusinessRuleException;
use App\Models\AdministrativeUnit;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * Names the manager of an administrative unit, or nobody.
 *
 * Unlike a dean or a head, a manager is given no role: what they may do comes
 * from the roles they hold. So nothing else changes, and the appointment is
 * written to the trail as the deans' and heads' are, for the unit's history.
 */
final class AssignManagerAction
{
    public const ACTION = 'administrative_units.manager_assign';

    public function handle(?User $actor, AdministrativeUnit $unit, ?User $person, ?Request $request = null): AdministrativeUnit
    {
        if ($person) {
            $staff = (string) ($person->user_type ?? UserType::Staff->value) === UserType::Staff->value;
            if (! $staff || ! $person->statusEnum()->allowsAccess()) {
                throw BusinessRuleException::of('ORG_UNIT_MANAGER_INELIGIBLE', 422, details: [
                    'user_type' => $person->user_type,
                    'status' => $person->status,
                ]);
            }
        }

        $previous = $unit->manager_user_id ? User::query()->find($unit->manager_user_id) : null;
        if ((string) $previous?->id === (string) $person?->id) {
            return $unit;
        }

        $unit->forceFill(['manager_user_id' => $person?->id])->save();

        AuditLogger::record(
            action: self::ACTION,
            user: $actor,
            entity: AdministrativeUnit::class,
            entityId: $unit->id,
            payload: [
                'code' => $unit->code,
                'leader_id' => $person?->id,
                'leader' => $person?->full_name,
            ],
            request: $request,
            subject: $unit->code.' — '.$unit->name_ar,
            before: ['leader' => $previous?->full_name],
            after: ['leader' => $person?->full_name],
        );

        return $unit->fresh();
    }
}

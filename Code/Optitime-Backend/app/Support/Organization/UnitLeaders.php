<?php

namespace App\Support\Organization;

use App\Actions\Organization\AssignLeaderAction;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Collection;

/**
 * The deans of faculties and the heads of departments as the screens show
 * them, with the date an acting appointment ends and whether it is in force.
 */
final class UnitLeaders
{
    /**
     * @param  Collection<int, Faculty|Department>  $units  of one kind
     * @return array<string, array<string, mixed>|null> by the unit's id
     */
    public static function of(Collection $units): array
    {
        [$column, $role, $scope] = $units->first() instanceof Faculty
            ? ['dean_user_id', AssignLeaderAction::DEAN, 'faculty']
            : ['head_user_id', AssignLeaderAction::HEAD, 'department'];
        $people = User::query()->whereIn('id', $units->pluck($column)->filter())
            ->get(['id', 'full_name', 'name_en', 'email', 'avatar_url'])->keyBy('id');
        $appointed = UserRole::query()->whereIn('user_id', $people->keys())
            ->whereHas('role', fn ($query) => $query->where('code', $role))
            ->get()->keyBy(fn (UserRole $held) => $held->user_id.' '.$held->scope_key);

        return $units->mapWithKeys(function (Faculty|Department $unit) use ($column, $scope, $people, $appointed) {
            $person = $people->get($unit->{$column});
            if ($person === null) {
                return [$unit->id => null];
            }
            $held = $appointed->get($person->id.' '.UserRole::keyFor($scope, $unit->id));

            return [$unit->id => [
                'id' => $person->id,
                'name' => $person->full_name,
                'name_en' => $person->name_en,
                'email' => $person->email,
                'avatar_url' => $person->avatar_url,
                'ends_at' => $held?->ends_at?->toIso8601String(),
                // Named, but the role has lapsed (an acting term that ended) or
                // was taken away: the screen says so rather than pretending.
                'in_force' => (bool) $held?->isCurrent(),
            ]];
        })->all();
    }
}

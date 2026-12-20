<?php

namespace App\Support\Organization;

use App\Actions\Organization\AssignLeaderAction;
use App\Authorization\RbacCatalogue;
use App\Models\Role;
use App\Models\UserRole;

/**
 * What a dean and a head of department may do, read from their roles as they
 * stand: each permission beyond what every account has, by name and by the
 * part of the system it belongs to, and how many people hold the role now.
 */
final class LeaderDuties
{
    /** @return array<string, array<string, mixed>> by the role's code */
    public static function both(): array
    {
        return [
            AssignLeaderAction::DEAN => self::of(AssignLeaderAction::DEAN),
            AssignLeaderAction::HEAD => self::of(AssignLeaderAction::HEAD),
        ];
    }

    /** @return array<string, mixed> */
    public static function of(string $roleCode): array
    {
        $role = Role::query()->with('permissions:id,code,name_ar,name_en')->where('code', $roleCode)->first();
        if (! $role) {
            return ['role' => null, 'permissions' => [], 'holders' => 0];
        }

        $groups = [];
        foreach (RbacCatalogue::CATALOGUE as $group => $codes) {
            foreach ($codes as $code) {
                $groups[$code] = $group;
            }
        }

        return [
            'role' => [
                'id' => $role->id,
                'code' => $role->code,
                'name_ar' => $role->name_ar,
                'name_en' => $role->name_en,
                'is_active' => (bool) $role->is_active,
            ],
            'permissions' => $role->permissions
                ->reject(fn ($p) => in_array($p->code, RbacCatalogue::BASE, true))
                ->map(fn ($p) => [
                    'code' => $p->code,
                    'name_ar' => $p->name_ar,
                    'name_en' => $p->name_en,
                    'group' => $groups[$p->code] ?? 'other',
                ])
                ->sortBy('code')
                ->values()
                ->all(),
            // People holding the role right now, over any faculty or department.
            'holders' => UserRole::query()->where('role_id', $role->id)->current()->distinct()->count('user_id'),
        ];
    }
}

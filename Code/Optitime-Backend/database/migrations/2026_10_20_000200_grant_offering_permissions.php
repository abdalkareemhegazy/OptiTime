<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 3: who reads a term's offerings, who prepares
 * them and who confirms them, on an installation that already has its roles
 * (a fresh one gets them from the seeder).
 *
 * As the proposal's matrix has it for "approving the demand forecasts in the
 * offering": the coordinator is responsible, academic affairs accountable.
 *
 * - `offerings.view`: the coordinator and academic affairs; a dean for their
 *   faculty and a head for their department.
 * - `offerings.manage`: the coordinator estimates the demand, adds, adjusts,
 *   cancels and restores offerings.
 * - `offerings.confirm`: academic affairs confirms the figures, and reopens
 *   them.
 *
 * Grants an administrator changed on the roles screen are left as they are.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> code => [module, action, roles] */
    private const GRANTS = [
        'offerings.view' => ['offerings', 'view', ['coordinator', 'academics_officer', 'dean', 'department_head']],
        'offerings.manage' => ['offerings', 'manage', ['coordinator']],
        'offerings.confirm' => ['offerings', 'confirm', ['academics_officer']],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::GRANTS as $code => [$module, $action, $roles]) {
            $id = DB::table('permissions')->where('code', $code)->value('id');
            if (! $id) {
                [$nameAr, $nameEn] = PermissionNames::for($code);
                $id = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $id,
                    'code' => $code,
                    'module' => $module,
                    'action' => $action,
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'description' => 'scheduling: '.$code,
                    'is_system' => true,
                    'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
                    'created_at' => $now,
                ]);
            }

            foreach ($roles as $roleCode) {
                $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
                if ($roleId) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $id,
                        'granted_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', array_keys(self::GRANTS))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};

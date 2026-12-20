<?php

use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Phase 3 (organization), step 2: what a dean and a head of department may do,
 * on an installation that already has its roles (a fresh one gets them from
 * the seeder). Each permission reaches only the faculty or department the
 * role is held over. Grants an administrator changed on the roles screen are
 * left as they are: only these are added.
 */
return new class extends Migration
{
    private const ROLES = ['dean', 'department_head'];

    public function up(): void
    {
        $now = now();
        foreach (self::ROLES as $roleCode) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            $permissionIds = DB::table('permissions')
                ->whereIn('code', RbacCatalogue::GRANTS[$roleCode])
                ->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'granted_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::ROLES as $roleCode) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            // Only what this migration added; a grant made on the roles screen stays.
            $added = DB::table('permissions')
                ->whereIn('code', array_diff(RbacCatalogue::GRANTS[$roleCode], RbacCatalogue::BASE))
                ->pluck('id');
            DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $added)->delete();
        }
    }
};

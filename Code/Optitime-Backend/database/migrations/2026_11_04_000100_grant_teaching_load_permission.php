<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 10: who reads the teaching loads, on an
 * installation that already has its roles (a fresh one gets them from the
 * seeder).
 *
 * `teaching_load.view` opens the teaching loads page: each teacher's weekly
 * hours in a term against the least and most their profile sets, and the
 * sections nobody teaches yet. It reads and changes nothing. A head reads
 * their department's teachers and a dean their faculty's (the plan: "teaching
 * load against its limits for heads of department"); the coordinator, who
 * shares the sections out, academic affairs and senior management read as far
 * as their role reaches. Grants an administrator changed on the roles screen
 * are left as they are.
 */
return new class extends Migration
{
    private const CODE = 'teaching_load.view';

    private const ROLES = ['department_head', 'dean', 'coordinator', 'academics_officer', 'executive'];

    public function up(): void
    {
        $now = now();
        [$nameAr, $nameEn] = PermissionNames::for(self::CODE);
        $values = [
            'module' => 'teaching_load',
            'action' => 'view',
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description' => 'scheduling: '.self::CODE,
            'is_system' => true,
            'is_sensitive' => in_array(self::CODE, RbacCatalogue::SENSITIVE, true),
        ];
        $id = DB::table('permissions')->where('code', self::CODE)->value('id');
        if ($id) {
            DB::table('permissions')->where('id', $id)->update($values);
        } else {
            $id = (string) Str::uuid();
            DB::table('permissions')->insert($values + ['id' => $id, 'code' => self::CODE, 'created_at' => $now]);
        }

        foreach (self::ROLES as $roleCode) {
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

    public function down(): void
    {
        DB::table('permissions')->where('code', self::CODE)->delete();
    }
};

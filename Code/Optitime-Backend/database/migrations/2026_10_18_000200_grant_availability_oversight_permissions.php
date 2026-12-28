<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 2: who follows the teachers' availability for a
 * term, on an installation that already has its roles (a fresh one gets them
 * from the seeder).
 *
 * `instructor_availability.overview` reads who has given their availability
 * for a term, who has a draft and who has not started, each teacher's week,
 * and when the teachers are free between them: the coordinator, who builds
 * the timetable from it, and academic affairs for the whole institution; a
 * dean for their faculty and a head for their department.
 *
 * `instructor_availability.remind` reminds those who have not handed theirs
 * in: the coordinator, and a dean or head for their own teachers.
 *
 * Grants an administrator changed on the roles screen are left as they are.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> code => [module, action, roles] */
    private const GRANTS = [
        'instructor_availability.overview' => ['instructor_availability', 'overview', ['coordinator', 'academics_officer', 'dean', 'department_head']],
        'instructor_availability.remind' => ['instructor_availability', 'remind', ['coordinator', 'dean', 'department_head']],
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
                    'description' => 'teaching: '.$code,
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

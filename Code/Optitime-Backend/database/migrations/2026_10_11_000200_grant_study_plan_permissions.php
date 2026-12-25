<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 4 (curriculum), step 6: who keeps the study plans, on an
 * installation that already has its roles (a fresh one gets them from the
 * seeder).
 *
 * The proposal gives academic affairs "defining the study plans of each
 * programme": they draft, change, approve and retire them. The
 * administrator (who founds programmes), the coordinator (whose timetables
 * will follow the plans), the executive, and deans and heads (for their own
 * programmes) read them. Grants an administrator changed on the roles screen
 * are left as they are.
 */
return new class extends Migration
{
    private const CODES = [
        'study_plans.view', 'study_plans.create', 'study_plans.update', 'study_plans.delete', 'study_plans.activate',
    ];

    private const GRANTS = [
        'academics_officer' => self::CODES,
        'admin' => ['study_plans.view'],
        'coordinator' => ['study_plans.view'],
        'executive' => ['study_plans.view'],
        'dean' => ['study_plans.view'],
        'department_head' => ['study_plans.view'],
    ];

    public function up(): void
    {
        $now = now();
        $ids = [];
        foreach (self::CODES as $code) {
            [$module, $action] = explode('.', $code, 2);
            [$nameAr, $nameEn] = PermissionNames::for($code);
            $values = [
                'module' => $module,
                'action' => $action,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'description' => 'curriculum: '.$code,
                'is_system' => true,
                'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
            ];
            $existing = DB::table('permissions')->where('code', $code)->value('id');
            if ($existing) {
                DB::table('permissions')->where('id', $existing)->update($values);
                $ids[$code] = $existing;
            } else {
                $ids[$code] = (string) Str::uuid();
                DB::table('permissions')->insert($values + ['id' => $ids[$code], 'code' => $code, 'created_at' => $now]);
            }
        }

        foreach (self::GRANTS as $roleCode => $codes) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($codes as $code) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $ids[$code],
                    'granted_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('code', self::CODES)->delete();
    }
};

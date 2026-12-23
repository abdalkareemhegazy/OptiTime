<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 3 (organization and calendar), step 5: the permissions of academic
 * years and of a semester's phases, on an installation that already has its
 * roles (a fresh one gets them from the seeder).
 *
 * The administrator keeps the calendar as they kept the semesters: years
 * and terms are made, changed and removed by them. Academic affairs runs the
 * academic year — the proposal gives them the catalogue, the registration
 * windows and the records — so they add and adjust years and semesters and
 * move a semester from one phase to the next; removing one stays with the
 * administrator. Everyone who could read the semesters reads the years too,
 * and the exams office, which works through the exams phase, now reads both.
 * Grants an administrator changed on the roles screen are left as they are.
 */
return new class extends Migration
{
    private const CODES = [
        'academic_years.view', 'academic_years.create', 'academic_years.update', 'academic_years.delete',
        'semesters.transition',
    ];

    private const GRANTS = [
        'admin' => [
            'academic_years.view', 'academic_years.create', 'academic_years.update', 'academic_years.delete',
            'semesters.transition',
        ],
        'academics_officer' => [
            'academic_years.view', 'academic_years.create', 'academic_years.update',
            'semesters.create', 'semesters.update', 'semesters.transition',
        ],
        'coordinator' => ['academic_years.view'],
        'executive' => ['academic_years.view'],
        'dean' => ['academic_years.view'],
        'department_head' => ['academic_years.view'],
        'exam_officer' => ['academic_years.view', 'semesters.view'],
    ];

    public function up(): void
    {
        $now = now();
        $ids = [];
        $codes = array_unique(array_merge(self::CODES, ...array_values(self::GRANTS)));
        foreach ($codes as $code) {
            $existing = DB::table('permissions')->where('code', $code)->value('id');
            if ($existing) {
                // Already there (semesters.view, .create, .update): granted, not rewritten.
                if (! in_array($code, self::CODES, true)) {
                    $ids[$code] = $existing;

                    continue;
                }
            }
            [$module, $action] = explode('.', $code, 2);
            [$nameAr, $nameEn] = PermissionNames::for($code);
            $values = [
                'module' => $module,
                'action' => $action,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'description' => 'calendar: '.$code,
                'is_system' => true,
                'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
            ];
            if ($existing) {
                DB::table('permissions')->where('id', $existing)->update($values);
                $ids[$code] = $existing;
            } else {
                $ids[$code] = (string) Str::uuid();
                DB::table('permissions')->insert($values + ['id' => $ids[$code], 'code' => $code, 'created_at' => $now]);
            }
        }

        foreach (self::GRANTS as $roleCode => $grants) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            if (! $roleId) {
                continue;
            }
            foreach ($grants as $code) {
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

        // The existing semester permissions stay; only the grants made here go.
        foreach (['academics_officer' => ['semesters.create', 'semesters.update'], 'exam_officer' => ['semesters.view']] as $roleCode => $codes) {
            $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
            $permissionIds = DB::table('permissions')->whereIn('code', $codes)->pluck('id');
            if ($roleId && $permissionIds->isNotEmpty()) {
                DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $permissionIds)->delete();
            }
        }
    }
};

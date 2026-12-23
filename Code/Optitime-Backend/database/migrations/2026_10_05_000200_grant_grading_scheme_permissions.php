<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 4 (curriculum), step 1: who keeps the grading schemes, on an
 * installation that already has its roles (a fresh one gets them from the
 * seeder).
 *
 * The proposal gives academic affairs "grading scales configurable per
 * programme", so they and the administrator set them. The exams office reads
 * them, since the letters it enters come from them, and deans and heads read
 * the scale their programmes use. Grants an administrator changed on the
 * roles screen are left as they are.
 */
return new class extends Migration
{
    private const CODES = [
        'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update', 'grading_schemes.delete',
    ];

    private const GRANTS = [
        'admin' => self::CODES,
        'academics_officer' => self::CODES,
        'exam_officer' => ['grading_schemes.view'],
        'dean' => ['grading_schemes.view'],
        'department_head' => ['grading_schemes.view'],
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

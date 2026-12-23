<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 3 (organization and calendar), step 6: who sets a semester's windows
 * and the holidays, on an installation that already has its roles (a fresh
 * one gets them from the seeder).
 *
 * Both belong to whoever keeps the academic calendar: the administrator, and
 * academic affairs, which the proposal makes responsible for the
 * registration windows. Reading them needs no grant of its own — anyone who
 * can see the semesters sees their windows, and the holidays are shown to
 * everyone. Grants an administrator changed on the roles screen are left as
 * they are.
 */
return new class extends Migration
{
    private const CODES = [
        'semester_windows.create', 'semester_windows.update', 'semester_windows.delete',
        'holidays.create', 'holidays.update', 'holidays.delete',
    ];

    private const GRANTS = [
        'admin' => self::CODES,
        'academics_officer' => self::CODES,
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
                'description' => 'calendar: '.$code,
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

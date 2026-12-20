<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 3 (organization), step 1: the permissions of the campuses and
 * buildings screen, on an installation that already has its roles (a fresh
 * one gets them from the seeder). The administrator manages both; the
 * coordinator and the academic affairs officer read them, the coordinator
 * because a room is placed in a building. Grants an administrator changed on
 * the roles screen are left as they are: only these new codes are added.
 */
return new class extends Migration
{
    private const CODES = [
        'campuses.view', 'campuses.create', 'campuses.update', 'campuses.delete',
        'buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete',
    ];

    private const GRANTS = [
        'admin' => self::CODES,
        'coordinator' => ['campuses.view', 'buildings.view'],
        'academics_officer' => ['campuses.view', 'buildings.view'],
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
                'description' => 'organisation: '.$code,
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

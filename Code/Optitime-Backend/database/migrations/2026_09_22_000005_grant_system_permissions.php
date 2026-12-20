<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 2 (system), part 5: the permissions of the system screens, on an
 * installation that already has its roles (a fresh one gets them from the
 * seeder). The administrator receives the system group; the coordinator the
 * import centre, which offers it only the kinds of record it may create.
 * Grants an administrator changed on the roles screen are left as they are:
 * only these new codes are added.
 */
return new class extends Migration
{
    private const GRANTS = [
        'admin' => [
            'settings.view', 'settings.manage', 'system.health',
            'system_backups.view', 'system_backups.create', 'system_backups.restore', 'system_backups.delete',
            'imports.manage',
        ],
        'coordinator' => ['imports.manage'],
    ];

    public function up(): void
    {
        $now = now();
        $ids = [];
        foreach (RbacCatalogue::CATALOGUE['system'] as $code) {
            [$module, $action] = explode('.', $code, 2);
            [$nameAr, $nameEn] = PermissionNames::for($code);
            $values = [
                'module' => $module,
                'action' => $action,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'description' => 'system: '.$code,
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
        $codes = array_diff(RbacCatalogue::CATALOGUE['system'], ['system_backups.create']);
        DB::table('permissions')->whereIn('code', $codes)->delete();
    }
};

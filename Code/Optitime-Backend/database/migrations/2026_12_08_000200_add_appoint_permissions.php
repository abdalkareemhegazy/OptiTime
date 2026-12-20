<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Who leads each part of the institution, on the roles screen apart from
 * editing it: `faculties.appoint` names a faculty's dean, `departments.appoint`
 * a department's head, `administrative_units.appoint` an office's manager.
 * Until now naming went with editing the faculty, department or office.
 *
 * Every role that could edit one keeps naming its leader, so nobody loses
 * anything: the administrator all three, a dean the heads of their faculty's
 * departments. Naming a dean or a head gives a role, so those two are marked
 * sensitive. Rolled back, the three go.
 */
return new class extends Migration
{
    /** The new code => the code whose holders are given it. */
    private const CODES = [
        'faculties.appoint' => 'faculties.update',
        'departments.appoint' => 'departments.update',
        'administrative_units.appoint' => 'administrative_units.update',
    ];

    public function up(): void
    {
        foreach (self::CODES as $code => $from) {
            [$nameAr, $nameEn] = PermissionNames::for($code);
            [$module, $action] = explode('.', $code);
            $id = DB::table('permissions')->where('code', $code)->value('id');
            if (! $id) {
                $id = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $id,
                    'code' => $code,
                    'module' => $module,
                    'action' => $action,
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'description' => 'organisation: '.$code,
                    'is_system' => true,
                    'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
                    'created_at' => now(),
                ]);
            }

            $holders = DB::table('role_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->where('permissions.code', $from)
                ->pluck('role_permissions.role_id');
            foreach ($holders->unique() as $roleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $id,
                    'granted_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('code', array_keys(self::CODES))->delete();
    }
};

<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Who sets the order students register in, on an installation that already
 * has its roles (a fresh one gets it from the seeder).
 *
 * It is set with the registration window it divides, so it goes to whoever
 * sets that window: the administrator and academic affairs. Reading the
 * groups needs no grant of its own — anyone who can see the semesters sees
 * them, and each student sees their own turn. Grants an administrator changed
 * on the roles screen are left as they are.
 */
return new class extends Migration
{
    private const CODE = 'priority_groups.update';

    private const ROLES = ['admin', 'academics_officer'];

    public function up(): void
    {
        $now = now();
        [$nameAr, $nameEn] = PermissionNames::for(self::CODE);
        $values = [
            'module' => 'priority_groups',
            'action' => 'update',
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description' => 'calendar: '.self::CODE,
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

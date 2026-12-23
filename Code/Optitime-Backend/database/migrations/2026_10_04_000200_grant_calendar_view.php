<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * The academic calendar is everyone's (plan: `calendar.view`), on an
 * installation that already has its roles (a fresh one gets it from the
 * seeder).
 *
 * Every existing role is given it: the calendar shows each person only what
 * concerns them — the term's days, its exams and holidays for all, and the
 * windows and turns of their own work — so reading it takes nothing more
 * than an account. A role that should not have it is unticked on the roles
 * screen.
 */
return new class extends Migration
{
    private const CODE = 'calendar.view';

    public function up(): void
    {
        $now = now();
        [$nameAr, $nameEn] = PermissionNames::for(self::CODE);
        $values = [
            'module' => 'calendar',
            'action' => 'view',
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description' => 'core: '.self::CODE,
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

        foreach (DB::table('roles')->pluck('id') as $roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $id,
                'granted_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('code', self::CODE)->delete();
    }
};

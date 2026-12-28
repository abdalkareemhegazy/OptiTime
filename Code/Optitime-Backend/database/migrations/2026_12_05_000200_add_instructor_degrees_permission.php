<?php

use App\Authorization\PermissionNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * A teacher's degrees on the roles screen as a permission of their own
 * (`instructors.degrees`): whoever holds it enters and changes them in a
 * teacher's file, as the teacher is added or later. Until now they went with
 * the teaching profile (`instructors.manage`), which the administrator who
 * adds a teacher does not hold.
 *
 * Every role keeping teaching profiles keeps the degrees, and the
 * administrator is given them; the profile's name no longer says "degree".
 * Rolled back, the permission goes and the profile's name is as it was.
 */
return new class extends Migration
{
    private const CODE = 'instructors.degrees';

    private const PROFILE = 'instructors.manage';

    /** The profile's names before, kept here: the catalogue no longer has them. */
    private const PROFILE_BEFORE = ['الملف التدريسي: الرتبة والشهادة وحدود العبء والمقررات المؤهَّل لها', 'Teaching profile: rank, degree, load limits and the courses each can teach'];

    public function up(): void
    {
        [$nameAr, $nameEn] = PermissionNames::for(self::CODE);
        $id = DB::table('permissions')->where('code', self::CODE)->value('id');
        if (! $id) {
            $id = (string) Str::uuid();
            DB::table('permissions')->insert([
                'id' => $id,
                'code' => self::CODE,
                'module' => 'instructors',
                'action' => 'degrees',
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'description' => 'teaching: '.self::CODE,
                'is_system' => true,
                'is_sensitive' => false,
                'created_at' => now(),
            ]);
        }

        $keepers = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('permissions.code', self::PROFILE)
            ->pluck('role_permissions.role_id');
        $roles = $keepers->merge(DB::table('roles')->where('code', 'admin')->pluck('id'))->unique();
        foreach ($roles as $roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $id,
                'granted_at' => now(),
            ]);
        }

        [$profileAr, $profileEn] = PermissionNames::for(self::PROFILE);
        DB::table('permissions')->where('code', self::PROFILE)->update(['name_ar' => $profileAr, 'name_en' => $profileEn]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('code', self::CODE)->delete();
        DB::table('permissions')->where('code', self::PROFILE)->update(['name_ar' => self::PROFILE_BEFORE[0], 'name_en' => self::PROFILE_BEFORE[1]]);
    }
};

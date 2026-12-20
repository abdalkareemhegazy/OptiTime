<?php

use App\Authorization\PermissionNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * `schedule_settings.create` and `schedule_settings.delete` guard nothing: the
 * institution has one set of scheduling settings, which is read and changed,
 * never added or removed. They leave the roles screen, and every role that
 * held them. Rolled back, they return to the roles that may change the
 * settings.
 */
return new class extends Migration
{
    private const IDLE = ['schedule_settings.create', 'schedule_settings.delete'];

    public function up(): void
    {
        DB::table('permissions')->whereIn('code', self::IDLE)->delete();
    }

    public function down(): void
    {
        $keepers = DB::table('role_permissions')
            ->whereIn('permission_id', DB::table('permissions')->where('code', 'schedule_settings.update')->select('id'))
            ->pluck('role_id');
        foreach (self::IDLE as $code) {
            [$nameAr, $nameEn] = PermissionNames::for($code);
            DB::table('permissions')->insert([
                'id' => $id = (string) Str::uuid(),
                'code' => $code,
                'module' => 'schedule_settings',
                'action' => Str::after($code, '.'),
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'description' => 'scheduling: '.$code,
                'is_system' => true,
                'is_sensitive' => false,
                'created_at' => now(),
            ]);
            DB::table('role_permissions')->insert($keepers->map(fn (string $role) => ['role_id' => $role, 'permission_id' => $id, 'granted_at' => now()])->all());
        }
    }
};

<?php

use App\Authorization\PermissionNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 2: a teacher's week for a term is saved whole
 * (PUT /api/instructor/availability, under `instructor_availability.update`),
 * so the endpoints that added and removed one time at a time are gone, and
 * with them all that `instructor_availability.create` and
 * `instructor_availability.delete` guarded. Left in place they would sit on
 * the roles screen as switches that change nothing.
 *
 * A role that held either of them without `.update` is given `.update`
 * first, so whoever could change their week still can.
 *
 * The rollback brings both back, held by every role that holds `.update`.
 */
return new class extends Migration
{
    private const RETIRED = ['instructor_availability.create', 'instructor_availability.delete'];

    private const SAVE = 'instructor_availability.update';

    public function up(): void
    {
        $retired = DB::table('permissions')->whereIn('code', self::RETIRED)->pluck('id');
        if ($retired->isEmpty()) {
            return;
        }

        $save = DB::table('permissions')->where('code', self::SAVE)->value('id');
        if ($save) {
            $now = now();
            $roles = DB::table('role_permissions')->whereIn('permission_id', $retired)->distinct()->pluck('role_id');
            foreach ($roles as $roleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $save,
                    'granted_at' => $now,
                ]);
            }
        }

        DB::table('role_permissions')->whereIn('permission_id', $retired)->delete();
        DB::table('permissions')->whereIn('id', $retired)->delete();
    }

    public function down(): void
    {
        $now = now();
        $holders = DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.code', self::SAVE)
            ->pluck('rp.role_id');

        foreach (self::RETIRED as $code) {
            $id = DB::table('permissions')->where('code', $code)->value('id');
            if (! $id) {
                [$nameAr, $nameEn] = PermissionNames::for($code);
                $id = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $id,
                    'code' => $code,
                    'module' => 'instructor_availability',
                    'action' => substr($code, strrpos($code, '.') + 1),
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'description' => 'teaching: '.$code,
                    'is_system' => true,
                    'is_sensitive' => false,
                    'created_at' => $now,
                ]);
            }

            foreach ($holders as $roleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $id,
                    'granted_at' => $now,
                ]);
            }
        }
    }
};

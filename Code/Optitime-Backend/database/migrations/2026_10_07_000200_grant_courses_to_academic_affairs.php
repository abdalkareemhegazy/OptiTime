<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The proposal gives academic affairs the courses: "the system allows
 * managing the courses and their prerequisites and co-requisites". Here only
 * the administrator and the coordinator could change one; academic affairs
 * could look. They get create, update and delete; the coordinator keeps
 * them, since a course's sections and teachers are the timetable's.
 *
 * The permissions exist already. A grant an administrator changed on the
 * roles screen is left as it is.
 */
return new class extends Migration
{
    private const CODES = ['courses.create', 'courses.update', 'courses.delete'];

    public function up(): void
    {
        $roleId = DB::table('roles')->where('code', 'academics_officer')->value('id');
        if (! $roleId) {
            return;
        }
        $now = now();
        foreach (DB::table('permissions')->whereIn('code', self::CODES)->pluck('id') as $permissionId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'granted_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('code', 'academics_officer')->value('id');
        if (! $roleId) {
            return;
        }
        DB::table('role_permissions')
            ->where('role_id', $roleId)
            ->whereIn('permission_id', DB::table('permissions')->whereIn('code', self::CODES)->pluck('id'))
            ->delete();
    }
};

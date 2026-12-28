<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 1: who keeps the teaching staff's profile, on an
 * installation that already has its roles (a fresh one gets them from the
 * seeder).
 *
 * `instructors.manage` keeps a teacher's academic profile — rank, degree,
 * specialization, part-time, proctoring, the weekly hour limits, the office —
 * and the courses each can teach. It is academic work: academic affairs for
 * the whole institution, a dean for their faculty and a head for their
 * department (their assignment's reach). Academic affairs also comes to read
 * the roster and the specializations it needs for that. The administrator
 * keeps the accounts, and the coordinator, who schedules the teachers,
 * reads them.
 *
 * `instructor.profile.update` lets every teacher keep their own office hours
 * and say how much they would like to teach each course they can.
 *
 * Grants an administrator changed on the roles screen are left as they are.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: list<string>}> code => [module, action, group, roles] */
    private const GRANTS = [
        'instructors.manage' => ['instructors', 'manage', 'teaching', ['academics_officer', 'dean', 'department_head']],
        'instructor.profile.update' => ['instructor.profile', 'update', 'teaching', ['instructor']],
        'instructors.view' => ['instructors', 'view', 'teaching', ['academics_officer']],
        'specializations.view' => ['specializations', 'view', 'catalogue', ['academics_officer']],
    ];

    /** Permissions this migration made, and so takes away again. */
    private const NEW = ['instructors.manage', 'instructor.profile.update'];

    public function up(): void
    {
        $now = now();
        foreach (self::GRANTS as $code => [$module, $action, $group, $roles]) {
            $id = DB::table('permissions')->where('code', $code)->value('id');
            if (! $id) {
                [$nameAr, $nameEn] = PermissionNames::for($code);
                $id = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $id,
                    'code' => $code,
                    'module' => $module,
                    'action' => $action,
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'description' => $group.': '.$code,
                    'is_system' => true,
                    'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
                    'created_at' => $now,
                ]);
            }

            foreach ($roles as $roleCode) {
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
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('code', self::NEW)->delete();

        // Academic affairs read the roster and the specializations only for this.
        $roleId = DB::table('roles')->where('code', 'academics_officer')->value('id');
        $ids = DB::table('permissions')->whereIn('code', ['instructors.view', 'specializations.view'])->pluck('id');
        if ($roleId && $ids->isNotEmpty()) {
            DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $ids)->delete();
        }
    }
};

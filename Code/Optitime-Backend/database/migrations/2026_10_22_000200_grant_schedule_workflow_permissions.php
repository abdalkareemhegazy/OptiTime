<?php

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 6 (scheduling), step 5: who submits a timetable, who reviews,
 * approves and publishes it, on an installation that already has its roles
 * (a fresh one gets them from the seeder).
 *
 * As the proposal's matrix has it for "approving and publishing the
 * timetable": academic affairs is responsible and accountable, the
 * coordinator consulted. The coordinator builds a version and submits it;
 * academic affairs returns it with comments, approves it and publishes it.
 *
 * - `schedules.submit` (new): the coordinator submits a version, after its
 *   checklist, and withdraws it before it is reviewed.
 * - `schedules.review` (new): academic affairs reads the versions submitted,
 *   comments on their lectures and returns them.
 * - `schedules.approve` (new): academic affairs approves a version.
 * - `schedules.publish`: moves from the coordinator to academic affairs.
 *
 * Rolled back, the three permissions go and publishing is the coordinator's
 * again.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string, 2: list<string>}> code => [module, action, roles] */
    private const GRANTS = [
        'schedules.submit' => ['schedules', 'submit', ['coordinator']],
        'schedules.review' => ['schedules', 'review', ['academics_officer']],
        'schedules.approve' => ['schedules', 'approve', ['academics_officer']],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::GRANTS as $code => [$module, $action, $roles]) {
            $id = $this->permission($code, $module, $action, $now);
            foreach ($roles as $roleCode) {
                $this->grant($roleCode, $id, $now);
            }
        }

        $publish = $this->permission('schedules.publish', 'schedules', 'publish', $now);
        $this->grant('academics_officer', $publish, $now);
        $this->revoke('coordinator', $publish);
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', array_keys(self::GRANTS))->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        $publish = DB::table('permissions')->where('code', 'schedules.publish')->value('id');
        if ($publish) {
            $this->revoke('academics_officer', (string) $publish);
            $this->grant('coordinator', (string) $publish, now());
        }
    }

    private function permission(string $code, string $module, string $action, mixed $now): string
    {
        $id = DB::table('permissions')->where('code', $code)->value('id');
        if ($id) {
            return (string) $id;
        }
        [$nameAr, $nameEn] = PermissionNames::for($code);
        $id = (string) Str::uuid();
        DB::table('permissions')->insert([
            'id' => $id,
            'code' => $code,
            'module' => $module,
            'action' => $action,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'description' => 'scheduling: '.$code,
            'is_system' => true,
            'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
            'created_at' => $now,
        ]);

        return $id;
    }

    private function grant(string $roleCode, string $permissionId, mixed $now): void
    {
        $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
        if ($roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'granted_at' => $now,
            ]);
        }
    }

    private function revoke(string $roleCode, string $permissionId): void
    {
        $roleId = DB::table('roles')->where('code', $roleCode)->value('id');
        if ($roleId) {
            DB::table('role_permissions')->where('role_id', $roleId)->where('permission_id', $permissionId)->delete();
        }
    }
};

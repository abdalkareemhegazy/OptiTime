<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => $this->role('admin')->id]);
        Sanctum::actingAs($this->admin);
    }

    private function role(string $code): Role
    {
        return Role::query()->where('code', $code)->firstOrFail();
    }

    /** @return array<int, string> */
    private function permissionIds(array $codes): array
    {
        return Permission::query()->whereIn('code', $codes)->pluck('id')->all();
    }

    public function test_index_lists_roles_with_member_counts_and_permission_codes(): void
    {
        User::factory()->create(['role_id' => $this->role('student')->id]);

        $roles = collect($this->getJson('/api/admin/roles')->assertOk()->json());
        $student = $roles->firstWhere('code', 'student');

        $this->assertGreaterThanOrEqual(1, $student['users_count']);
        $this->assertContains('student.schedule.view', array_column($student['permissions'], 'code'));
    }

    public function test_seeded_system_roles_have_real_names_and_distinct_colours(): void
    {
        $roles = Role::query()->where('is_system', true)->get();

        $this->assertSame('مدير النظام', $roles->firstWhere('code', 'admin')->name_ar);
        $this->assertCount($roles->count(), $roles->pluck('sidebar_color')->unique());
    }

    public function test_a_custom_role_keeps_its_description_and_can_be_deleted(): void
    {
        $response = $this->postJson('/api/admin/roles', [
            'code' => 'lab_supervisor',
            'name_ar' => 'مشرف المختبرات',
            'name_en' => 'Lab supervisor',
            'sidebar_color' => '#0ea5e9',
            'description' => 'Runs the teaching labs.',
            'permission_ids' => $this->permissionIds(['dashboard.view', 'rooms.view']),
        ])->assertCreated();

        $this->assertSame('Runs the teaching labs.', $response->json('description'));
        $this->assertSame(0, $response->json('users_count'));
        $this->assertEqualsCanonicalizing(['dashboard.view', 'rooms.view'], array_column($response->json('permissions'), 'code'));

        $this->deleteJson('/api/admin/roles/'.$response->json('id'))->assertOk();
        $this->assertDatabaseMissing('roles', ['code' => 'lab_supervisor']);
    }

    public function test_role_codes_must_be_lowercase_identifiers(): void
    {
        $this->postJson('/api/admin/roles', [
            'code' => 'Lab Supervisor',
            'name_ar' => 'مشرف',
            'name_en' => 'Supervisor',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_system_roles_cannot_be_deleted(): void
    {
        $this->deleteJson('/api/admin/roles/'.$this->role('student')->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'ROL_SYSTEM']);
    }

    public function test_a_role_that_still_has_members_cannot_be_deleted(): void
    {
        $role = Role::query()->create(['code' => 'temp_role', 'name_ar' => 'مؤقت', 'name_en' => 'Temporary']);
        User::factory()->create(['role_id' => $role->id]);

        $this->deleteJson('/api/admin/roles/'.$role->id)
            ->assertStatus(422)
            ->assertJson(['code' => 'ROL_IN_USE', 'details' => ['users_count' => 1]]);
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_system_role_codes_cannot_change(): void
    {
        $this->putJson('/api/admin/roles/'.$this->role('coordinator')->id, ['code' => 'coord'])
            ->assertStatus(422)
            ->assertJson(['code' => 'ROL_CODE_LOCKED']);
    }

    public function test_the_admin_role_always_keeps_role_management(): void
    {
        $admin = $this->role('admin');
        $withoutUpdate = $admin->permissions()->where('code', '!=', 'roles.update')->pluck('permissions.id')->all();

        $this->putJson('/api/admin/roles/'.$admin->id, ['permission_ids' => $withoutUpdate])
            ->assertStatus(422)
            ->assertJson(['code' => 'ROL_LOCKOUT']);
        $this->putJson('/api/admin/roles/'.$admin->id, ['is_active' => false])
            ->assertStatus(422)
            ->assertJson(['code' => 'ROL_LOCKOUT']);

        $this->assertTrue($admin->fresh()->hasPermissionCode('roles.update'));
    }

    public function test_permission_changes_are_applied_and_audited(): void
    {
        $role = $this->role('exam_officer');
        $ids = $role->permissions()->pluck('permissions.id')->all();
        $ids[] = Permission::query()->where('code', 'rooms.view')->value('id');

        $this->putJson('/api/admin/roles/'.$role->id, ['permission_ids' => $ids])->assertOk();

        $this->assertTrue($role->fresh()->hasPermissionCode('rooms.view'));
        $this->assertDatabaseHas('role_permissions', [
            'role_id' => $role->id,
            'permission_id' => end($ids),
            'granted_by' => $this->admin->id,
        ]);
    }

    public function test_a_deactivated_role_grants_nothing_and_its_members_cannot_sign_in(): void
    {
        $member = User::factory()->create(['role_id' => $this->role('coordinator')->id]);
        $this->assertTrue($member->canPermission('schedules.view'));

        $this->putJson('/api/admin/roles/'.$this->role('coordinator')->id, ['is_active' => false])->assertOk();

        $this->assertFalse($member->fresh()->canPermission('schedules.view'));
        $this->postJson('/api/auth/login', ['email' => $member->email, 'password' => 'password'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'AUTH_ROLE_INACTIVE');
    }

    public function test_the_presentation_migration_only_replaces_placeholders(): void
    {
        $this->role('admin')->update(['name_ar' => 'admin', 'name_en' => 'Admin', 'sidebar_color' => '#4361ee']);
        $this->role('student')->update(['name_ar' => 'طلاب الكلية', 'sidebar_color' => '#123456']);

        (require database_path('migrations/2026_09_11_000001_polish_system_role_presentation.php'))->up();

        $admin = $this->role('admin');
        $this->assertSame(['مدير النظام', 'System admin', '#5a43f0'], [$admin->name_ar, $admin->name_en, $admin->sidebar_color]);
        $student = $this->role('student');
        $this->assertSame(['طلاب الكلية', '#123456'], [$student->name_ar, $student->sidebar_color]);
    }
}

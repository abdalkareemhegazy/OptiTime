<?php

namespace Tests\Feature\Identity;

use App\Authorization\RbacCatalogue;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\UserRole;
use App\Services\Identity\PermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAssignmentTest extends TestCase
{
    use IdentityTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIdentityWorld();
    }

    /** An administrator who has already confirmed who they are. */
    private function actingAsSteppedUpAdmin()
    {
        $admin = $this->makeUser('admin');
        Sanctum::actingAs($admin);
        $this->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();

        return $admin;
    }

    public function test_the_sixteen_roles_of_the_plan_exist_with_their_reach(): void
    {
        $this->assertCount(16, RbacCatalogue::PRESENTATION);
        $this->assertSame(array_keys(RbacCatalogue::PRESENTATION), array_keys(RbacCatalogue::SCOPE_LEVELS));
        foreach (array_keys(RbacCatalogue::PRESENTATION) as $code) {
            $this->assertArrayHasKey($code, RbacCatalogue::GRANTS, "$code has a grant list");
            $this->assertSame(RbacCatalogue::SCOPE_LEVELS[$code], $this->role($code)->scope_level);
        }
        $this->assertSame('faculty', $this->role('dean')->scope_level);
        $this->assertSame('department', $this->role('department_head')->scope_level);
        // Nobody, the administrator included, holds every permission.
        foreach (RbacCatalogue::GRANTS as $code => $grants) {
            $this->assertNotEquals(count(RbacCatalogue::codes()), count(array_unique($grants)), "$code holds everything");
        }
    }

    public function test_every_permission_has_a_name_in_both_languages(): void
    {
        $this->getJson('/api/admin/permissions')->assertStatus(401);
        Sanctum::actingAs($this->makeUser('admin'));

        foreach ($this->getJson('/api/admin/permissions')->assertOk()->json() as $permission) {
            $this->assertNotEmpty($permission['name_ar'], $permission['code']);
            $this->assertNotEmpty($permission['name_en'], $permission['code']);
            $this->assertStringNotContainsString('_', $permission['name_en'], $permission['code']);
        }
        $this->assertTrue(collect($this->getJson('/api/admin/permissions')->json())->firstWhere('code', 'users.impersonate')['is_sensitive']);
    }

    public function test_a_new_account_holds_its_role_as_an_assignment(): void
    {
        $user = $this->makeUser('coordinator');

        $assignment = UserRole::query()->where('user_id', $user->id)->sole();
        $this->assertSame($this->role('coordinator')->id, $assignment->role_id);
        $this->assertSame('global', $assignment->scope_key);

        // Changing the primary role moves the assignment with it.
        $user->update(['role_id' => $this->role('executive')->id]);
        $this->assertSame($this->role('executive')->id, UserRole::query()->where('user_id', $user->id)->sole()->role_id);
    }

    public function test_an_account_can_hold_several_roles_each_with_its_reach(): void
    {
        $user = $this->makeUser('instructor');
        $this->actingAsSteppedUpAdmin();

        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [
                ['role_id' => $this->role('instructor')->id],
                ['role_id' => $this->role('department_head')->id, 'scope_type' => 'department', 'scope_id' => $this->department->id],
            ],
        ])->assertOk()->assertJsonCount(2, 'assignments');

        $session = $this->signIn($user->email)->assertOk();
        $roles = collect($session->json('roles'));
        $this->assertSame(['instructor', 'department_head'], $roles->pluck('key')->all());
        $head = $roles->firstWhere('key', 'department_head');
        $this->assertSame('department', $head['scope_type']);
        $this->assertSame('CE', $head['scope_code']);
        $this->assertSame('Civil engineering', $head['scope_name_en']);

        $resolver = PermissionResolver::for($user->fresh());
        $this->assertTrue($resolver->hasRole('department_head'));
        $this->assertTrue($resolver->reaches('instructor.schedule.view', null));
        $this->assertTrue($resolver->reaches('dashboard.view', $this->faculty->id));
    }

    public function test_a_role_is_never_given_a_narrower_reach_than_its_level(): void
    {
        $user = $this->makeUser('coordinator');
        $this->actingAsSteppedUpAdmin();

        // A dean runs a faculty: one department is too narrow.
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('dean')->id, 'scope_type' => 'department', 'scope_id' => $this->department->id]],
        ])->assertStatus(422)->assertJsonValidationErrors('assignments.0.scope_type');

        // A reach must name a real faculty.
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('dean')->id, 'scope_type' => 'faculty', 'scope_id' => $this->department->id]],
        ])->assertStatus(422)->assertJsonValidationErrors('assignments.0.scope_id');

        // The same role and reach twice is one assignment, not two.
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [
                ['role_id' => $this->role('dean')->id, 'scope_type' => 'faculty', 'scope_id' => $this->faculty->id],
                ['role_id' => $this->role('dean')->id, 'scope_type' => 'faculty', 'scope_id' => $this->faculty->id],
            ],
        ])->assertStatus(422);

        // A dean over every faculty is fine.
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('dean')->id, 'scope_type' => 'global']],
        ])->assertOk();
    }

    public function test_the_role_an_account_opens_in_must_be_one_it_holds(): void
    {
        $user = $this->makeUser('coordinator');
        $this->actingAsSteppedUpAdmin();

        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('coordinator')->id]],
            'primary_role_id' => $this->role('dean')->id,
        ])->assertStatus(422)->assertJsonPath('code', 'USR_PRIMARY_ROLE_MISSING');

        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [
                ['role_id' => $this->role('coordinator')->id],
                ['role_id' => $this->role('dean')->id, 'scope_type' => 'faculty', 'scope_id' => $this->faculty->id],
            ],
            'primary_role_id' => $this->role('dean')->id,
        ])->assertOk()->assertJsonPath('primary_role_id', $this->role('dean')->id);
        $this->assertSame($this->role('dean')->id, $user->fresh()->role_id);
    }

    public function test_an_acting_appointment_only_counts_during_its_period(): void
    {
        $user = $this->makeUser('instructor');
        $this->actingAsSteppedUpAdmin();

        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [
                ['role_id' => $this->role('instructor')->id],
                [
                    'role_id' => $this->role('academics_officer')->id,
                    'starts_at' => now()->addDay()->toIso8601String(),
                    'ends_at' => now()->addDays(10)->toIso8601String(),
                ],
            ],
        ])->assertOk();

        $this->assertFalse($user->fresh()->canPermission('semesters.view'));
        $this->travel(2)->days();
        $this->assertTrue($user->fresh()->canPermission('semesters.view'));
        $this->travel(10)->days();
        $this->assertFalse($user->fresh()->canPermission('semesters.view'));

        // Twelve days on, the confirmation from the start has long run out.
        $this->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [[
                'role_id' => $this->role('academics_officer')->id,
                'starts_at' => now()->toIso8601String(),
                'ends_at' => now()->subDay()->toIso8601String(),
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors('assignments.0.ends_at');
    }

    public function test_a_switched_off_role_grants_nothing_while_the_others_still_do(): void
    {
        $user = $this->makeUser('instructor');
        $this->actingAsSteppedUpAdmin();
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('instructor')->id], ['role_id' => $this->role('academics_officer')->id]],
        ])->assertOk();

        $this->role('academics_officer')->update(['is_active' => false]);

        $this->assertFalse($user->fresh()->canPermission('semesters.view'));
        $this->assertTrue($user->fresh()->canPermission('instructor.schedule.view'));
    }

    public function test_the_founding_the_last_and_your_own_administrator_role_are_kept(): void
    {
        $admin = $this->actingAsSteppedUpAdmin();
        $founding = $this->makeUser('admin');
        $founding->forceFill(['is_protected' => true])->save();

        $this->putJson('/api/admin/users/'.$founding->id.'/roles', [
            'assignments' => [['role_id' => $this->role('coordinator')->id]],
        ])->assertStatus(422)->assertJsonPath('code', 'USR_PROTECTED_ACCOUNT');

        $this->putJson('/api/admin/users/'.$admin->id.'/roles', [
            'assignments' => [['role_id' => $this->role('coordinator')->id]],
        ])->assertStatus(422)->assertJsonPath('code', 'USR_SELF_TARGET');

        // Adding a role to oneself is fine.
        $this->putJson('/api/admin/users/'.$admin->id.'/roles', [
            'assignments' => [['role_id' => $this->role('admin')->id], ['role_id' => $this->role('instructor')->id]],
        ])->assertOk();
    }

    public function test_changing_roles_asks_who_you_are_and_is_audited(): void
    {
        $user = $this->makeUser('coordinator');
        Sanctum::actingAs($this->makeUser('admin'));

        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('executive')->id]],
        ])->assertStatus(403)->assertJsonPath('code', 'AUTH_STEP_UP_REQUIRED');

        $this->postJson('/api/auth/step-up', ['password' => self::PASSWORD])->assertOk();
        $this->putJson('/api/admin/users/'.$user->id.'/roles', [
            'assignments' => [['role_id' => $this->role('executive')->id]],
        ])->assertOk();

        $entry = AuditLog::query()->where('action', 'users.roles_update')->firstOrFail();
        $this->assertSame(['coordinator@global'], $entry->before_data['roles']);
        $this->assertSame(['executive@global'], $entry->after_data['roles']);
    }

    public function test_a_role_held_as_a_second_role_cannot_be_deleted(): void
    {
        $custom = $this->role('employee')->replicate(['code']);
        $custom->code = 'lab_supervisor';
        $custom->is_system = false;
        $custom->save();
        $user = $this->makeUser('instructor');
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $custom->id]);
        $this->actingAsSteppedUpAdmin();

        $this->deleteJson('/api/admin/roles/'.$custom->id)
            ->assertStatus(422)
            ->assertJsonPath('code', 'ROL_IN_USE')
            ->assertJsonPath('details.users_count', 1);
    }

    public function test_a_system_role_keeps_its_reach_and_a_custom_role_chooses_one(): void
    {
        $this->actingAsSteppedUpAdmin();

        $this->putJson('/api/admin/roles/'.$this->role('dean')->id, ['scope_level' => 'global'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ROL_SCOPE_LOCKED');

        $created = $this->postJson('/api/admin/roles', [
            'code' => 'program_lead',
            'name_ar' => 'منسق البرنامج',
            'name_en' => 'Program lead',
            'scope_level' => 'department',
            'requires_two_factor' => true,
        ])->assertCreated();
        $this->assertSame('department', $created->json('scope_level'));
        $this->assertTrue($created->json('requires_two_factor'));
    }

    public function test_the_reach_of_a_permission_follows_its_assignments(): void
    {
        $other = Department::query()->create([
            'faculty_id' => $this->faculty->id, 'code' => 'ME', 'name_ar' => 'ميكانيك', 'name_en' => 'Mechanical',
        ]);
        // A head of one department and nothing else.
        $head = $this->makeUser('department_head');
        UserRole::query()->where('user_id', $head->id)->sole()->update([
            'scope_type' => 'department',
            'scope_id' => $this->department->id,
            'scope_key' => 'department:'.$this->department->id,
        ]);

        $resolver = PermissionResolver::for($head->fresh());
        $reach = $resolver->reachOf('dashboard.view');
        $this->assertFalse($reach['global']);
        $this->assertSame([$this->department->id], $reach['departments']);
        $this->assertTrue($resolver->reaches('dashboard.view', null, $this->department->id));
        $this->assertFalse($resolver->reaches('dashboard.view', null, $other->id));
        $this->assertFalse($resolver->reaches('dashboard.view', $this->faculty->id), 'a department does not reach its whole faculty');

        // A dean of the faculty reaches every department in it.
        $dean = $this->makeUser('dean');
        UserRole::query()->where('user_id', $dean->id)->sole()->update([
            'scope_type' => 'faculty',
            'scope_id' => $this->faculty->id,
            'scope_key' => 'faculty:'.$this->faculty->id,
        ]);
        $deanResolver = PermissionResolver::for($dean->fresh());
        $this->assertTrue($deanResolver->reaches('dashboard.view', $this->faculty->id, $other->id));

        // An instructor's role is personal, so it reaches without a scope.
        $this->assertTrue(PermissionResolver::for($this->makeUser('instructor'))->reaches('instructor.schedule.view', null));
    }
}

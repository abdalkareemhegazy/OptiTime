<?php

namespace Tests\Feature;

use App\Authorization\RbacCatalogue;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Seeders\RbacSeeder;
use Tests\TestCase;

/**
 * The permission catalogue and the router, held against each other.
 *
 * Two ways for this to go wrong, and neither announces itself: a route can ask
 * for a permission no seeder creates, so it is refused to everybody including
 * the administrator; or the catalogue can carry a code no route asks for, so a
 * role screen offers a switch that controls nothing. Both have to be caught
 * here, because a running system looks fine in either case until somebody is
 * locked out of a page.
 */
class RbacCatalogueTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Codes enforced by something other than the `permission:` middleware.
     *
     * `schedule.generate` guards the generation endpoints through
     * `AllowSchedulingAccess`, which waves local and testing through so a
     * developer can run a generation without signing in as a coordinator.
     *
     * The three exports are offered by the screens: a week or a grade report
     * is drawn in the browser from what the view permission already reads, so
     * no address asks for them.
     */
    private const ENFORCED_ELSEWHERE = [
        'schedule.generate',
        'instructor.schedule.export',
        'student.schedule.export',
        'student.grades.export',
    ];

    /** @return array<int, string> */
    private function enforcedByRouter(): array
    {
        $codes = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware)) {
                    continue;
                }
                if (preg_match('/(?:^permission|EnsurePermission):(.+)$/', $middleware, $match)) {
                    // `permission:first,second` lets any one of them through.
                    foreach (explode(',', $match[1]) as $code) {
                        $codes[] = trim($code);
                    }
                }
            }
        }
        sort($codes);

        return array_values(array_unique($codes));
    }

    public function test_every_permission_a_route_asks_for_is_in_the_catalogue(): void
    {
        $catalogue = RbacCatalogue::codes();
        // A code a migration replaced is accepted beside its replacements until it runs.
        $missing = array_values(array_diff($this->enforcedByRouter(), $catalogue, RbacCatalogue::RETIRED));

        $this->assertSame(
            [],
            $missing,
            'these are enforced on a route but nothing creates them, so nobody can ever be granted them: '
            .implode(', ', $missing),
        );
    }

    public function test_every_permission_in_the_catalogue_guards_something(): void
    {
        $enforced = array_merge($this->enforcedByRouter(), self::ENFORCED_ELSEWHERE);
        $idle = array_values(array_diff(RbacCatalogue::codes(), $enforced));

        $this->assertSame(
            [],
            $idle,
            'these sit in the catalogue but guard nothing, so a role screen offers a switch that does nothing: '
            .implode(', ', $idle),
        );
    }

    public function test_the_catalogue_reaches_the_database_whole(): void
    {
        $this->seed(RbacSeeder::class);

        $codes = RbacCatalogue::codes();
        $this->assertSame(count($codes), Permission::query()->count());
        $this->assertSame(
            [],
            array_values(array_diff($codes, Permission::query()->pluck('code')->all())),
        );
        // Every one is a system permission; none may be deleted from the UI.
        $this->assertSame(0, Permission::query()->where('is_system', false)->count());
    }

    public function test_every_role_a_grant_is_written_for_exists(): void
    {
        $this->seed(RbacSeeder::class);

        foreach (array_keys(RbacCatalogue::GRANTS) as $code) {
            $this->assertNotNull(
                Role::query()->where('code', $code)->first(),
                "a grant list is written for the role {$code}, which does not exist",
            );
        }
        foreach (array_keys(RbacCatalogue::PRESENTATION) as $code) {
            $role = Role::query()->where('code', $code)->firstOrFail();
            $this->assertTrue($role->is_system, "{$code} should be a system role");
        }
    }

    public function test_a_grant_never_names_a_permission_that_does_not_exist(): void
    {
        $catalogue = RbacCatalogue::codes();
        foreach (RbacCatalogue::GRANTS as $role => $codes) {
            $unknown = array_values(array_diff($codes, $catalogue));
            $this->assertSame([], $unknown, "{$role} is granted codes that do not exist: ".implode(', ', $unknown));
        }
    }

    /**
     * Endpoints that answer for the signed-in person's own record.
     *
     * They resolve `$request->user()->instructor` or `->student` and refuse
     * without one, so granting these to a role whose people have no such record
     * puts a link in the navigation that can only fail.
     */
    private const SELF_REFERENTIAL = [
        'instructor_availability.view', 'instructor_availability.update',
        'instructor.schedule.view', 'instructor.schedule.export',
        'instructor.requests.view', 'instructor.requests.create',
        'instructor.requests.update', 'instructor.requests.delete',
        'student.schedule.view', 'student.schedule.export',
        'student.grades.view', 'student.grades.export',
    ];

    public function test_the_administrator_holds_what_it_operates(): void
    {
        $this->seed(RbacSeeder::class);

        $held = Role::query()->where('code', 'admin')->with('permissions:id,code')
            ->firstOrFail()->permissions->pluck('code')->all();

        $this->assertSame(
            [],
            array_values(array_diff(RbacCatalogue::GRANTS['admin'], $held)),
            'the administrator is missing something its own screens need',
        );
        $this->assertSame(
            [],
            array_values(array_diff($held, RbacCatalogue::GRANTS['admin'])),
            'the administrator holds something no grant list asks for',
        );
    }

    public function test_the_administrator_does_not_hold_another_role_job(): void
    {
        $this->seed(RbacSeeder::class);

        $held = Role::query()->where('code', 'admin')->with('permissions:id,code')
            ->firstOrFail()->permissions->pluck('code')->all();

        // Somebody else's work: the coordinator's board, the exams office's
        // mark sheets, management's readings.
        foreach (['examinations', 'reporting'] as $group) {
            foreach (RbacCatalogue::CATALOGUE[$group] as $code) {
                $this->assertNotContains($code, $held, "the administrator should not hold {$code}");
            }
        }
        foreach (['schedules.create', 'schedules.publish', 'schedule.generate', 'lecture_requests.view'] as $code) {
            $this->assertNotContains($code, $held, "the administrator should not hold {$code}");
        }
    }

    public function test_nobody_is_granted_a_screen_they_have_no_record_for(): void
    {
        $this->seed(RbacSeeder::class);

        // Only the roles whose people carry an instructor or student row may
        // hold these; anyone else following the link gets a refusal.
        $allowed = ['instructor' => 'instructor.', 'student' => 'student.'];

        foreach (RbacCatalogue::GRANTS as $role => $codes) {
            foreach (array_intersect($codes, self::SELF_REFERENTIAL) as $code) {
                $prefix = $allowed[$role] ?? null;
                $ownsIt = $prefix !== null
                    && (str_starts_with($code, $prefix) || ($role === 'instructor' && str_starts_with($code, 'instructor_')));
                $this->assertTrue(
                    $ownsIt,
                    "{$role} is granted {$code}, which answers only for a record its people do not have",
                );
            }
        }
    }

    public function test_a_withdrawn_permission_is_taken_out_of_the_table(): void
    {
        $this->seed(RbacSeeder::class);

        // A code from an earlier release that the catalogue has since dropped.
        $stale = Permission::query()->create([
            'code' => 'coordinator_rooms.view',
            'module' => 'coordinator_rooms',
            'action' => 'view',
            'description' => 'withdrawn',
            'is_system' => true,
        ]);
        Role::query()->where('code', 'coordinator')->firstOrFail()
            ->permissions()->attach($stale->id);

        $this->seed(RbacSeeder::class);

        $this->assertNull(
            Permission::query()->where('code', 'coordinator_rooms.view')->first(),
            'a withdrawn permission must not stay on the roles screen guarding nothing',
        );
        $this->assertSame(count(RbacCatalogue::codes()), Permission::query()->count());
    }

    public function test_a_permission_somebody_added_by_hand_is_left_alone(): void
    {
        $this->seed(RbacSeeder::class);

        $theirs = Permission::query()->create([
            'code' => 'local_thing.view',
            'module' => 'local_thing',
            'action' => 'view',
            'description' => 'added by an administrator',
            'is_system' => false,
        ]);

        $this->seed(RbacSeeder::class);

        $this->assertNotNull(Permission::query()->find($theirs->id));
    }

    public function test_re_seeding_keeps_what_an_administrator_changed(): void
    {
        $this->seed(RbacSeeder::class);

        $role = Role::query()->where('code', 'coordinator')->firstOrFail();
        $role->update(['name_en' => 'Timetabling office', 'sidebar_color' => '#123456']);
        $role->permissions()->detach($role->permissions->pluck('id')->all());

        $this->seed(RbacSeeder::class);

        $fresh = Role::query()->where('code', 'coordinator')->with('permissions:id,code')->firstOrFail();
        $this->assertSame('Timetabling office', $fresh->name_en, 'a renamed role keeps its name');
        $this->assertSame('#123456', $fresh->sidebar_color);
        // The grants, though, are brought back into line.
        $this->assertSame(
            [],
            array_values(array_diff(RbacCatalogue::GRANTS['coordinator'], $fresh->permissions->pluck('code')->all())),
        );
    }
}

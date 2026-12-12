<?php

namespace Tests\Feature;

use App\Models\ScheduleSetting;
use App\Models\User;
use App\Scheduling\ConstraintCatalogue;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ScheduleSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every screen a clean installation opens with must actually open.
 *
 * The demo data used to be part of `DatabaseSeeder`, so a fresh database
 * happened to carry a `schedule_settings` row. Once the demo world moved out,
 * nothing created one — and the scheduling rules screen fetches that singleton
 * with `firstOrFail`, so it answered 404 on a brand new installation. Nothing
 * creates it on demand, which made the screen unreachable for good.
 *
 * The test walks what an administrator can open straight after seeding, so a
 * screen that needs configuration nobody seeds cannot go unnoticed again.
 */
class CleanInstallTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::query()->where('email', 'admin@optitime.local')->firstOrFail();
    }

    public function test_a_clean_install_has_a_teaching_week(): void
    {
        $this->seed(DatabaseSeeder::class);

        $settings = ScheduleSetting::query()->with(['studyDays', 'breakTimes', 'constraints'])->first();
        $this->assertNotNull($settings, 'a clean install must come up with scheduling rules');
        $this->assertCount(5, $settings->studyDays, 'Sunday to Thursday');
        $this->assertCount(1, $settings->breakTimes);

        // Every rule the generator knows about has a row, or the screen cannot
        // show it and nobody can turn it off.
        $hard = $settings->constraints->where('category', 'hard')->pluck('constraint_key')->all();
        $soft = $settings->constraints->where('category', 'soft')->pluck('constraint_key')->all();
        $this->assertSame([], array_values(array_diff(ConstraintCatalogue::hardKeys(), $hard)));
        $this->assertSame([], array_values(array_diff(ConstraintCatalogue::softKeys(), $soft)));
    }

    public function test_the_scheduling_rules_screen_opens_on_a_clean_install(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs($this->admin());

        $response = $this->getJson('/api/admin/schedule-settings/current');

        $response->assertOk();
        $this->assertNotEmpty($response->json('study_days') ?? $response->json('studyDays') ?? []);
    }

    /**
     * Everything in the administrator's navigation, on a database with nothing
     * in it but the seed. An empty list is a fine answer; a refusal or a 404 is
     * a screen that cannot be opened at all.
     */
    public function test_every_screen_the_administrator_is_offered_answers(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs($this->admin());

        foreach ([
            '/api/admin/users',
            '/api/admin/roles',
            '/api/admin/permissions',
            '/api/admin/faculties',
            '/api/admin/departments',
            '/api/admin/specializations',
            '/api/admin/courses',
            '/api/admin/sections',
            '/api/admin/semesters',
            '/api/admin/rooms',
            '/api/admin/resources',
            '/api/admin/instructors',
            '/api/admin/students',
            '/api/admin/audit-logs',
            '/api/admin/schedule-settings/current',
            '/api/notifications',
            '/api/profile',
        ] as $path) {
            $this->getJson($path)->assertOk("{$path} does not answer on a clean install");
        }
    }

    public function test_the_settings_seeder_never_makes_a_second_row(): void
    {
        $this->seed(DatabaseSeeder::class);
        $first = ScheduleSetting::query()->firstOrFail();

        $this->seed(ScheduleSettingsSeeder::class);

        $this->assertSame(1, ScheduleSetting::query()->count());
        $this->assertSame((string) $first->id, (string) ScheduleSetting::query()->value('id'));
    }

    public function test_the_coordinator_screens_answer_on_a_clean_install(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        // The board reads the teaching week; without it the coordinator's own
        // home screen has no day window to draw.
        foreach ([
            '/api/coordinator/schedule-board-context',
            '/api/coordinator/schedules',
            '/api/coordinator/lecture-requests',
            '/api/admin/rooms',
            '/api/admin/resources',
            '/api/admin/courses',
            '/api/admin/sections',
        ] as $path) {
            $this->getJson($path)->assertOk("{$path} does not answer on a clean install");
        }
    }
}

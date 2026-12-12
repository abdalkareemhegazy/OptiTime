<?php

namespace Tests\Feature\Scheduling;

use App\Models\TimeSlot;
use App\Scheduling\ScheduleSettings;
use App\Scheduling\TimeGrid;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The shape of a teaching day: when it is open, and for what.
 *
 * Not a row of fixed periods — a lecture is still as long as it needs to be —
 * but the stretches of the day inside which lectures may sit at all.
 */
class DayShapeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    protected function adminToken(): string
    {
        return $this->postJson('/api/auth/login', [
            'email' => 'admin@optitime.local',
            'password' => env('ADMIN_PASSWORD'),
        ])->assertOk()->json('token');
    }

    /** @param  list<array{day:string,start:string,end:string}>  $windows */
    private function settings(array $windows = [], array $overrides = []): ScheduleSettings
    {
        return ScheduleSettings::fromArray($overrides + [
            'study_days' => ['sunday' => true, 'thursday' => true],
            'day_start' => '08:00',
            'day_end' => '18:00',
            'step_minutes' => 30,
            'gap_minutes' => 0,
            'break_times' => [],
            'day_windows' => $windows,
            'hard_constraints' => [],
            'soft_constraints' => [],
            'room_constraints' => [],
            'load_settings' => [],
            'capacity_threshold' => 1.0,
            'max_daily_lectures' => 0,
        ]);
    }

    public function test_a_day_nobody_shaped_is_open_all_day(): void
    {
        $grid = TimeGrid::for($this->settings());

        $this->assertTrue($grid->isLegal('sunday', 8 * 60, 10 * 60));
        $this->assertTrue($grid->isLegal('sunday', 16 * 60, 18 * 60));
    }

    public function test_a_shaped_day_is_open_only_inside_its_stretches(): void
    {
        // Thursday is a half day; Sunday is left alone.
        $grid = TimeGrid::for($this->settings([
            ['day' => 'thursday', 'start' => '08:00', 'end' => '12:00', 'kind' => 'standard'],
        ]));

        $this->assertTrue($grid->isLegal('thursday', 8 * 60, 10 * 60));
        $this->assertTrue($grid->isLegal('thursday', 10 * 60, 12 * 60));
        // Past noon Thursday is closed…
        $this->assertFalse($grid->isLegal('thursday', 12 * 60, 14 * 60));
        // …and a lecture may not run out through the end of the stretch.
        $this->assertFalse($grid->isLegal('thursday', 11 * 60, 13 * 60));

        // Shaping Thursday must not quietly close Sunday.
        $this->assertTrue($grid->isLegal('sunday', 15 * 60, 17 * 60));
    }

    public function test_a_lecture_may_not_straddle_the_gap_between_two_stretches(): void
    {
        // A morning session and an evening one, with the afternoon closed.
        $grid = TimeGrid::for($this->settings([
            ['day' => 'sunday', 'start' => '08:00', 'end' => '12:00', 'kind' => 'standard'],
            ['day' => 'sunday', 'start' => '16:00', 'end' => '18:00', 'kind' => 'evening'],
        ]));

        $this->assertTrue($grid->isLegal('sunday', 8 * 60, 12 * 60));
        $this->assertTrue($grid->isLegal('sunday', 16 * 60, 18 * 60));
        $this->assertFalse($grid->isLegal('sunday', 13 * 60, 15 * 60));
        $this->assertFalse($grid->isLegal('sunday', 11 * 60, 17 * 60));
    }

    public function test_the_places_offered_follow_the_shape(): void
    {
        $grid = TimeGrid::for($this->settings([
            ['day' => 'thursday', 'start' => '08:00', 'end' => '11:00', 'kind' => 'standard'],
        ]));

        $thursday = array_values(array_filter(
            $grid->cellsFor(120),
            fn ($cell) => $cell->day === 'thursday',
        ));
        $starts = array_map(fn ($cell) => $cell->startHhmm(), $thursday);

        // Two hours fit at 08:00, 08:30 and 09:00 — and nowhere after that.
        $this->assertSame(['08:00', '08:30', '09:00'], $starts);
    }

    public function test_the_longest_lecture_a_shaped_day_holds(): void
    {
        $grid = TimeGrid::for($this->settings([
            ['day' => 'thursday', 'start' => '08:00', 'end' => '11:00', 'kind' => 'standard'],
            ['day' => 'sunday', 'start' => '09:00', 'end' => '13:00', 'kind' => 'standard'],
        ]));

        // The widest stretch anywhere in the week: Sunday's four hours.
        $this->assertSame(4 * 60, $grid->longestFit());
    }

    public function test_the_screen_saves_and_reads_back_the_shape(): void
    {
        $token = $this->adminToken();

        $saved = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/admin/time-slots', ['slots' => [
                ['day_value' => 'thu', 'starts_at' => '08:00', 'ends_at' => '12:00', 'kind' => 'standard'],
                ['day_value' => 'sun', 'starts_at' => '13:00', 'ends_at' => '16:00', 'kind' => 'lab'],
            ]])->assertOk();

        $this->assertCount(2, $saved->json('slots'));
        $this->assertSame('08:00', collect($saved->json('slots'))->firstWhere('day_value', 'thu')['starts_at']);
        $this->assertSame('lab', collect($saved->json('slots'))->firstWhere('day_value', 'sun')['kind']);

        // Saving again with one keeps its id and drops the other.
        $keep = collect($saved->json('slots'))->firstWhere('day_value', 'thu');
        $second = $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson('/api/admin/time-slots', ['slots' => [$keep]])
            ->assertOk();

        $this->assertCount(1, $second->json('slots'));
        $this->assertSame($keep['id'], $second->json('slots.0.id'));
        $this->assertSame(1, TimeSlot::query()->count());
    }

    public function test_a_stretch_outside_the_teaching_day_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->putJson('/api/admin/time-slots', ['slots' => [
                ['day_value' => 'sun', 'starts_at' => '06:00', 'ends_at' => '09:00', 'kind' => 'standard'],
            ]])
            ->assertStatus(422);

        $this->assertSame(0, TimeSlot::query()->count());
    }

    public function test_two_stretches_of_one_day_may_not_overlap(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->putJson('/api/admin/time-slots', ['slots' => [
                ['day_value' => 'sun', 'starts_at' => '08:00', 'ends_at' => '12:00', 'kind' => 'standard'],
                ['day_value' => 'sun', 'starts_at' => '11:00', 'ends_at' => '14:00', 'kind' => 'standard'],
            ]])
            ->assertStatus(422);

        $this->assertSame(0, TimeSlot::query()->count());
    }

    public function test_a_backwards_stretch_is_refused(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->adminToken())
            ->putJson('/api/admin/time-slots', ['slots' => [
                ['day_value' => 'sun', 'starts_at' => '14:00', 'ends_at' => '12:00', 'kind' => 'standard'],
            ]])
            ->assertStatus(422);
    }

    public function test_only_the_active_stretches_shape_the_week(): void
    {
        TimeSlot::query()->create([
            'day_value' => 'thu',
            'starts_at' => '08:00',
            'ends_at' => '12:00',
            'kind' => 'standard',
            'is_active' => false,
        ]);

        $settings = \App\Services\ScheduleSettingsLoader::toScheduleSettings(
            \App\Models\ScheduleSetting::query()->orderBy('created_at')->firstOrFail()
        );

        // Switched off, it shapes nothing: the day is open as it always was.
        $this->assertSame([], $settings->dayWindows('thursday'));

        TimeSlot::query()->update(['is_active' => true]);
        $shaped = \App\Services\ScheduleSettingsLoader::toScheduleSettings(
            \App\Models\ScheduleSetting::query()->orderBy('created_at')->firstOrFail()
        );
        $this->assertCount(1, $shaped->dayWindows('thursday'));
    }
}

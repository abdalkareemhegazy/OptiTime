<?php

namespace Tests\Feature;

use App\Models\ScheduleSetting;
use App\Models\ScheduleSettingConstraint;
use App\Models\User;
use App\Scheduling\ConstraintCatalogue;
use App\Scheduling\ScheduleSettings;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ScheduleConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function current(): array
    {
        return $this->getJson('/api/admin/schedule-settings/current')->assertOk()->json();
    }

    /** The saved settings, ready to send back with one thing changed. */
    private function payload(array $overrides = []): array
    {
        $current = $this->current();
        unset($current['id']);

        return array_merge($current, $overrides);
    }

    public function test_every_rule_the_generator_reads_is_reported(): void
    {
        $row = $this->current();

        $this->assertEqualsCanonicalizing(
            ConstraintCatalogue::hardKeys(),
            array_column($row['hard_constraints'], 'key'),
        );
        $this->assertEqualsCanonicalizing(
            ConstraintCatalogue::softKeys(),
            array_column($row['soft_constraints'], 'key'),
        );
    }

    public function test_a_rule_with_no_stored_row_is_still_reported_with_the_state_it_runs_under(): void
    {
        ScheduleSettingConstraint::query()
            ->where('category', 'hard')
            ->where('constraint_key', 'no_room_overlap')
            ->delete();

        $rule = collect($this->current()['hard_constraints'])->firstWhere('key', 'no_room_overlap');

        $this->assertNotNull($rule, 'a rule without a row disappeared from the screen');
        $this->assertTrue($rule['enabled'], 'a missing safety rule must still read as enforced');
        $this->assertFalse($rule['stored']);
    }

    public function test_a_missing_safety_rule_is_still_enforced_by_the_solver(): void
    {
        $settings = ScheduleSettings::fromArray(['hard_constraints' => []]);

        $this->assertTrue($settings->isHardEnabled('no_room_overlap'));
        $this->assertTrue($settings->isHardEnabled('no_instructor_overlap'));
        $this->assertTrue($settings->isHardEnabled('room_capacity'));
        // These two say whether a limit is a wall; absent means "not a wall".
        $this->assertFalse($settings->isHardEnabled('capacity_threshold'));
        $this->assertFalse($settings->isHardEnabled('max_daily_lectures'));

        $stored = ScheduleSettings::fromArray([
            'hard_constraints' => ['no_room_overlap' => ['enabled' => false]],
        ]);
        $this->assertFalse($stored->isHardEnabled('no_room_overlap'), 'a stored choice must win over the default');
    }

    public function test_a_rule_the_generator_does_not_know_is_refused(): void
    {
        $payload = $this->payload();
        $payload['hard_constraints'][] = ['key' => 'invented_rule', 'enabled' => true];

        $this->putJson('/api/admin/schedule-settings/current', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('hard_constraints.'.(count($payload['hard_constraints']) - 1).'.key');
    }

    public function test_the_older_spelling_of_a_soft_rule_is_understood(): void
    {
        $payload = $this->payload();
        $payload['soft_constraints'] = [['key' => 'instructor_pref', 'enabled' => true, 'weight' => 4]];

        $this->putJson('/api/admin/schedule-settings/current', $payload)->assertOk();

        $rule = collect($this->current()['soft_constraints'])->firstWhere('key', 'instructor_preferences');
        $this->assertTrue($rule['enabled']);
        $this->assertEquals(4.0, $rule['weight']);
    }

    public function test_breaks_have_to_sit_inside_the_teaching_day_and_not_overlap(): void
    {
        $day = ['day_start' => '08:00', 'day_end' => '16:00'];

        $this->putJson('/api/admin/schedule-settings/current', $this->payload($day + [
            'break_times' => [['key' => 'late', 'start' => '17:00', 'end' => '17:30', 'enabled' => true]],
        ]))->assertStatus(422)->assertJsonValidationErrors('break_times.0.start');

        $this->putJson('/api/admin/schedule-settings/current', $this->payload($day + [
            'break_times' => [
                ['key' => 'one', 'start' => '12:00', 'end' => '13:00', 'enabled' => true],
                ['key' => 'two', 'start' => '12:30', 'end' => '13:30', 'enabled' => true],
            ],
        ]))->assertStatus(422)->assertJsonValidationErrors('break_times.1.start');

        $this->putJson('/api/admin/schedule-settings/current', $this->payload($day + [
            'break_times' => [['key' => 'backwards', 'start' => '13:00', 'end' => '12:00', 'enabled' => true]],
        ]))->assertStatus(422)->assertJsonValidationErrors('break_times.0.end');

        // Switched off, it blocks nothing, so it is nobody's business where it sits.
        $this->putJson('/api/admin/schedule-settings/current', $this->payload($day + [
            'break_times' => [['key' => 'parked', 'start' => '17:00', 'end' => '17:30', 'enabled' => false]],
        ]))->assertOk();
    }

    public function test_the_week_needs_a_day_and_the_day_needs_a_lecture(): void
    {
        $days = collect($this->current()['study_days'])
            ->map(fn ($day) => ['value' => $day['value'], 'enabled' => false])
            ->all();

        $this->putJson('/api/admin/schedule-settings/current', $this->payload(['study_days' => $days]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('study_days');

        $this->putJson('/api/admin/schedule-settings/current', $this->payload([
            'day_start' => '08:00',
            'day_end' => '08:15',
            'step_minutes' => 30,
            'break_times' => [],
        ]))->assertStatus(422)->assertJsonValidationErrors('day_end');
    }

    public function test_the_settings_survive_a_round_trip(): void
    {
        $payload = $this->payload([
            'day_start' => '09:00',
            'day_end' => '17:00',
            'step_minutes' => 15,
            'gap_minutes' => 10,
            'max_daily_lectures' => 3,
            'capacity_threshold' => 80,
            'break_times' => [['key' => 'lunch_break', 'start' => '13:00', 'end' => '14:00', 'enabled' => true]],
        ]);
        $payload['hard_constraints'] = array_map(
            fn ($rule) => ['key' => $rule['key'], 'enabled' => $rule['key'] === 'instructor_availability' ? true : $rule['enabled']],
            $payload['hard_constraints'],
        );

        $this->putJson('/api/admin/schedule-settings/current', $payload)->assertOk();

        $saved = $this->current();
        $this->assertSame('09:00', $saved['day_start']);
        $this->assertSame(15, $saved['step_minutes']);
        $this->assertSame(3, $saved['max_daily_lectures']);
        $this->assertSame(80, $saved['capacity_threshold']);
        $this->assertTrue(collect($saved['hard_constraints'])->firstWhere('key', 'instructor_availability')['enabled']);
        $this->assertCount(1, $saved['break_times']);

        // And the solver reads back what the screen saved.
        $settings = \App\Services\ScheduleSettingsLoader::toScheduleSettings(
            ScheduleSetting::query()->orderBy('created_at')->firstOrFail()
        );
        $this->assertTrue($settings->isHardEnabled('instructor_availability'));
        $this->assertSame(15, $settings->stepMinutes());
    }
}

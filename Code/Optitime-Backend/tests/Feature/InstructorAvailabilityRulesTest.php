<?php

namespace Tests\Feature;

use App\Models\InstructorAvailabilityCell;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What an availability slot is allowed to be.
 *
 * Every cell used to be taken as sent: the day was a free string handed to
 * DayMapping, which returns whatever it does not recognise unchanged, so a
 * misspelling became a day of the week; a slot could end before it began, sit
 * outside the teaching day, fall on a day nobody teaches, or cover an hour
 * another slot already covered — and repeating a saved slot reached the unique
 * index and came back as a server error instead of something a screen can say.
 */
class InstructorAvailabilityRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->where('email', 'instructor1@optitime.local')->firstOrFail());
    }

    /** Named for what it does: `post` is taken by the framework's own helper. */
    private function saveSlot(array $body)
    {
        return $this->postJson('/api/instructor/availabilities', $body);
    }

    private function slot(array $overrides = []): array
    {
        return array_merge([
            'day_of_week' => 'mon',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'status' => 'preferred',
        ], $overrides);
    }

    public function test_a_real_slot_is_still_accepted(): void
    {
        $this->saveSlot($this->slot())->assertCreated();
        $this->assertSame(1, InstructorAvailabilityCell::query()->count());
    }

    public function test_a_day_that_is_not_a_day_is_refused(): void
    {
        // DayMapping hands back anything it does not know, so "garbage" used to
        // be stored as the day and no screen could ever show it.
        $response = $this->saveSlot($this->slot(['day_of_week' => 'garbage']))->assertStatus(422);

        $this->assertSame('day_unknown', $response->json('code'));
        $this->assertSame(0, InstructorAvailabilityCell::query()->count());
    }

    public function test_the_long_name_of_a_day_is_understood(): void
    {
        $this->saveSlot($this->slot(['day_of_week' => 'monday']))->assertCreated();

        $this->assertSame('mon', InstructorAvailabilityCell::query()->firstOrFail()->day_value);
    }

    public function test_a_slot_that_ends_before_it_starts_is_refused(): void
    {
        $response = $this->saveSlot($this->slot(['start_time' => '11:00', 'end_time' => '10:00']))
            ->assertStatus(422);

        $this->assertSame('time_backwards', $response->json('code'));
    }

    public function test_a_slot_outside_the_teaching_day_is_refused(): void
    {
        // Nothing can ever be scheduled at five in the morning, so keeping the
        // cell would only mislead whoever reads the grid.
        $response = $this->saveSlot($this->slot(['start_time' => '05:00', 'end_time' => '06:00']))
            ->assertStatus(422);

        $this->assertSame('outside_day', $response->json('code'));
        $this->assertNotEmpty($response->json('day_start'));
    }

    public function test_a_slot_on_a_day_nobody_teaches_is_refused(): void
    {
        $response = $this->saveSlot($this->slot(['day_of_week' => 'fri']))->assertStatus(422);

        $this->assertSame('not_study_day', $response->json('code'));
    }

    public function test_a_status_that_means_nothing_is_refused(): void
    {
        $response = $this->saveSlot($this->slot(['status' => 'maybe']))->assertStatus(422);

        $this->assertSame('status_unknown', $response->json('code'));
    }

    public function test_the_same_slot_twice_is_refused_rather_than_failing(): void
    {
        $this->saveSlot($this->slot())->assertCreated();

        // The table has a unique index on this; it used to surface as a 500.
        $response = $this->saveSlot($this->slot())->assertStatus(422);

        $this->assertSame('duplicate', $response->json('code'));
        $this->assertSame(1, InstructorAvailabilityCell::query()->count());
    }

    public function test_a_slot_overlapping_one_already_saved_is_refused(): void
    {
        $this->saveSlot($this->slot(['start_time' => '09:00', 'end_time' => '11:00']))->assertCreated();

        $response = $this->saveSlot($this->slot(['start_time' => '10:00', 'end_time' => '12:00']))
            ->assertStatus(422);

        $this->assertSame('overlaps', $response->json('code'));
        $this->assertSame('09:00', $response->json('start'));
        $this->assertSame(1, InstructorAvailabilityCell::query()->count());
    }

    public function test_a_slot_on_another_day_does_not_count_as_an_overlap(): void
    {
        $this->saveSlot($this->slot(['day_of_week' => 'mon']))->assertCreated();
        $this->saveSlot($this->slot(['day_of_week' => 'tue']))->assertCreated();

        $this->assertSame(2, InstructorAvailabilityCell::query()->count());
    }

    public function test_moving_a_slot_onto_another_is_refused_and_changes_nothing(): void
    {
        $first = $this->saveSlot($this->slot(['start_time' => '09:00', 'end_time' => '10:00']))
            ->assertCreated()
            ->json('id');
        $this->saveSlot($this->slot(['start_time' => '11:00', 'end_time' => '12:00']))->assertCreated();

        // An edit is checked against what the cell would become, not only
        // against the field that was sent.
        $response = $this->putJson("/api/instructor/availabilities/{$first}", ['start_time' => '11:00', 'end_time' => '12:00'])
            ->assertStatus(422);

        $this->assertSame('duplicate', $response->json('code'));
        // Still where it was: a refused move writes nothing at all.
        $this->assertSame('09:00', substr(InstructorAvailabilityCell::query()->findOrFail($first)->start_time, 0, 5));
    }

    public function test_a_slot_can_still_be_moved_somewhere_free(): void
    {
        $id = $this->saveSlot($this->slot())->assertCreated()->json('id');

        $this->putJson("/api/instructor/availabilities/{$id}", ['day_of_week' => 'wed'])->assertOk();

        $this->assertSame('wed', InstructorAvailabilityCell::query()->findOrFail($id)->day_value);
    }
}

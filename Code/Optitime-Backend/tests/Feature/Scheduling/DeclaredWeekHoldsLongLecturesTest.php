<?php

namespace Tests\Feature\Scheduling;

use App\Models\CourseSectionInstructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\ScheduleSettingConstraint;
use App\Models\ScheduleSettingStudyDay;
use App\Models\Semester;
use App\Services\ScheduleGenerateService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A teacher marks their week one cell at a time, and a lecture is one block.
 *
 * Nine to twelve is entered as three separate hours, so a two-hour lecture fit
 * none of them and the whole run died on the first event with "zero feasible
 * candidates". Touching cells are one stretch, and where the stretches really
 * are too short the lecture is split rather than left unplaceable.
 */
class DeclaredWeekHoldsLongLecturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        ScheduleSettingConstraint::query()
            ->where('constraint_key', 'instructor_availability')
            ->update(['enabled' => true]);
    }

    /**
     * Give every teacher the same declared week, cell by cell.
     *
     * @param  list<array{0: string, 1: string}>  $hours
     */
    private function declareForEveryone(array $hours): void
    {
        InstructorAvailabilityCell::query()->delete();
        InstructorAvailabilityProfile::query()->delete();

        // The same shape on every teaching day, or the daily cap on lectures
        // makes the week impossible for reasons that have nothing to do with
        // what is being tested here.
        $days = ScheduleSettingStudyDay::query()->where('enabled', true)->pluck('day_value');

        foreach (CourseSectionInstructor::query()->pluck('instructor_id')->unique() as $instructorId) {
            $profile = InstructorAvailabilityProfile::query()->create([
                'instructor_id' => $instructorId,
            ]);
            foreach ($days as $day) {
                foreach ($hours as [$start, $end]) {
                    InstructorAvailabilityCell::query()->create([
                        'availability_profile_id' => $profile->id,
                        'day_value' => $day,
                        'start_time' => $start,
                        'end_time' => $end,
                        'status' => 'preferred',
                    ]);
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private function generate(): array
    {
        $semesterId = (string) Semester::query()->where('is_active', true)->value('id');

        return (new ScheduleGenerateService)->generate(
            'backtracking', $semesterId, null, null, null, null, 4242, null, null
        );
    }

    private function minutesOf(array $session): int
    {
        $toMin = static function (string $time): int {
            [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

            return $h * 60 + $m;
        };

        return $toMin((string) $session['end']) - $toMin((string) $session['start']);
    }

    public function test_hours_declared_one_by_one_make_a_stretch_a_long_lecture_fits(): void
    {
        // 08:00 to 12:00, entered as four separate hours.
        $this->declareForEveryone([
            ['08:00', '09:00'],
            ['09:00', '10:00'],
            ['10:00', '11:00'],
            ['11:00', '12:00'],
        ]);

        $result = $this->generate();

        $this->assertTrue($result['success'], (string) ($result['reason'] ?? 'generation failed'));
        $sessions = $result['sessions'] ?? [];
        $this->assertNotEmpty($sessions);

        // Every lecture sits in the declared morning, and the longest of them
        // is longer than any single cell the teacher ticked.
        $longest = 0;
        foreach ($sessions as $session) {
            $this->assertGreaterThanOrEqual('08:00', (string) $session['start']);
            $this->assertLessThanOrEqual('12:00', (string) $session['end']);
            $longest = max($longest, $this->minutesOf($session));
        }

        $this->assertGreaterThan(60, $longest, 'no lecture outgrew the single hour it was ticked in');
    }
}

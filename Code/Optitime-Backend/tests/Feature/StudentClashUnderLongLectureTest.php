<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\CourseSectionInstructor;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Services\ScheduleSessionStudentAssignmentService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A student in two places at once is found however the lectures are laid out.
 *
 * The check compared each lecture only with the one just before it. A student
 * in a four-hour lecture from eight to twelve, and in two short ones at nine
 * and at eleven, sorts as three in a row: the second clashes with the first
 * and is caught, but the third starts after the second ends and was let
 * through — although it sits inside the first.
 */
class StudentClashUnderLongLectureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /** @param list<array{0: string, 1: string}> $times */
    private function planWithOneStudentIn(array $times): string
    {
        $semesterId = (string) Semester::query()->where('is_active', true)->value('id');
        $plan = SemesterSchedulePlan::query()->create(['semester_id' => $semesterId, 'status' => 'draft']);
        $link = CourseSectionInstructor::query()->with('section')->firstOrFail();
        $offering = CourseOffering::query()
            ->where('semester_id', $semesterId)
            ->where('course_id', $link->section->course_id)
            ->firstOrFail();
        $room = Room::query()->firstOrFail();
        $student = (string) Student::query()->value('user_id');

        foreach ($times as [$start, $end]) {
            $session = ScheduleSession::query()->create([
                'schedule_plan_id' => $plan->id,
                'room_id' => $room->id,
                'section_instructor_id' => $link->id,
                'course_offering_id' => $offering->id,
                'day_value' => 'sun',
                'start_time' => $start,
                'end_time' => $end,
            ]);
            ScheduleSessionStudent::query()->create([
                'schedule_session_id' => $session->id,
                'student_id' => $student,
                'assignment_source' => 'manual',
            ]);
        }

        return (string) $plan->id;
    }

    public function test_a_short_lecture_inside_a_long_one_is_a_clash(): void
    {
        // 09:00-10:00 and 11:00-12:00 do not touch each other, but both sit
        // inside 08:00-12:00. The ordering puts the eleven o'clock one last.
        $planId = $this->planWithOneStudentIn([
            ['08:00:00', '12:00:00'],
            ['09:00:00', '10:00:00'],
            ['11:00:00', '12:00:00'],
        ]);

        $errors = app(ScheduleSessionStudentAssignmentService::class)->detectStudentOverlapErrorsForPlan($planId);

        $this->assertCount(1, $errors, 'one student, one day with a clash');
    }

    public function test_lectures_back_to_back_are_not_a_clash(): void
    {
        $planId = $this->planWithOneStudentIn([
            ['08:00:00', '10:00:00'],
            ['10:00:00', '13:00:00'],
        ]);

        $this->assertSame(
            [],
            app(ScheduleSessionStudentAssignmentService::class)->detectStudentOverlapErrorsForPlan($planId),
        );
    }
}

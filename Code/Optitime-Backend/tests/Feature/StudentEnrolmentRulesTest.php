<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseConstraint;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Services\ScheduleGenerateService;
use App\Services\ScheduleSessionStudentAssignmentService;
use Database\Seeders\SampleUniversitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Who ends up sitting in which session.
 *
 * There is no enrolment in this system — nothing records that a student takes a
 * particular course in a particular group — so the assignment pass improvises
 * from the department on their account. That improvisation went wrong in two
 * ways at once, and neither showed up anywhere until somebody read a timetable.
 *
 * A student was seated in every group of a course rather than one of them, so
 * 177 student-course pairs in one week had somebody down to attend the same
 * course twice. And no course said which year of the degree it belonged to, so
 * a first-year was eligible for the fourth-year design courses and was put in
 * them. These hold both shut.
 */
class StudentEnrolmentRulesTest extends TestCase
{
    use RefreshDatabase;

    private string $planId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);

        $semesterId = (string) Semester::query()->where('is_active', true)->firstOrFail()->id;
        $result = (new ScheduleGenerateService)->generate(
            'backtracking', $semesterId, null, null, null, null, 7, null, null, null,
        );
        $this->assertTrue($result['success'], (string) ($result['reason'] ?? ''));

        $plan = SemesterSchedulePlan::query()->create([
            'semester_id' => $semesterId,
            'status' => 'draft',
        ]);
        $this->planId = (string) $plan->id;

        foreach ($result['sessions'] as $row) {
            ScheduleSession::query()->create([
                'schedule_plan_id' => $plan->id,
                'room_id' => $row['room_id'],
                'section_instructor_id' => $row['section_instructor_id'],
                'course_offering_id' => $row['course_offering_id'],
                'day_value' => $row['day'],
                'start_time' => $row['start'],
                'end_time' => $row['end'],
            ]);
        }

        app(ScheduleSessionStudentAssignmentService::class)->syncForPlan($this->planId);
    }

    /** @return array<string, array<string, list<string>>> student => course => sections */
    private function seating(): array
    {
        $seating = [];
        $rows = ScheduleSessionStudent::query()
            ->whereIn(
                'schedule_session_id',
                ScheduleSession::query()->where('schedule_plan_id', $this->planId)->select('id')
            )
            ->with('session.sectionInstructor.section')
            ->get();

        foreach ($rows as $row) {
            $section = $row->session?->sectionInstructor?->section;
            if ($section === null) {
                continue;
            }
            $student = (string) $row->student_id;
            $course = (string) $section->course_id;
            $seating[$student][$course][(string) $section->id] = true;
        }

        return $seating;
    }

    public function test_a_student_sits_in_one_group_of_a_course_not_several(): void
    {
        $offenders = [];
        foreach ($this->seating() as $student => $courses) {
            foreach ($courses as $courseId => $sections) {
                if (count($sections) > 1) {
                    $offenders[] = $student.' is in '.count($sections).' groups of course '.$courseId;
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'students are attending the same course more than once: '.implode('; ', array_slice($offenders, 0, 5)),
        );
    }

    public function test_the_assignment_actually_seated_somebody(): void
    {
        // Without this the test above passes on an empty plan and proves nothing.
        $seating = $this->seating();
        $this->assertNotEmpty($seating);
        $this->assertGreaterThan(
            0,
            ScheduleSessionStudent::query()->count(),
            'nobody was assigned at all, so the rules above were never exercised',
        );
    }

    public function test_every_course_says_which_year_it_belongs_to(): void
    {
        foreach (Course::query()->get() as $course) {
            $constraint = CourseConstraint::query()->where('course_id', $course->id)->first();
            $this->assertNotNull($constraint, "{$course->code} does not say which year it is for");
            $this->assertGreaterThanOrEqual(
                1,
                (int) $constraint->min_student_year_level,
                "{$course->code} has no minimum year",
            );
        }

        // Read off the code, so the catalogue and the rule cannot drift apart.
        $this->assertSame(
            1,
            (int) CourseConstraint::query()
                ->whereIn('course_id', Course::query()->where('code', 'SW101')->select('id'))
                ->value('min_student_year_level'),
        );
        $this->assertSame(
            4,
            (int) CourseConstraint::query()
                ->whereIn('course_id', Course::query()->where('code', 'SW401')->select('id'))
                ->value('min_student_year_level'),
        );
    }

    public function test_nobody_is_seated_in_a_course_from_a_year_they_have_not_reached(): void
    {
        $yearByCourse = CourseConstraint::query()
            ->pluck('min_student_year_level', 'course_id')
            ->map(fn ($v) => (int) $v)
            ->all();
        $yearByStudent = Student::query()->pluck('year_level', 'user_id')->map(fn ($v) => (int) $v)->all();

        $early = [];
        foreach ($this->seating() as $student => $courses) {
            foreach (array_keys($courses) as $courseId) {
                $needs = $yearByCourse[$courseId] ?? 0;
                $has = $yearByStudent[$student] ?? 0;
                if ($needs > 0 && $has > 0 && $has < $needs) {
                    $early[] = "a year {$has} student is in a year {$needs} course";
                }
            }
        }

        $this->assertSame(
            [],
            $early,
            'students are sitting courses from years they have not reached: '
            .implode('; ', array_slice($early, 0, 5)),
        );
    }

    public function test_a_session_never_holds_more_students_than_its_room_or_group_allows(): void
    {
        $counts = ScheduleSessionStudent::query()
            ->selectRaw('schedule_session_id, COUNT(*) as total')
            ->whereIn(
                'schedule_session_id',
                ScheduleSession::query()->where('schedule_plan_id', $this->planId)->select('id')
            )
            ->groupBy('schedule_session_id')
            ->pluck('total', 'schedule_session_id');

        foreach ($counts as $sessionId => $total) {
            $session = ScheduleSession::query()
                ->with(['room', 'sectionInstructor.section'])
                ->find($sessionId);
            $limit = min(
                (int) $session->sectionInstructor->section->capacity,
                (int) $session->room->capacity,
            );
            $this->assertLessThanOrEqual((int) $limit, (int) $total);
        }
    }
}

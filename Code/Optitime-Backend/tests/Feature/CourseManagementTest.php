<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CoursePrerequisite;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\ScheduleSession;
use App\Models\ScheduleSessionStudent;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        Sanctum::actingAs(User::query()->whereHas('role', fn ($q) => $q->where('code', 'admin'))->firstOrFail());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'department_id' => Department::query()->value('id'),
            'code' => 'NEW-101',
            'name_ar' => 'مقرر جديد',
            'name_en' => 'New course',
            'required_hours' => 3,
            'sections' => [[
                'section_name' => 'Section A',
                'section_type' => 'room',
                'capacity' => 40,
                'instructor_ids' => [Instructor::query()->value('id')],
            ]],
        ], $overrides);
    }

    /** The course as the page would send it back: every section, with its ids. */
    private function asSaved(string $courseId): array
    {
        $course = $this->getJson("/api/admin/courses/{$courseId}")->assertOk()->json();

        return [
            'department_id' => $course['department_id'],
            'code' => $course['code'],
            'name_ar' => $course['name_ar'],
            'name_en' => $course['name_en'],
            'required_hours' => $course['required_hours'],
            'sections' => array_map(fn ($section) => [
                'id' => $section['id'],
                'section_name' => $section['section_name'],
                'section_type' => $section['section_type'],
                'capacity' => $section['capacity'],
                'instructor_ids' => array_column($section['instructors'], 'id'),
            ], $course['sections']),
        ];
    }

    /** A lecture for one teacher of one section, in a plan of the given status. */
    private function placeLecture(CourseSectionInstructor $assignment, string $status): ScheduleSession
    {
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $semesterId = Semester::query()->value('id');
        $offering = CourseOffering::query()->firstOrCreate(
            ['course_id' => $section->course_id, 'semester_id' => $semesterId],
            ['is_active' => true],
        );
        $plan = SemesterSchedulePlan::query()->create(['semester_id' => $semesterId, 'status' => $status]);

        return ScheduleSession::query()->create([
            'schedule_plan_id' => $plan->id,
            'room_id' => Room::query()->value('id'),
            'section_instructor_id' => $assignment->id,
            'course_offering_id' => $offering->id,
            'day_value' => 'sun',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
        ]);
    }

    public function test_a_course_is_created_with_its_sections_in_one_request(): void
    {
        $response = $this->postJson('/api/admin/courses', $this->payload())->assertCreated();

        $this->assertCount(1, $response->json('sections'));
        $this->assertCount(1, $response->json('sections.0.instructors'));
        // Three hours for one teacher is three lectures a week.
        $this->assertSame(3, $response->json('weekly_sessions'));
        $this->assertFalse($response->json('has_lab_component'));
    }

    public function test_saving_a_course_unchanged_keeps_its_lectures(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'published');

        // A typo fixed in the name, everything else sent back exactly as it was.
        $payload = $this->asSaved($section->course_id);
        $payload['name_en'] = $payload['name_en'].' (revised)';

        $this->putJson("/api/admin/courses/{$section->course_id}", $payload)
            ->assertOk()
            ->assertJsonPath('removed_draft_sessions', 0);

        $this->assertDatabaseHas('course_section_instructors', ['id' => $assignment->id]);
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_the_section_teacher_endpoint_no_longer_wipes_lectures(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $lecture = $this->placeLecture($assignment, 'published');
        $teachers = CourseSectionInstructor::query()->where('section_id', $assignment->section_id)->pluck('instructor_id')->all();

        $this->postJson("/api/admin/sections/{$assignment->section_id}/instructors", ['instructor_ids' => $teachers])
            ->assertOk();

        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_removing_a_teacher_with_published_lectures_is_refused(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'published');

        $payload = $this->asSaved($section->course_id);
        foreach ($payload['sections'] as &$row) {
            if ($row['id'] === $section->id) {
                $row['instructor_ids'] = array_values(array_diff($row['instructor_ids'], [$assignment->instructor_id]));
            }
        }
        unset($row);

        $this->putJson("/api/admin/courses/{$section->course_id}", $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'protected_lectures')
            ->assertJsonPath('published_sessions_count', 1);

        $this->assertDatabaseHas('course_section_instructors', ['id' => $assignment->id]);
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_a_marked_lecture_is_protected_even_in_a_draft(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $lecture = $this->placeLecture($assignment, 'draft');
        ScheduleSessionStudent::query()->create([
            'schedule_session_id' => $lecture->id,
            'student_id' => Student::query()->value('user_id'),
            'grade_entered_at' => now(),
            'total' => 70,
            'letter_grade' => 'C',
        ]);

        // That endpoint requires at least one teacher, so the marked one is swapped out.
        $replacement = Instructor::query()->where('id', '!=', $assignment->instructor_id)->value('id');

        $this->postJson("/api/admin/sections/{$assignment->section_id}/instructors", ['instructor_ids' => [$replacement]])
            ->assertStatus(422)
            ->assertJsonPath('code', 'protected_lectures')
            ->assertJsonPath('graded_count', 1);

        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_removing_a_teacher_from_a_draft_timetable_reports_what_goes(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'draft');

        $payload = $this->asSaved($section->course_id);
        foreach ($payload['sections'] as &$row) {
            if ($row['id'] === $section->id) {
                $row['instructor_ids'] = array_values(array_diff($row['instructor_ids'], [$assignment->instructor_id]));
            }
        }
        unset($row);

        $this->putJson("/api/admin/courses/{$section->course_id}", $payload)
            ->assertOk()
            ->assertJsonPath('removed_draft_sessions', 1);

        $this->assertDatabaseMissing('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_two_sections_can_swap_names(): void
    {
        $courseId = $this->postJson('/api/admin/courses', $this->payload([
            'sections' => [
                ['section_name' => 'A', 'section_type' => 'room', 'capacity' => 30, 'instructor_ids' => []],
                ['section_name' => 'B', 'section_type' => 'room', 'capacity' => 30, 'instructor_ids' => []],
            ],
        ]))->assertCreated()->json('id');

        $payload = $this->asSaved($courseId);
        [$payload['sections'][0]['section_name'], $payload['sections'][1]['section_name']] = ['B', 'A'];

        $this->putJson("/api/admin/courses/{$courseId}", $payload)->assertOk();
        $this->assertEqualsCanonicalizing(['A', 'B'], CourseSection::query()->where('course_id', $courseId)->pluck('section_name')->all());
    }

    public function test_the_code_is_unique_within_its_department(): void
    {
        $existing = Course::query()->firstOrFail();

        // Case does not make a different course.
        $this->postJson('/api/admin/courses', $this->payload([
            'department_id' => $existing->department_id,
            'code' => strtolower($existing->code),
        ]))->assertStatus(422)->assertJsonValidationErrors('code');

        $otherDepartment = Department::query()->where('id', '!=', $existing->department_id)->value('id');
        if ($otherDepartment) {
            $this->postJson('/api/admin/courses', $this->payload([
                'department_id' => $otherDepartment,
                'code' => $existing->code,
            ]))->assertCreated();
        }
    }

    public function test_sections_of_a_course_cannot_share_a_name(): void
    {
        $this->postJson('/api/admin/courses', $this->payload([
            'sections' => [
                ['section_name' => 'Group 1', 'section_type' => 'room', 'capacity' => 30, 'instructor_ids' => []],
                ['section_name' => 'group 1', 'section_type' => 'lab', 'capacity' => 20, 'instructor_ids' => []],
            ],
        ]))->assertStatus(422)->assertJsonValidationErrors('sections.1.section_name');
    }

    public function test_a_section_of_another_course_is_refused(): void
    {
        $courseId = $this->postJson('/api/admin/courses', $this->payload())->assertCreated()->json('id');
        $foreign = CourseSection::query()->where('course_id', '!=', $courseId)->firstOrFail();

        $payload = $this->asSaved($courseId);
        $payload['sections'][0]['id'] = $foreign->id;

        $this->putJson("/api/admin/courses/{$courseId}", $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('sections.0.id');
    }

    public function test_prerequisites_cannot_form_a_loop(): void
    {
        [$first, $second] = Course::query()->take(2)->pluck('id')->all();

        $this->putJson("/api/admin/courses/{$first}", ['prerequisite_course_ids' => [$second]])->assertOk();

        $this->putJson("/api/admin/courses/{$second}", ['prerequisite_course_ids' => [$first]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('prerequisite_course_ids');

        $this->putJson("/api/admin/courses/{$first}", ['prerequisite_course_ids' => [$first]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('prerequisite_course_ids');
    }

    public function test_the_year_range_is_checked_against_what_is_stored(): void
    {
        $course = Course::query()->firstOrFail();

        $this->putJson("/api/admin/courses/{$course->id}", ['min_student_year_level' => 4, 'max_student_year_level' => 6])->assertOk();

        // Only the top bound sent, and it is below the stored bottom.
        $this->putJson("/api/admin/courses/{$course->id}", ['max_student_year_level' => 2])
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_student_year_level');

        // Sending one bound no longer wipes the other.
        $this->putJson("/api/admin/courses/{$course->id}", ['min_student_year_level' => 2])
            ->assertOk()
            ->assertJsonPath('course_constraint.max_student_year_level', 6);

        $this->putJson("/api/admin/courses/{$course->id}", ['max_student_year_level' => 11])
            ->assertStatus(422)
            ->assertJsonValidationErrors('max_student_year_level');
    }

    public function test_hours_and_capacity_are_bounded(): void
    {
        $this->postJson('/api/admin/courses', $this->payload(['required_hours' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('required_hours');
        $this->postJson('/api/admin/courses', $this->payload(['required_hours' => 99]))
            ->assertStatus(422)->assertJsonValidationErrors('required_hours');
        $this->postJson('/api/admin/courses', $this->payload(['room_consumed_hours' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('room_consumed_hours');

        $payload = $this->payload();
        $payload['sections'][0]['capacity'] = 0;
        $this->postJson('/api/admin/courses', $payload)
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.capacity');
    }

    public function test_the_lab_flag_follows_the_sections(): void
    {
        $response = $this->postJson('/api/admin/courses', $this->payload([
            'has_lab_component' => false,
            'lab_consumed_hours' => 2,
            'sections' => [
                ['section_name' => 'Lecture', 'section_type' => 'room', 'capacity' => 40, 'instructor_ids' => []],
                ['section_name' => 'Lab', 'section_type' => 'lab', 'capacity' => 20, 'instructor_ids' => []],
            ],
        ]))->assertCreated();
        $this->assertTrue($response->json('has_lab_component'));

        $payload = $this->asSaved($response->json('id'));
        $payload['sections'] = array_values(array_filter($payload['sections'], fn ($s) => $s['section_type'] === 'room'));

        $this->putJson('/api/admin/courses/'.$response->json('id'), $payload)
            ->assertOk()
            ->assertJsonPath('has_lab_component', false);
    }

    public function test_the_list_reports_what_each_course_already_holds(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $this->placeLecture($assignment, 'published');
        $this->placeLecture($assignment, 'draft');

        $row = collect($this->getJson('/api/admin/courses')->assertOk()->json())->firstWhere('id', $section->course_id);
        $sectionRow = collect($row['sections'])->firstWhere('id', $section->id);
        $assignmentRow = collect($sectionRow['assignments'])->firstWhere('id', $assignment->id);

        $this->assertSame(2, $assignmentRow['sessions_count']);
        $this->assertSame(1, $assignmentRow['published_sessions_count']);
        $this->assertSame(2, $row['sessions_count']);
        $this->assertGreaterThan(0, $row['weekly_sessions']);
        $this->assertArrayHasKey('required_by_count', $row);
        $this->assertArrayHasKey('students_count', $row);
    }

    public function test_a_course_with_published_lectures_is_not_deleted(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $this->placeLecture($assignment, 'published');

        $this->deleteJson("/api/admin/courses/{$section->course_id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('published_sessions_count', 1);

        $this->assertDatabaseHas('courses', ['id' => $section->course_id]);
    }

    public function test_a_course_other_courses_require_is_not_deleted(): void
    {
        [$first, $second] = Course::query()->take(2)->pluck('id')->all();
        CoursePrerequisite::query()->create(['course_id' => $second, 'prerequisite_course_id' => $first]);

        $this->deleteJson("/api/admin/courses/{$first}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('required_by_count', 1);
    }

    public function test_a_course_with_only_draft_lectures_is_deleted_and_says_so(): void
    {
        $courseId = $this->postJson('/api/admin/courses', $this->payload())->assertCreated()->json('id');
        $assignment = CourseSectionInstructor::query()
            ->whereIn('section_id', CourseSection::query()->where('course_id', $courseId)->pluck('id'))
            ->firstOrFail();
        $this->placeLecture($assignment, 'draft');

        $this->deleteJson("/api/admin/courses/{$courseId}")
            ->assertOk()
            ->assertJsonPath('removed_draft_sessions', 1);

        $this->assertDatabaseMissing('courses', ['id' => $courseId]);
    }

    /** The saved course with one section switched between classroom and lab. */
    private function withSectionRetyped(CourseSection $section): array
    {
        $payload = $this->asSaved($section->course_id);
        foreach ($payload['sections'] as &$row) {
            if ($row['id'] === $section->id) {
                $row['section_type'] = $row['section_type'] === 'lab' ? 'room' : 'lab';
            }
        }
        unset($row);

        return $payload;
    }

    public function test_switching_a_section_between_classroom_and_lab_clears_its_draft_lectures(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'draft');

        $this->putJson("/api/admin/courses/{$section->course_id}", $this->withSectionRetyped($section))
            ->assertOk()
            ->assertJsonPath('removed_draft_sessions', 1);

        // The teachers stay; only the lecture placed in the wrong kind of room goes.
        $this->assertDatabaseHas('course_section_instructors', ['id' => $assignment->id]);
        $this->assertDatabaseMissing('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_a_section_with_published_lectures_keeps_its_kind(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'published');

        $this->putJson("/api/admin/courses/{$section->course_id}", $this->withSectionRetyped($section))
            ->assertStatus(422)
            ->assertJsonPath('code', 'protected_lectures');

        $this->assertDatabaseHas('course_sections', ['id' => $section->id, 'section_type' => $section->section_type]);
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_the_section_endpoints_protect_published_lectures(): void
    {
        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'published');

        $this->deleteJson("/api/admin/sections/{$section->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents')
            ->assertJsonPath('published_sessions_count', 1);

        $this->putJson("/api/admin/sections/{$section->id}", [
            'section_type' => $section->section_type === 'lab' ? 'room' : 'lab',
        ])->assertStatus(422)->assertJsonPath('code', 'protected_lectures');

        $this->assertDatabaseHas('course_sections', ['id' => $section->id, 'section_type' => $section->section_type]);
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_the_catalogue_refuses_alike_whoever_asks(): void
    {
        // The coordinator holds the same catalogue permissions the administrator
        // does — there is one endpoint per thing now, not one per role — so the
        // published-lecture guard has to refuse them both the same way.
        Sanctum::actingAs(
            User::query()->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))->firstOrFail()
        );

        $assignment = CourseSectionInstructor::query()->firstOrFail();
        $section = CourseSection::query()->findOrFail($assignment->section_id);
        $lecture = $this->placeLecture($assignment, 'published');

        $this->deleteJson("/api/admin/courses/{$section->course_id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents');
        $this->deleteJson("/api/admin/sections/{$section->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'has_dependents');

        $this->assertDatabaseHas('courses', ['id' => $section->course_id]);
        $this->assertDatabaseHas('schedule_sessions', ['id' => $lecture->id]);
    }

    public function test_the_section_endpoint_refuses_a_name_the_course_already_uses(): void
    {
        $section = CourseSection::query()->firstOrFail();

        $this->postJson('/api/admin/sections', [
            'course_id' => $section->course_id,
            'section_name' => strtoupper($section->section_name),
            'section_type' => 'room',
            'capacity' => 30,
        ])->assertStatus(422)->assertJsonValidationErrors('section_name');
    }
}

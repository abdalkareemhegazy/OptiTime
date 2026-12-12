<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\Semester;
use App\Models\Specialization;
use App\Models\User;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\CourseCatalogueSeeder;
use Database\Seeders\SampleUniversitySeeder;
use Database\Seeders\TeachingStaffSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A faculty that can actually be timetabled.
 *
 * The pieces only mean something together: a course with no section cannot be
 * placed, a section with no instructor cannot be placed either, and an
 * instructor with no availability tells the generator nothing. This checks the
 * chain holds end to end rather than that each table has rows in it.
 */
class TeachingSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SampleUniversitySeeder::class);
    }

    /* ---- The catalogue ------------------------------------------------------ */

    public function test_every_department_teaches_something(): void
    {
        foreach (array_keys(CourseCatalogueSeeder::COURSES) as $departmentCode) {
            $department = Department::query()->where('code', $departmentCode)->firstOrFail();
            $this->assertGreaterThan(
                0,
                Course::query()->where('department_id', $department->id)->count(),
                "the {$departmentCode} department has no courses",
            );
        }

        $expected = array_sum(array_map('count', CourseCatalogueSeeder::COURSES));
        $this->assertSame($expected, Course::query()->count());
    }

    public function test_a_course_with_a_practical_part_has_a_lab_section(): void
    {
        $withLab = Course::query()->where('has_lab_component', true)->with('sections')->get();
        $this->assertGreaterThan(0, $withLab->count());

        foreach ($withLab as $course) {
            $this->assertTrue(
                $course->sections->contains(fn ($s) => $s->section_type === 'lab'),
                "{$course->code} is marked as having a lab but has no lab section to timetable",
            );
            $this->assertTrue(
                $course->sections->contains(fn ($s) => $s->section_type === 'room'),
                "{$course->code} has no theory section",
            );
        }
    }

    public function test_a_theory_only_course_has_no_lab_section(): void
    {
        foreach (Course::query()->where('has_lab_component', false)->with('sections')->get() as $course) {
            $this->assertFalse(
                $course->sections->contains(fn ($s) => $s->section_type === 'lab'),
                "{$course->code} is theory-only but carries a lab section",
            );
        }
    }

    public function test_a_practical_hour_is_shorter_than_the_lecture_it_belongs_to(): void
    {
        foreach (Course::query()->where('has_lab_component', true)->get() as $course) {
            $this->assertNotNull($course->lab_consumed_hours, "{$course->code} has no lab hours set");
            $this->assertLessThanOrEqual(
                (int) $course->required_hours,
                (int) $course->lab_consumed_hours,
                "{$course->code} would book more lab hours than the course has",
            );
        }
    }

    public function test_every_course_is_offered_in_the_running_term(): void
    {
        $semester = Semester::query()->where('code', CourseCatalogueSeeder::SEMESTER['code'])->firstOrFail();
        $this->assertTrue($semester->is_active);

        $this->assertSame(
            Course::query()->count(),
            CourseOffering::query()->where('semester_id', $semester->id)->where('is_active', true)->count(),
            'a course that is not offered this term cannot be put on a timetable',
        );
    }

    /* ---- The staff ---------------------------------------------------------- */

    public function test_there_are_doctors_and_engineers_in_every_department(): void
    {
        $this->assertSame(30, Instructor::query()->whereHas('user', fn ($q) => $q->where('full_name', 'like', 'د.%'))->count());
        $this->assertSame(24, Instructor::query()->whereHas('user', fn ($q) => $q->where('full_name', 'like', 'م.%'))->count());

        foreach (array_keys(TeachingStaffSeeder::STAFF) as $departmentCode) {
            $department = Department::query()->where('code', $departmentCode)->firstOrFail();
            $staff = User::query()->where('department_id', $department->id)->whereHas('instructor')->get();

            $this->assertGreaterThanOrEqual(5, $staff->filter(fn ($u) => str_starts_with($u->full_name, 'د.'))->count());
            $this->assertGreaterThanOrEqual(4, $staff->filter(fn ($u) => str_starts_with($u->full_name, 'م.'))->count());
        }
    }

    public function test_every_instructor_is_qualified_in_their_own_department(): void
    {
        foreach (TeachingStaffSeeder::STAFF as $departmentCode => $grades) {
            $department = Department::query()->where('code', $departmentCode)->firstOrFail();
            $expected = Specialization::query()
                ->where('code', AcademicStructureSeeder::specializationFor($departmentCode))
                ->value('id');
            $this->assertNotNull($expected, "no specialization for {$departmentCode}");

            foreach (User::query()->where('department_id', $department->id)->whereHas('instructor')->with('instructor')->get() as $user) {
                $this->assertSame(
                    (string) $expected,
                    (string) $user->instructor->specialization_id,
                    "{$user->full_name} is not qualified in their own department's field",
                );
            }
        }
    }

    public function test_no_two_people_share_a_name_or_an_address(): void
    {
        $staff = User::query()->whereHas('instructor')->get();

        $this->assertSame($staff->count(), $staff->pluck('email')->unique()->count());
        $this->assertSame($staff->count(), $staff->pluck('full_name')->unique()->count());
    }

    public function test_every_instructor_has_a_week_with_gaps_in_it(): void
    {
        $instructors = Instructor::query()->count();
        $this->assertSame($instructors, InstructorAvailabilityProfile::query()->count());

        foreach (InstructorAvailabilityProfile::query()->with('cells')->get() as $profile) {
            $this->assertGreaterThan(0, $profile->cells->count(), 'an instructor with no stated week');
            foreach ($profile->cells as $cell) {
                $this->assertContains($cell->status, ['preferred', 'unavailable']);
                $this->assertLessThan($cell->end_time, $cell->start_time, 'a slot that ends before it starts');
            }
        }

        // A staff room where everybody is free all week is no constraint at all.
        $this->assertGreaterThan(
            0,
            InstructorAvailabilityCell::query()->where('status', 'unavailable')->count(),
            'nobody is unavailable at any point, so availability constrains nothing',
        );
    }

    public function test_the_week_differs_from_person_to_person(): void
    {
        $shapes = InstructorAvailabilityProfile::query()->with('cells')->get()->map(
            fn ($p) => $p->cells
                ->sortBy(fn ($c) => $c->day_value.$c->start_time)
                ->map(fn ($c) => $c->day_value.$c->start_time.$c->end_time.$c->status)
                ->implode('|')
        );

        $this->assertGreaterThanOrEqual(
            6,
            $shapes->unique()->count(),
            'every instructor keeps the same hours, which is not a timetable problem worth solving',
        );
    }

    /* ---- The link between them ---------------------------------------------- */

    public function test_every_section_has_somebody_to_teach_it(): void
    {
        $orphans = CourseSection::query()->whereDoesntHave('instructors')->with('course')->get();

        $this->assertCount(
            0,
            $orphans,
            'sections nobody teaches cannot be timetabled: '
            .$orphans->map(fn ($s) => ($s->course->code ?? '?').' '.$s->section_name)->implode(', '),
        );
    }

    public function test_lectures_go_to_doctors_and_practicals_to_engineers(): void
    {
        $links = CourseSectionInstructor::query()->with(['section', 'instructor.user'])->get();
        $this->assertGreaterThan(0, $links->count());

        foreach ($links as $link) {
            $name = (string) $link->instructor->user->full_name;
            if ($link->section->section_type === 'lab') {
                $this->assertStringStartsWith('م.', $name, "a lab section went to {$name}");
            } else {
                $this->assertStringStartsWith('د.', $name, "a lecture went to {$name}");
            }
        }
    }

    public function test_nobody_was_hired_and_given_nothing_to_teach(): void
    {
        $idle = Instructor::query()->whereDoesntHave('sectionAssignments')->with('user')->get();

        $this->assertCount(
            0,
            $idle,
            'staff with no section at all: '.$idle->map(fn ($i) => $i->user->full_name)->implode(', '),
        );
    }

    public function test_the_teaching_is_spread_rather_than_piled_on_one_person(): void
    {
        foreach (TeachingStaffSeeder::STAFF as $departmentCode => $grades) {
            $department = Department::query()->where('code', $departmentCode)->firstOrFail();
            $counts = CourseSectionInstructor::query()
                ->whereIn('section_id', CourseSection::query()->whereIn('course_id', $department->courses()->select('id'))->select('id'))
                ->selectRaw('instructor_id, COUNT(*) as total')
                ->groupBy('instructor_id')
                ->pluck('total');

            $this->assertGreaterThan(1, $counts->count(), "{$departmentCode} leans on one person");
            $this->assertLessThanOrEqual(
                2,
                $counts->max() - $counts->min(),
                "the load in {$departmentCode} is uneven: ".$counts->implode(', '),
            );
        }
    }

    public function test_re_seeding_adds_nobody_and_nothing(): void
    {
        $before = [
            'courses' => Course::query()->count(),
            'sections' => CourseSection::query()->count(),
            'instructors' => Instructor::query()->count(),
            'links' => CourseSectionInstructor::query()->count(),
            'cells' => InstructorAvailabilityCell::query()->count(),
        ];

        $this->seed(CourseCatalogueSeeder::class);
        $this->seed(TeachingStaffSeeder::class);

        $this->assertSame($before['courses'], Course::query()->count());
        $this->assertSame($before['sections'], CourseSection::query()->count());
        $this->assertSame($before['instructors'], Instructor::query()->count());
        $this->assertSame($before['links'], CourseSectionInstructor::query()->count());
        $this->assertSame($before['cells'], InstructorAvailabilityCell::query()->count());
    }

    /* ---- What it looks like from the screens -------------------------------- */

    public function test_a_coordinator_sees_the_catalogue_and_its_teachers(): void
    {
        Sanctum::actingAs(User::query()->where('email', 'coordinator@optitime.local')->firstOrFail());

        $courses = collect($this->getJson('/api/admin/courses')->assertOk()->json());
        $this->assertSame(Course::query()->count(), $courses->count());

        $programming = $courses->firstWhere('code', 'SW101');
        $this->assertNotNull($programming);
        $this->assertNotEmpty($programming['sections'] ?? [], 'SW101 has no sections on the wire');

        $withTeacher = collect($programming['sections'])->filter(fn ($s) => ! empty($s['instructors']));
        $this->assertSame(
            count($programming['sections']),
            $withTeacher->count(),
            'a section arrived at the screen with nobody teaching it',
        );
    }

    public function test_an_instructor_can_sign_in_and_see_their_own_availability(): void
    {
        $user = User::query()->where('email', 'louay.atassi@optitime.local')->firstOrFail();
        $this->assertSame('د. لؤي الأتاسي', $user->full_name);

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => env('INSTRUCTOR_PASSWORD'),
        ])->assertOk();

        Sanctum::actingAs($user);
        $cells = $this->getJson('/api/instructor/availabilities')->assertOk()->json();
        $this->assertNotEmpty($cells, 'the instructor cannot see the week that was seeded for them');
    }
}

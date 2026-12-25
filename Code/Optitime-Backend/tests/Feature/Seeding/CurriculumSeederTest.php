<?php

namespace Tests\Feature\Seeding;

use App\Models\Course;
use App\Models\CourseAssessmentComponent;
use App\Models\CourseConstraint;
use App\Models\CourseEquivalency;
use App\Models\CoursePrerequisite;
use App\Models\Department;
use App\Models\Instructor;
use App\Models\InstructorQualifiedCourse;
use App\Models\StudyPlan;
use App\Models\StudyPlanGroup;
use App\Models\User;
use App\Services\Curriculum\CourseEquivalencies;
use App\Services\Curriculum\CourseRequirements;
use App\Services\Curriculum\StudyPlanReport;
use App\Services\Exams\AssessmentSets;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndAccountsSeeder;
use Database\Seeders\TeachingQualificationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * What every department teaches, as `db:seed` gives it: 436 courses, their
 * requirements and equivalencies, three study plans for each programme, and
 * the courses each seeded teacher can teach (the language staff the
 * university's Arabic and English).
 */
class CurriculumSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The whole seed writes the regulations' Word files: kept off the real disk.
        Storage::fake('local');
    }

    private const COURSES = ['software' => 73, 'networks' => 73, 'structures' => 78, 'transport' => 78, 'accounting' => 67, 'marketing' => 67];

    private function seedCurriculum(): void
    {
        $this->seed(RolesAndAccountsSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
        $this->seed(CurriculumSeeder::class);
    }

    /* ---- The courses ---------------------------------------------------------------------- */

    /** Each kind of course has the ready-made set its components came from; seeding again adds none. */
    public function test_the_courses_components_are_among_the_ready_made_sets(): void
    {
        $this->seedCurriculum();
        $this->seed(CurriculumSeeder::class);

        $sets = AssessmentSets::all();
        $this->assertCount(8, $sets);
        $said = array_map(fn (array $set) => array_map(fn (array $item) => [$item['name_ar'], (float) $item['weight']], $set['items']), $sets);
        $used = CourseAssessmentComponent::query()->orderBy('sort')->get()->groupBy('course_id')
            ->map(fn ($rows) => $rows->map(fn (CourseAssessmentComponent $row) => [$row->name_ar, $row->weight])->all())
            ->unique(fn (array $rows) => json_encode($rows));
        $this->assertNotEmpty($used);
        foreach ($used as $rows) {
            $this->assertContains($rows, $said, json_encode($rows, JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_436_courses_each_coded_by_its_department_and_year_and_described_in_both_languages(): void
    {
        $this->seedCurriculum();

        $this->assertSame(436, array_sum(self::COURSES));
        $this->assertSame(436, Course::query()->count());
        foreach (self::COURSES as $key => $count) {
            $department = AcademicStructureSeeder::department($key);
            $this->assertSame($count, Course::query()->where('department_id', $department->id)->count(), $key);
            $this->assertSame($count, count(CurriculumSeeder::catalogue()[$key]['courses']), $key);
        }

        $departments = Department::query()->pluck('code', 'id');
        foreach (Course::query()->with('courseConstraint')->get() as $course) {
            $code = (string) $course->code;
            // The department's code, the year, then its number.
            $this->assertMatchesRegularExpression('/^'.$departments[(string) $course->department_id].'(\d)\d{2}$/', $code);
            $this->assertSame((int) $code[strlen($code) - 3], $course->level, $code);
            $this->assertNotSame('', trim((string) $course->name_ar), $code);
            $this->assertNotSame('', trim((string) $course->name_en), $code);
            $this->assertNotSame('', trim((string) $course->description_ar), $code);
            $this->assertNotSame('', trim((string) $course->description_en), $code);
            $this->assertTrue($course->is_active);
            $this->assertGreaterThan(0, $course->credit_hours, $code);
            $this->assertGreaterThanOrEqual(1, $course->required_hours, $code);

            // The category follows the hours: a lab makes it practical or mixed.
            $theory = (int) $course->room_consumed_hours;
            $lab = (int) $course->lab_consumed_hours;
            $this->assertSame($lab > 0, $course->has_lab_component, $code);
            $this->assertSame($theory > 0 && $lab > 0 ? 'mixed' : ($lab > 0 ? 'practical' : 'theoretical'), $course->category, $code);

            // Open from its own year (a university elective from the first).
            $this->assertNotNull($course->courseConstraint, $code);
            $this->assertContains($course->courseConstraint->min_student_year_level, [1, $course->level], $code);
        }
        $this->assertSame(6, Course::query()->where('grading_mode', 'pass_fail')->count(), 'field training is passed or not');
        $this->assertSame(6, Course::query()->where('is_repeatable', true)->count(), 'special topics may be taken again');
        $this->assertSame(['mixed' => 138, 'practical' => 8, 'theoretical' => 290], Course::query()->get()->countBy('category')->sortKeys()->all());

        // Each course's grade components, as the exams office would set them.
        $this->assertSame(436, CourseConstraint::query()->count());
        foreach (CourseAssessmentComponent::query()->get()->groupBy('course_id') as $courseId => $components) {
            $this->assertEqualsWithDelta(100.0, (float) $components->sum('weight'), 0.001, (string) $courseId);
            $this->assertLessThanOrEqual(1, $components->where('is_final_exam', true)->count());
            $this->assertSame($components->count(), $components->pluck('name_ar')->unique()->count());
        }
        $this->assertSame(436, CourseAssessmentComponent::query()->distinct()->count('course_id'));
    }

    public function test_every_requirement_is_one_the_course_editor_accepts_and_none_ties_a_loop(): void
    {
        $this->seedCurriculum();

        $this->assertSame(399, CoursePrerequisite::query()->where('type', 'prerequisite')->count());
        $this->assertSame(28, CoursePrerequisite::query()->where('type', 'corequisite')->count());
        $this->assertSame(10, CoursePrerequisite::query()->whereNotNull('min_grade')->count());

        $requirements = app(CourseRequirements::class);
        $this->assertSame([], $requirements->loops($requirements->edges()));
        $letters = $requirements->letters();
        foreach (Course::query()->get() as $course) {
            $stored = $requirements->present($course);
            $asInput = fn (array $groups) => array_map(
                fn (array $group) => array_map(fn (array $item) => ['course_id' => $item['course_id'], 'min_grade' => $item['min_grade']], $group['items'] ?? $group),
                $groups,
            );
            // The editor's own check, as if a person saved them unchanged: no
            // self, duplicate, archived, equivalent or both-ways requirement, no loop.
            [$pre, $co] = $requirements->resolve($course, ['prerequisites' => $asInput($stored['prerequisites']), 'corequisites' => $asInput($stored['corequisites'])]);
            $this->assertCount(count($stored['prerequisites']), $pre, (string) $course->code);
            $this->assertCount(count($stored['corequisites']), $co, (string) $course->code);
        }

        // Within a department, and every minimum letter one the scales know.
        foreach (CoursePrerequisite::query()->with(['course:id,department_id', 'prerequisiteCourse:id,department_id'])->get() as $row) {
            $this->assertSame((string) $row->course->department_id, (string) $row->prerequisiteCourse->department_id);
            if ($row->min_grade !== null) {
                $this->assertContains($row->min_grade, $letters);
            }
        }
        // Some groups of alternatives, any one of which will do.
        $this->assertSame(10, CoursePrerequisite::query()->get()->groupBy(fn ($r) => $r->course_id.'|'.$r->type.'|'.$r->group_no)->filter(fn ($g) => $g->count() > 1)->count());
    }

    public function test_equivalencies_join_the_copies_the_revisions_and_the_faculties(): void
    {
        $this->seedCurriculum();

        $this->assertSame(321, CourseEquivalency::query()->count());
        $this->assertSame(16, CourseEquivalency::query()->where('is_bidirectional', false)->count(), 'the one-way ones');

        $equivalencies = app(CourseEquivalencies::class);
        foreach (Course::query()->get() as $course) {
            $items = array_map(fn (array $item) => ['course_id' => $item['course_id'], 'direction' => $item['direction'], 'notes' => $item['notes']], $equivalencies->forCourse((string) $course->id));
            // The editor's own check: none equivalent to what it requires or what requires it.
            $this->assertCount(count($items), $equivalencies->resolve($course, $items), (string) $course->code);
        }

        $code = fn (string $code) => (string) Course::query()->where('code', $code)->value('id');
        $countsFor = fn (string $code) => $equivalencies->countsFor([$code])[$code] ?? [];
        // The other department's copy counts, both ways.
        $this->assertContains($code('NCS212'), $countsFor($code('SE212')));
        $this->assertContains($code('SE212'), $countsFor($code('NCS212')));
        // A university course, across faculties.
        $this->assertContains($code('ACC192'), $countsFor($code('SE192')));
        // The 2019 plan's course for its successor.
        $this->assertContains($code('SE180'), $countsFor($code('SE103')));
        // One way only: Calculus 1 counts for Mathematics for Business, not the reverse.
        $this->assertContains($code('STR101'), $countsFor($code('ACC103')));
        $this->assertNotContains($code('ACC103'), $countsFor($code('STR101')));
        // Technical English and Business English are not the same course.
        $this->assertNotContains($code('ACC295'), $countsFor($code('SE295')));
    }

    /* ---- The plans ------------------------------------------------------------------------- */

    public function test_three_plans_for_each_programme_each_passing_its_own_report(): void
    {
        $this->seedCurriculum();

        $plans = StudyPlan::query()->with('program')->get()->keyBy('code');
        $this->assertCount(18, $plans);
        $this->assertSame(12, $plans->where('status', 'active')->count());
        $this->assertSame(6, $plans->where('status', 'draft')->count());
        $academics = (string) User::query()->where('email', 'academics@optitime.local')->value('id');
        $reports = app(StudyPlanReport::class);
        foreach (['SE', 'NCS', 'STR', 'TE', 'ACC', 'MAR'] as $department) {
            $old = $plans["BSC-{$department}-2019"];
            $current = $plans["BSC-{$department}-2024"];
            $draft = $plans["BSC-{$department}-2027"];
            $this->assertSame(['active', 'active', 'draft'], [$old->status, $current->status, $draft->status]);
            // Each version made from the one before it.
            $this->assertNull($old->cloned_from_id);
            $this->assertSame((string) $old->id, (string) $current->cloned_from_id);
            $this->assertSame((string) $current->id, (string) $draft->cloned_from_id);
            $this->assertSame($academics, (string) $current->approved_by);
            $this->assertNull($draft->approved_at);

            foreach ([$old, $current, $draft] as $plan) {
                $report = $reports->of($plan);
                $this->assertSame([], $report['errors'], $plan->code);
                $this->assertSame([], $report['warnings'], $plan->code);
                $this->assertSame((int) $plan->program->total_credit_hours, (int) $plan->total_credit_hours, $plan->code);
                $this->assertSame((int) $plan->total_credit_hours, (int) StudyPlanGroup::query()->where('study_plan_id', $plan->id)->sum('min_credit_hours'), $plan->code);

                // The seven usual groups; a required one asks for all of its courses.
                $groups = StudyPlanGroup::query()->where('study_plan_id', $plan->id)->with('courses.course')->get();
                $this->assertSame(StudyPlanGroup::TYPES, $groups->pluck('type')->all(), $plan->code);
                foreach ($groups as $group) {
                    $hours = (int) $group->courses->sum(fn ($entry) => $entry->course->credit_hours);
                    StudyPlanGroup::isRequired($group->type)
                        ? $this->assertSame($hours, (int) $group->min_credit_hours, "{$plan->code} {$group->type}")
                        : $this->assertGreaterThan((int) $group->min_credit_hours, $hours, "{$plan->code} {$group->type}");
                    foreach ($group->courses as $entry) {
                        $this->assertNotNull($entry->recommended_semester);
                        $this->assertLessThanOrEqual((int) $plan->program->duration_semesters, $entry->recommended_semester);
                        $this->assertSame((int) ceil($entry->recommended_semester / 2), $entry->recommended_level);
                    }
                }
            }
        }
        $this->assertSame(['BSC-SE-2019', 'BSC-SE-2024', 'BSC-SE-2027'], $plans->keys()->filter(fn ($code) => str_starts_with($code, 'BSC-SE-'))->sort()->values()->all());
    }

    public function test_the_2019_plan_keeps_what_the_revision_replaced_and_the_draft_adds_new_electives(): void
    {
        $this->seedCurriculum();

        $codes = fn (string $plan) => DB::table('study_plan_courses')
            ->join('courses', 'courses.id', '=', 'study_plan_courses.course_id')
            ->where('study_plan_id', StudyPlan::query()->where('code', $plan)->value('id'))
            ->orderBy('courses.code')
            ->pluck('courses.code')->all();
        $old = $codes('BSC-SE-2019');
        $current = $codes('BSC-SE-2024');
        $draft = $codes('BSC-SE-2027');

        // Programming 1 and 2, Systems Analysis, Visual Programming and English 3
        // in 2019; their successors since 2024.
        $this->assertSame(['SE103', 'SE108', 'SE295', 'SE321', 'SE324'], array_values(array_diff($current, $old)));
        $this->assertSame(['SE180', 'SE181', 'SE285', 'SE382', 'SE383'], array_values(array_diff($old, $current)));
        $this->assertSame(['SE570', 'SE571'], array_values(array_diff($draft, $current)));
        $this->assertSame([], array_diff($current, $draft));
        $this->assertCount(66, $current);
    }

    public function test_the_prerequisite_map_and_the_plans_screen_read_them(): void
    {
        $this->seedCurriculum();
        Sanctum::actingAs(User::query()->where('email', 'academics@optitime.local')->sole());

        $register = $this->getJson('/api/study-plans')->assertOk();
        $plans = collect($register->json('plans'));
        $this->assertCount(18, $plans);
        $this->assertSame(0, $plans->sum('errors_count'));
        $this->assertSame(0, $plans->sum('warnings_count'));
        // Each regular student follows one plan in force; a draft is followed by nobody yet.
        $this->assertSame(collect($register->json('programs'))->sum('students'), $plans->sum('students'));
        $this->assertSame(0, $plans->where('status', 'draft')->sum('students'));

        $program = AcademicStructureSeeder::department('software')->programs()->sole();
        $graph = $this->getJson('/api/admin/prerequisites/graph?program_id='.$program->id)->assertOk();
        $this->assertSame('BSC-SE-2024', $graph->json('plan.code'), 'the plan in force for this year\'s intake');
        $this->assertSame([], $graph->json('loops'));
        // The plan's 66 courses, not the department's 73 (the 2019 and 2027 ones are in other versions).
        $this->assertSame(66, collect($graph->json('nodes'))->where('external', false)->count());

        $this->assertCount(436, $this->getJson('/api/admin/courses')->assertOk()->json());
    }

    /* ---- Running it again, and what it needs ----------------------------------------------- */

    public function test_a_second_run_changes_nothing_and_keeps_a_course_somebody_changed(): void
    {
        $this->seedCurriculum();

        $course = Course::query()->where('code', 'SE212')->sole();
        $course->update(['name_en' => 'Data Structures (revised)', 'credit_hours' => 3]);
        CoursePrerequisite::query()->where('course_id', $course->id)->delete();
        $counts = fn () => [
            Course::query()->count(),
            CoursePrerequisite::query()->count(),
            CourseEquivalency::query()->count(),
            StudyPlan::query()->count(),
            DB::table('study_plan_courses')->count(),
            CourseAssessmentComponent::query()->count(),
        ];
        $before = $counts();

        $this->seed(CurriculumSeeder::class);

        $this->assertSame($before, $counts());
        $this->assertSame('Data Structures (revised)', $course->fresh()->name_en);
        $this->assertSame(0, CoursePrerequisite::query()->where('course_id', $course->id)->count(), 'its requirements stay as they were left');
    }

    public function test_it_names_what_it_needs_when_the_departments_are_not_there(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AcademicStructureSeeder');

        $this->app->make(CurriculumSeeder::class)->setContainer($this->app)->__invoke();
    }

    /* ---- Who can teach what ------------------------------------------------------------------ */

    public function test_every_taught_part_of_every_course_has_teachers_qualified_for_it(): void
    {
        $this->seed(DatabaseSeeder::class);

        // What the qualifications seeder listed (the term's teaching adds the courses departments assigned since).
        $all = InstructorQualifiedCourse::query()->where('source', 'set')->with(['course:id,code,name_en,department_id,has_lab_component,room_consumed_hours,lab_consumed_hours,category', 'instructor.user:id,department_id'])->get();
        $this->assertSame(2863, $all->count());
        $this->assertSame(660, $all->pluck('instructor_id')->unique()->count(), 'every teacher has a list');
        $this->assertLessThanOrEqual(9, $all->countBy('instructor_id')->max());

        // The language staff: their language's courses in both departments of their faculty, for the lectures, liked.
        $languageOf = collect(AcademicStructureSeeder::LANGUAGES)
            ->mapWithKeys(fn (array $spec, string $language) => [(string) AcademicStructureSeeder::languageSpecialization($language)->id => $language]);
        [$language, $rows] = $all->partition(fn ($row) => $languageOf->has((string) $row->instructor->specialization_id));
        $this->assertSame(262, $language->count());
        $facultyOf = Department::query()->pluck('faculty_id', 'id')->map(fn ($id) => (string) $id);
        foreach ($language as $row) {
            $number = (int) substr((string) $row->course->code, -2);
            $this->assertContains($number, TeachingQualificationsSeeder::LANGUAGE_COURSES[$languageOf[(string) $row->instructor->specialization_id]], $row->course->code);
            $this->assertSame($facultyOf[(string) $row->instructor->user->department_id], $facultyOf[(string) $row->course->department_id], $row->course->code);
            $this->assertSame(['theory'], $row->components);
            $this->assertContains($row->preference, [4, 5]);
        }

        $keys = array_flip(array_keys(self::COURSES));
        $inField = 0;
        foreach ($rows as $row) {
            // Their own department's courses, and a lab only where the course has one.
            $this->assertSame((string) $row->instructor->user->department_id, (string) $row->course->department_id);
            if (in_array('lab', $row->components, true)) {
                $this->assertTrue($row->course->has_lab_component, $row->course->code);
            }
            // A course in their own field, liked more than one outside it.
            $department = array_search((string) $row->course->department_id, array_map(fn (string $key) => (string) AcademicStructureSeeder::department($key)->id, array_keys($keys)), true);
            $words = TeachingQualificationsSeeder::FIELD_KEYWORDS[array_keys($keys)[$department]][(string) $row->instructor->specialization_en] ?? [];
            $mine = collect($words)->contains(fn (string $word) => stripos((string) $row->course->name_en, $word) !== false);
            $inField += $mine ? 1 : 0;
            $this->assertContains($row->preference, $mine ? [4, 5] : [2, 3], $row->course->code);
        }
        $this->assertGreaterThan(0.6 * $rows->count(), $inField, 'most of what a teacher holds is in their field');

        $byCourse = $rows->groupBy('course_id');
        $byLanguage = $language->groupBy('course_id');
        $languageNumbers = array_merge(...array_values(TeachingQualificationsSeeder::LANGUAGE_COURSES));
        foreach (CurriculumSeeder::catalogue() as $key => $entry) {
            $department = AcademicStructureSeeder::department($key);
            foreach ($entry['courses'] as $number => $course) {
                $courseId = (string) Course::query()->where('department_id', $department->id)->where('code', $department->code.$course['suffix'])->value('id');
                if (in_array($course['origin'], ['university', 'previous'], true) && in_array($number, $languageNumbers, true)) {
                    $this->assertGreaterThanOrEqual(1, ($byLanguage[$courseId] ?? collect())->count(), $department->code.$course['suffix'].' language staff');

                    continue;
                }
                $mine = $byCourse[$courseId] ?? collect();
                if ($course['kind'] === null && $course['theory'] > 0) {
                    $this->assertGreaterThanOrEqual(3, $mine->filter(fn ($r) => in_array('theory', $r->components, true))->count(), $department->code.$course['suffix'].' theory');
                }
                if ($course['kind'] === null && $course['lab'] > 0) {
                    $labs = $mine->filter(fn ($r) => in_array('lab', $r->components, true))->count();
                    $this->assertGreaterThanOrEqual(8, $labs, $department->code.$course['suffix'].' lab');
                    $this->assertLessThanOrEqual(10, $labs, $department->code.$course['suffix'].' lab');
                }
                if ($course['kind'] !== null) {
                    $this->assertGreaterThanOrEqual(4, $mine->count(), $department->code.$course['suffix']);
                }
            }
        }
    }

    public function test_qualifications_are_local_only_and_a_teachers_own_list_is_kept(): void
    {
        $this->seed(DatabaseSeeder::class);

        $teacher = Instructor::query()->orderBy('created_at')->firstOrFail();
        InstructorQualifiedCourse::query()->where('instructor_id', $teacher->id)->delete();
        $before = InstructorQualifiedCourse::query()->count();
        InstructorQualifiedCourse::query()->create([
            'instructor_id' => $teacher->id,
            'course_id' => Course::query()->where('code', 'SE101')->value('id'),
            'components' => ['theory'],
            'preference' => 5,
        ]);

        $this->seed(TeachingQualificationsSeeder::class);

        $this->assertSame($before + 1, InstructorQualifiedCourse::query()->count(), 'nobody is listed twice');
        $this->assertSame(1, InstructorQualifiedCourse::query()->where('instructor_id', $teacher->id)->count(), 'their own list is theirs');

        InstructorQualifiedCourse::query()->delete();
        $this->app['env'] = 'production';
        try {
            $this->app->make(TeachingQualificationsSeeder::class)->setContainer($this->app)->__invoke();
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(0, InstructorQualifiedCourse::query()->count());
    }
}

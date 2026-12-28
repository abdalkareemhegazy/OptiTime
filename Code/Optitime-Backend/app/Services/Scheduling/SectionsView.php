<?php

namespace App\Services\Scheduling;

use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Program;
use App\Models\Semester;
use App\Models\User;
use App\Services\CourseStructureService;
use App\Services\SectionMeetingPlanner;
use App\Support\Access\Reach;
use App\Support\Teaching\TeachingLoads;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A term's sections as the screens read them: the term's list with the courses
 * it offers, one section whole, and who could teach it. What is done to them
 * is in `TermSections`.
 *
 * The list is thousands of rows long. What many of them share (the courses,
 * their departments, the teachers) comes beside them once, by id.
 */
final class SectionsView
{
    private const DEPARTMENT = ['id', 'code', 'name_ar', 'name_en'];

    public function __construct(private readonly CourseStructureService $structure) {}

    /** @return array<string, mixed> */
    public function overview(Semester $term, User $viewer): array
    {
        $reach = Reach::departmentIds($viewer, 'sections.view');
        $sections = $this->inReach('course_sections', $term, $reach)->orderBy('item.section_number')->get([
            'item.id', 'item.course_id', 'item.component', 'item.section_number', 'item.section_name', 'item.capacity',
            'item.parent_section_id', 'item.status', 'item.delivery_mode', 'item.language', 'item.restrictions',
        ]);
        $offerings = $this->inReach('course_offerings', $term, $reach)->where('item.is_active', true)->get([
            'item.id', 'item.course_id', 'item.status', 'item.expected_students', 'item.planned_theory_sections', 'item.planned_lab_sections',
        ]);
        [$teams, $teachers] = $this->staff($term);
        $courses = DB::table('courses')
            ->whereIn('id', $sections->pluck('course_id')->concat($offerings->pluck('course_id'))->unique()->values())
            ->get(['id', 'code', 'name_ar', 'name_en', 'department_id'])->keyBy('id');

        $live = $sections->where('status', '!=', 'cancelled');
        $theory = $live->where('component', 'theory')->countBy('course_id');
        $rows = $sections->map(fn (object $section) => $this->listed($section, $teams[$section->id] ?? [], $theory[$section->course_id] ?? 0))->all();
        $planned = $this->planned($offerings, $live->groupBy('course_id'), $term);
        $byComponent = $live->countBy('component');

        return [
            'term' => $term->heading(),
            'terms' => TermOfferings::terms()->map(fn (Semester $open) => $open->heading())->all(),
            'can' => array_map(
                fn (string $code) => $term->isOpen() && $viewer->canPermission($code),
                ['create' => 'sections.create', 'update' => 'sections.update', 'delete' => 'sections.delete'],
            ),
            'sections' => $rows,
            'courses' => $planned,
            'names' => [
                'courses' => (object) $courses->all(),
                'departments' => (object) DB::table('departments')->whereIn('id', $courses->pluck('department_id')->unique()->values())->get(self::DEPARTMENT)->keyBy('id')->all(),
                'teachers' => (object) $teachers->all(),
            ],
            'counts' => [
                'sections' => $live->count(),
                'cancelled' => $sections->count() - $live->count(),
                'theory' => $byComponent['theory'] ?? 0,
                'lab' => $byComponent['lab'] ?? 0,
                'tutorial' => $byComponent['tutorial'] ?? 0,
                'no_teacher' => count(array_filter($rows, fn (array $row) => in_array('no_teacher', $row['flags'], true))),
                'seats' => (int) $live->sum('capacity'),
                'courses_missing' => count(array_filter($planned, fn (array $row) => array_sum($row['missing']) > 0)),
                'courses_short' => count(array_filter($planned, fn (array $row) => $row['short'] !== [])),
            ],
        ];
    }

    /**
     * One section whole, with the programmes it may be restricted to and the
     * theory sections it may be tied to.
     *
     * @return array<string, mixed>
     */
    public function show(CourseSection $section): array
    {
        $section->loadMissing(['course.department', 'semester', 'parent', 'sectionInstructors']);
        $course = $section->course;
        $teachers = $this->teachers($section->sectionInstructors->pluck('instructor_id'), $section->semester);
        $canTeach = $this->qualifications($teachers->keys());
        $team = $section->sectionInstructors
            ->sortBy(fn (CourseSectionInstructor $taught) => [array_search($taught->role, CourseSectionInstructor::ROLES, true), (string) $taught->created_at])
            ->map(fn (CourseSectionInstructor $taught) => [
                'assignment_id' => $taught->id,
                'instructor_id' => $taught->instructor_id,
                'role' => $taught->role,
                'load_share' => (float) $taught->load_share,
                'qualified' => $canTeach($taught->instructor_id, $section->course_id, $section->component),
            ] + (array) $teachers[$taught->instructor_id])
            ->values()->all();
        $theory = CourseSection::query()->live()->inTerm($section->semester_id)
            ->where('course_id', $section->course_id)->where('component', 'theory')
            ->orderBy('section_number')->get(['id', 'section_number', 'section_name', 'capacity']);
        $restrictions = (array) $section->restrictions;
        $usage = $this->structure->sectionUsage([$section->id]);

        return [
            'id' => $section->id,
            'course' => $course->only([...self::DEPARTMENT, 'category', 'level']) + ['department' => $course->department?->only(self::DEPARTMENT)],
            'semester_id' => $section->semester_id,
            'course_offering_id' => $section->course_offering_id,
            'component' => $section->component,
            'section_number' => $section->section_number,
            'section_name' => $section->section_name,
            'capacity' => $section->capacity,
            'parent' => $section->parent?->only(['id', 'section_number', 'section_name']),
            'status' => $section->status,
            'cancelled_reason' => $section->cancelled_reason,
            'delivery_mode' => $section->delivery_mode,
            'language' => $section->language,
            'restrictions' => [
                'programs' => $restrictions['programs'] ?? [],
                'levels' => $restrictions['levels'] ?? [],
                'gender' => $restrictions['gender'] ?? null,
            ],
            'meetings_per_week' => $section->meetings_per_week,
            'meeting_minutes' => $section->meeting_minutes,
            'weekly_minutes' => SectionMeetingPlanner::weeklyMinutes($course, $section),
            'notes' => $section->notes,
            'teachers' => $team,
            'lectures' => ['draft' => $usage['sessions'] - $usage['published'], 'published' => $usage['published'], 'graded' => $usage['graded']],
            'flags' => $this->flags($section, $team, $theory->count()),
            'theory_sections' => $theory->where('id', '!=', $section->id)->map->only(['id', 'section_number', 'section_name', 'capacity'])->values()->all(),
            'programs' => Program::query()->where('is_active', true)->orderBy('code')->get([...self::DEPARTMENT, 'department_id'])
                ->map(fn (Program $program) => $program->only(self::DEPARTMENT) + ['own' => $program->department_id === $course->department_id])->values()->all(),
        ];
    }

    /**
     * The teachers who could be put on a section: those who teach this part of
     * it first, then the course's own department, each with their hours in the
     * term against their limit.
     *
     * @return list<array<string, mixed>>
     */
    public function teacherOptions(CourseSection $section, string $query = ''): array
    {
        $like = '%'.trim($query).'%';
        $people = Instructor::query()
            ->whereHas('user', fn ($user) => $user->where('is_active', true)->where(fn ($name) => $name
                ->where('full_name', 'like', $like)->orWhere('name_en', 'like', $like)->orWhere('employee_number', 'like', $like)))
            ->with('user:id,department_id,employee_number')
            ->get(['id', 'user_id'])->keyBy('id');
        $teachers = $this->teachers($people->keys(), $section->semester);
        $canTeach = $this->qualifications($people->keys());

        return $teachers
            ->map(fn (object $teacher, string $id) => [
                'id' => $id,
                'employee_number' => $people[$id]->user->employee_number,
                'own_department' => $people[$id]->user->department_id === $section->course->department_id,
                'qualified' => $canTeach($id, $section->course_id, $section->component),
            ] + (array) $teacher)
            ->sortBy(fn (array $row) => [$row['qualified'] === true ? 0 : 1, $row['own_department'] ? 0 : 1, (string) $row['name']])
            ->take(60)->values()->all();
    }

    /* ---- Reading the rows ------------------------------------------------------------------ */

    /** The term's rows of a table that name a course in reach, by the courses' codes. */
    private function inReach(string $table, Semester $term, ?array $reach): Builder
    {
        return DB::table("$table as item")->join('courses as course', 'course.id', '=', 'item.course_id')
            ->where('item.semester_id', $term->id)
            ->when($reach !== null, fn (Builder $query) => $query->whereIn('course.department_id', $reach))
            ->orderBy('course.code');
    }

    /**
     * Who teaches each of the term's sections, the primary first, and the
     * teachers themselves.
     *
     * @return array{0: array<string, list<array<string, mixed>>>, 1: Collection<string, object>}
     */
    private function staff(Semester $term): array
    {
        $order = array_flip(CourseSectionInstructor::ROLES);
        $taught = DB::table('course_section_instructors as taught')->join('course_sections as section', 'section.id', '=', 'taught.section_id')
            ->where('section.semester_id', $term->id)->orderBy('taught.created_at')->orderBy('taught.id')
            ->get(['taught.section_id', 'taught.instructor_id', 'taught.role', 'taught.load_share', 'section.course_id', 'section.component'])
            ->sortBy(fn (object $one) => $order[$one->role]);
        $teachers = $this->teachers($taught->pluck('instructor_id')->unique(), $term);
        $canTeach = $this->qualifications($teachers->keys());
        $teams = [];
        foreach ($taught as $one) {
            $teams[$one->section_id][] = [
                'instructor_id' => $one->instructor_id,
                'role' => $one->role,
                'load_share' => (float) $one->load_share,
                'qualified' => $canTeach($one->instructor_id, $one->course_id, $one->component),
                'overloaded' => $teachers[$one->instructor_id]->overloaded,
            ];
        }

        return [$teams, $teachers];
    }

    /**
     * Teachers' names, with their hours in the term against their limit.
     *
     * @param  Collection<int, string>  $ids
     * @return Collection<string, object>
     */
    private function teachers(Collection $ids, Semester $term): Collection
    {
        $loads = $ids->isEmpty() ? [] : TeachingLoads::of(null, $term->id);

        return DB::table('instructors as teacher')->join('users as person', 'person.id', '=', 'teacher.user_id')
            ->whereIn('teacher.id', $ids->values())
            ->get(['teacher.id', 'person.full_name as name', 'person.name_en', 'person.is_active as active', 'teacher.max_work_hours_per_week as max_hours'])
            ->each(function (object $teacher) use ($loads) {
                $teacher->active = (bool) $teacher->active;
                $teacher->hours = $loads[$teacher->id]['hours'] ?? 0;
                $teacher->max_hours = (int) $teacher->max_hours ?: null;
                $teacher->overloaded = $teacher->max_hours !== null && $teacher->hours > $teacher->max_hours;
            })
            ->keyBy('id');
    }

    /**
     * Whether a teacher teaches a part of a course, as their teaching profile
     * says; null while they have none, so a teacher nobody has described is not
     * flagged on every section.
     *
     * @param  Collection<int, string>  $teacherIds
     * @return Closure(string $teacher, string $course, string $component): ?bool
     */
    private function qualifications(Collection $teacherIds): Closure
    {
        $profiles = DB::table('instructor_qualified_courses')->whereIn('instructor_id', $teacherIds)
            ->get(['instructor_id', 'course_id', 'components'])
            ->groupBy('instructor_id')->map(fn (Collection $courses) => $courses->pluck('components', 'course_id'));

        return function (string $teacher, string $course, string $component) use ($profiles): ?bool {
            $profile = $profiles->get($teacher);
            if ($profile === null) {
                return null;
            }
            $parts = json_decode((string) $profile->get($course), true) ?: [];

            // A profile knows theory and lab; a tutorial is taught as theory is.
            return in_array($component === 'lab' ? 'lab' : 'theory', $parts, true);
        };
    }

    /* ---- What the list says of each -------------------------------------------------------- */

    /**
     * @param  list<array<string, mixed>>  $team
     * @param  int  $theory  the live theory sections of its course
     * @return array<string, mixed>
     */
    private function listed(object $section, array $team, int $theory): array
    {
        return [
            'id' => $section->id,
            'course_id' => $section->course_id,
            'component' => $section->component,
            'section_number' => $section->section_number,
            'section_name' => $section->section_name,
            'capacity' => (int) $section->capacity,
            'parent_section_id' => $section->parent_section_id,
            'status' => $section->status,
            'delivery_mode' => $section->delivery_mode,
            'language' => $section->language,
            'restricted' => array_filter((array) json_decode((string) $section->restrictions, true)) !== [],
            'teachers' => $team,
            'flags' => $this->flags($section, $team, $theory),
        ];
    }

    /**
     * What is worth a look on a section: nobody to teach it, somebody who does
     * not teach its part or is over their hours, a lab or tutorial tied to none
     * of several theory sections.
     *
     * @param  list<array{qualified: ?bool, overloaded: bool}>  $team
     * @return list<string>
     */
    private function flags(object $section, array $team, int $theorySections): array
    {
        if ($section->status === 'cancelled') {
            return [];
        }

        return array_keys(array_filter([
            'no_teacher' => $team === [],
            'not_qualified' => in_array(false, array_column($team, 'qualified'), true),
            'overloaded' => in_array(true, array_column($team, 'overloaded'), true),
            'untied' => $section->component !== 'theory' && $section->parent_section_id === null && $theorySections > 1,
        ]));
    }

    /**
     * The term's offerings against their sections: how many of each kind there
     * are and were planned, and the seats against the students expected.
     *
     * @param  Collection<int, object>  $offerings
     * @param  Collection<string, Collection<int, object>>  $ofCourse  each course's live sections
     * @return list<array<string, mixed>>
     */
    private function planned(Collection $offerings, Collection $ofCourse, Semester $term): array
    {
        // The courses an earlier term has sections of, which can be copied.
        $earlier = DB::table('course_sections as section')->join('semesters as term', 'term.id', '=', 'section.semester_id')
            ->where('term.start_date', '<', $term->start_date->toDateString())->where('section.status', '!=', 'cancelled')
            ->distinct()->pluck('section.course_id')->flip();

        return $offerings->map(function (object $offering) use ($ofCourse, $earlier) {
            $own = $ofCourse->get($offering->course_id) ?? collect();
            $existing = [];
            $seats = [];
            foreach (CourseSection::COMPONENTS as $component) {
                $of = $own->where('component', $component);
                $existing[$component] = $of->count();
                $seats[$component] = (int) $of->sum('capacity');
            }
            $planned = ['theory' => (int) $offering->planned_theory_sections, 'lab' => (int) $offering->planned_lab_sections];
            $expected = (int) $offering->expected_students;

            return [
                'offering_id' => $offering->id,
                'offering_status' => $offering->status,
                'course_id' => $offering->course_id,
                'expected' => $expected,
                'planned' => $planned,
                'existing' => $existing,
                'seats' => $seats,
                'missing' => [
                    'theory' => max(0, $planned['theory'] - $existing['theory']),
                    'lab' => max(0, $planned['lab'] - $existing['lab']),
                ],
                'short' => array_values(array_filter(['theory', 'lab'], fn (string $component) => $existing[$component] > 0 && $expected > $seats[$component])),
                'copyable' => $own->isEmpty() && isset($earlier[$offering->course_id]),
            ];
        })->all();
    }
}

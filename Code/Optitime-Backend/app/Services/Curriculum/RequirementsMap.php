<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CourseEquivalency;
use App\Models\CoursePrerequisite;
use App\Models\Department;
use App\Models\Program;
use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\Colleges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The requirements map's page in one answer: the courses of a department, or
 * of a programme's study plan in force wherever they are taught, with every
 * requirement between them and with the ones outside; and the departments and
 * programmes it can be asked for. A study plan's own page draws its courses
 * with the same lines (`between`).
 */
final class RequirementsMap
{
    public function __construct(
        private readonly CourseRequirements $requirements,
        private readonly CourseEquivalencies $equivalencies,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $viewer, ?Program $program, ?string $departmentId): array
    {
        $reach = Reach::departmentIds($viewer, 'courses.view');
        $departmentId = (string) (($program?->department_id ?? $departmentId) ?: $this->home($viewer, $reach));
        Reach::assertCovers($viewer, 'courses.view', $departmentId);

        $plan = $program ? $this->planInForce($program) : null;
        $placed = $plan
            ? StudyPlanCourse::query()->where('study_plan_id', $plan->id)->get()->keyBy('course_id')
            : collect();
        $own = $plan ? Course::query()->whereKey($placed->keys())->get() : $this->coursesOf($departmentId);
        $map = $this->between($own, $placed);

        return [
            'places' => $this->places($reach),
            'department_id' => $departmentId,
            'programs' => $this->programs($departmentId),
            'program_id' => $program?->id,
            // The programme's plan in force, whose courses these are; without one, its department's.
            'plan' => $plan?->only(['id', 'code', 'name_ar', 'name_en', 'effective_from_year']),
            // A plan's courses are placed in the plan: only a department's map is drawn on.
            'can' => [
                'draw' => ! $plan && Reach::covers($viewer, 'courses.update', $departmentId),
                'add' => ! $plan && Reach::covers($viewer, 'courses.create', $departmentId),
            ],
            // What a requirement may ask for at least.
            'letters' => $this->requirements->letters(),
            'stamp' => $this->stampOf($map),
        ] + $map;
    }

    /**
     * The courses in use of the other departments, which one of this
     * department's may need: to be chosen among and brought onto its map. Each
     * says how many courses need it, and `colleges` whose they are.
     *
     * @return array{colleges: list<array<string, mixed>>, courses: list<array<string, mixed>>}
     */
    public function elsewhere(string $departmentId): array
    {
        $needed = DB::table('course_prerequisites')->groupBy('prerequisite_course_id')
            ->selectRaw('prerequisite_course_id, count(distinct course_id) as courses')->pluck('courses', 'prerequisite_course_id');
        $courses = Course::query()->where('department_id', '!=', $departmentId)->where('is_active', true)->orderBy('code')
            ->get(['id', 'department_id', 'code', 'name_ar', 'name_en', 'level', 'category', 'credit_hours', 'is_active']);

        return [
            'colleges' => Colleges::within($courses->pluck('department_id')->unique()->values()->all())->all(),
            'courses' => $courses->map(fn (Course $course) => $this->node($course) + [
                'external' => true,
                'department_id' => $course->department_id,
                'needed_by' => (int) ($needed[$course->id] ?? 0),
            ])->all(),
        ];
    }

    /** The map of a department in a word: another one once a course, a year, a requirement or an equivalent of it changes. */
    public function stamp(string $departmentId): string
    {
        return $this->stampOf($this->between($this->coursesOf($departmentId), collect()));
    }

    /** @param  array<string, mixed>  $map */
    private function stampOf(array $map): string
    {
        return hash('xxh128', json_encode([
            array_map(fn (array $node) => [$node['id'], $node['level'], $node['is_active']], $map['nodes']),
            $map['edges'],
            array_map(fn (array $items) => array_column($items, 'direction', 'course_id'), (array) $map['equivalents']),
        ]));
    }

    /** @return Models<int, Course> */
    private function coursesOf(string $departmentId): Models
    {
        return Course::query()->where('department_id', $departmentId)->orderBy('code')->get();
    }

    /**
     * The courses with every requirement between them and with the ones
     * outside.
     *
     * @param  Models<int, Course>  $own  those of several departments with theirs loaded, to be told apart by it
     * @param  Collection<string, StudyPlanCourse>  $placed  by course, where a plan puts them
     * @param  bool  $onward  with the courses outside that need them, too
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>, loops: list<list<string>>, equivalents: object}
     */
    public function between(Models $own, Collection $placed, bool $onward = true): array
    {
        $ids = $own->modelKeys();
        $rows = $this->rows()
            ->where(fn (Builder $query) => $query->whereIn('course_id', $ids)
                ->when($onward, fn (Builder $either) => $either->orWhereIn('prerequisite_course_id', $ids)))
            ->get();
        // What they need from elsewhere, and what elsewhere needs from them.
        $others = Course::query()->with('department:id,code,name_ar,name_en')
            ->whereKey($rows->pluck('course_id')->concat($rows->pluck('prerequisite_course_id'))->unique()->diff($ids)->values())
            ->orderBy('code')->get();

        return [
            'nodes' => [
                ...$own->map(fn (Course $course) => $this->node($course, $placed[$course->id] ?? null)
                    + ['external' => false, 'department' => $this->departmentOf($course)]),
                // Another department's, or outside the plan.
                ...$others->map(fn (Course $course) => $this->node($course) + ['external' => true, 'department' => $this->departmentOf($course)]),
            ],
            'edges' => $rows->map($this->edge(...))->all(),
            // Courses each waiting for another of them: no student gets into any.
            'loops' => collect($this->requirements->loops($this->requirements->edges()))
                ->filter(fn (array $loop) => array_intersect($loop, $ids) !== [])->values()->all(),
            'equivalents' => (object) $this->equivalents($ids),
        ];
    }

    /**
     * Every requirement in the catalogue.
     *
     * @return list<array<string, mixed>>
     */
    public function edges(): array
    {
        return $this->rows()->get()->map($this->edge(...))->all();
    }

    /** Requirements, in the order a map is told in. */
    private function rows(): Builder
    {
        return CoursePrerequisite::query()->orderBy('course_id')->orderBy('type')->orderBy('group_no')->orderBy('prerequisite_course_id');
    }

    /**
     * From what is needed to the course that needs it; of one group, any will do.
     *
     * @return array<string, mixed>
     */
    private function edge(CoursePrerequisite $row): array
    {
        return [
            'from' => $row->prerequisite_course_id,
            'to' => $row->course_id,
            'type' => $row->type,
            'group_no' => (int) $row->group_no,
            'min_grade' => $row->min_grade,
        ];
    }

    /**
     * The department opened on when none is asked for: their own when they may
     * see it, else the first they may.
     *
     * @param  list<string>|null  $reach
     */
    private function home(User $viewer, ?array $reach): string
    {
        $own = (string) $viewer->department_id;
        if ($own !== '' && ($reach === null || in_array($own, $reach, true))) {
            return $own;
        }

        return (string) Department::query()->when($reach !== null, fn ($query) => $query->whereKey($reach))->orderBy('code')->value('id');
    }

    /**
     * The colleges and departments there are to see, each with its courses in use.
     *
     * @param  list<string>|null  $reach
     * @return list<array<string, mixed>>
     */
    private function places(?array $reach): array
    {
        $courses = DB::table('courses')->where('is_active', true)->groupBy('department_id')
            ->selectRaw('department_id, count(*) as courses')->pluck('courses', 'department_id');

        return Colleges::within($reach)->map(fn (array $college) => [
            ...$college,
            'departments' => array_map(
                fn (array $department) => $department + ['courses_count' => (int) ($courses[$department['id']] ?? 0)],
                $college['departments'],
            ),
        ])->all();
    }

    /**
     * The department's programmes with a plan in force: the others have no
     * courses of their own to show.
     *
     * @return list<array<string, mixed>>
     */
    private function programs(string $departmentId): array
    {
        return Program::query()->where('department_id', $departmentId)
            ->whereHas('studyPlans', fn ($plans) => $plans->where('status', 'active'))
            ->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en'])->toArray();
    }

    /**
     * The programme's approved plan for this year's intake: the latest whose
     * year has come, else the nearest one still to come.
     */
    private function planInForce(Program $program): ?StudyPlan
    {
        $active = $program->studyPlans()->where('status', 'active')->orderBy('effective_from_year')->get();

        return $active->where('effective_from_year', '<=', now()->year)->last() ?? $active->first();
    }

    /**
     * A course, in the year and term its plan puts it; without a plan, in its
     * own suggested year.
     *
     * @return array<string, mixed>
     */
    public function node(Course $course, ?StudyPlanCourse $placed = null): array
    {
        return [
            'id' => $course->id,
            'code' => $course->code,
            'name_ar' => $course->name_ar,
            'name_en' => $course->name_en,
            'level' => $placed?->recommended_level ?? ($course->level !== null ? (int) $course->level : null),
            'semester' => $placed?->recommended_semester,
            'category' => $course->category ?: 'theoretical',
            'credit_hours' => $course->credit_hours !== null ? (int) $course->credit_hours : null,
            'is_active' => $course->is_active !== false,
        ];
    }

    /** @return array<string, mixed>|null */
    private function departmentOf(Course $course): ?array
    {
        return $course->relationLoaded('department') ? $course->department?->only(['id', 'code', 'name_ar', 'name_en']) : null;
    }

    /**
     * Each course's equivalents, seen from it; they may be anywhere in the catalogue.
     *
     * @param  list<string>  $ids
     * @return array<string, list<array<string, mixed>>>
     */
    private function equivalents(array $ids): array
    {
        $said = array_flip(['course_id', 'code', 'name_ar', 'name_en', 'is_active', 'direction']);
        $pairs = $this->equivalencies->pairsTouching($ids);
        $equivalents = [];
        foreach ($ids as $id) {
            $mine = $pairs->filter(fn (CourseEquivalency $pair) => in_array($id, [$pair->course_id, $pair->equivalent_course_id], true));
            if ($mine->isNotEmpty()) {
                $equivalents[$id] = array_map(fn (array $item) => array_intersect_key($item, $said), $this->equivalencies->fromRows($id, $mine));
            }
        }

        return $equivalents;
    }
}

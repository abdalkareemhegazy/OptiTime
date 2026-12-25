<?php

namespace App\Services\Curriculum;

use App\Models\Course;
use App\Models\CourseEquivalency;
use App\Models\Program;
use App\Models\StudyPlan;
use App\Models\StudyPlanCourse;
use App\Models\StudyPlanGroup;
use App\Models\User;
use App\Services\Scheduling\PlanCohorts;
use App\Support\Access\Reach;
use App\Support\Organization\Colleges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Study plans as their screens read them, each screen in one answer: the
 * programmes with their plans (`register`), one plan whole (`page`), and what
 * a draft is drawn from (`drawing`).
 */
final class StudyPlanReader
{
    /** Whom a plan was copied from and approved by. */
    private const HISTORY = ['clonedFrom:id,code', 'approver:id,full_name,name_en'];

    public function __construct(
        private readonly StudyPlanReport $report,
        private readonly RequirementsMap $map,
        private readonly CourseRequirements $requirements,
    ) {}

    /**
     * The plans' page: the programmes in reach, the colleges and departments
     * they are filed under, and every plan of theirs, the newest first, with
     * how many students follow it and how much its report found.
     *
     * @return array<string, mixed>
     */
    public function register(User $viewer): array
    {
        $reach = Reach::departmentIds($viewer, 'study_plans.view');
        $programs = Program::query()->when($reach !== null, fn (Builder $query) => $query->whereIn('department_id', $reach))
            ->orderBy('code')
            ->get(['id', 'department_id', 'code', 'name_ar', 'name_en', 'degree_level', 'total_credit_hours', 'duration_semesters', 'is_active']);
        $plans = StudyPlan::query()->whereIn('program_id', $programs->modelKeys())
            ->with([StudyPlans::PROGRAM, 'groups.'.StudyPlanReport::COURSES, ...self::HISTORY])
            ->orderByDesc('effective_from_year')->orderBy('code')->get();
        $needs = $this->report->needs($plans->flatMap(fn (StudyPlan $plan) => $this->entries($plan))->pluck('course_id')->unique()->values()->all());
        $admitted = $this->admitted($programs->modelKeys());
        $followers = $this->followers($plans, $admitted);

        return [
            'faculties' => Colleges::within($reach)->all(),
            'programs' => $programs->map(fn (Program $program) => $program->toArray() + [
                'students' => array_sum($admitted[$program->id] ?? []),
            ])->all(),
            'plans' => $plans->map(function (StudyPlan $plan) use ($needs, $followers) {
                $report = $this->report->of($plan, $needs);

                return $this->header($plan) + [
                    'students' => $followers[$plan->id] ?? 0,
                    'courses_count' => $this->entries($plan)->count(),
                    'errors_count' => count($report['errors']),
                    'warnings_count' => count($report['warnings']),
                ];
            })->all(),
        ];
    }

    /**
     * A plan whole: its programme and the programme's other plans, its groups,
     * its courses with every requirement among them and what they need from
     * outside it, what its report found, and what this person may do with it.
     *
     * @return array<string, mixed>
     */
    public function page(User $viewer, StudyPlan $plan): array
    {
        $plan->loadMissing([StudyPlans::PROGRAM, 'groups.'.StudyPlanReport::COURSES, ...self::HISTORY]);
        $versions = StudyPlan::query()->where('program_id', $plan->program_id)
            ->orderByDesc('effective_from_year')->orderBy('code')
            ->get(['id', 'program_id', 'code', 'name_ar', 'name_en', 'effective_from_year', 'status']);
        $entries = $this->entries($plan);
        $courses = Models::make($entries->map(fn (StudyPlanCourse $entry) => $entry->course)->sortBy('code')->values());

        return $this->header($plan) + [
            'program' => $plan->program->toArray(),
            'versions' => $versions->makeHidden('program_id')->toArray(),
            'students' => $this->followers($versions, $this->admitted([$plan->program_id]))[$plan->id] ?? 0,
            'groups' => $this->groups($plan),
            'report' => $this->report->of($plan),
            'can' => $this->can($viewer, $plan),
        ] + $this->map->between($courses->load('department:id,code,name_ar,name_en'), $entries->keyBy('course_id'), onward: false);
    }

    /**
     * What a draft is drawn from: its groups, every course of the university
     * with the colleges they are filed under, and every requirement and
     * equivalent between them.
     *
     * @return array<string, mixed>
     */
    public function drawing(User $viewer, StudyPlan $plan): array
    {
        $lines = ['groups' => $this->groups($plan), 'edges' => $this->map->edges(), 'pairs' => $this->pairs()];
        $elsewhere = DB::table('study_plan_courses as entry')->join('study_plans as plan', 'plan.id', '=', 'entry.study_plan_id')
            ->where('plan.status', '!=', 'archived')->where('plan.program_id', '!=', $plan->program_id)
            ->groupBy('entry.course_id')->selectRaw('entry.course_id, count(distinct plan.program_id) as programs')
            ->pluck('programs', 'course_id');

        return $lines + [
            'id' => $plan->id,
            'program' => $plan->program->toArray(),
            // Where a course added is made unless it says another.
            'department_id' => $plan->program->department_id,
            'total_credit_hours' => $plan->total_credit_hours,
            // The names a group of each type starts with.
            'group_names' => array_map(fn (array $names) => ['name_ar' => $names[0], 'name_en' => $names[1]], StudyPlans::DEFAULT_NAMES),
            'places' => Colleges::within(null)->all(),
            'courses' => Course::query()->orderBy('code')
                ->get(['id', 'department_id', 'code', 'name_ar', 'name_en', 'level', 'category', 'credit_hours', 'is_active'])
                ->map(fn (Course $course) => Arr::except($this->map->node($course), 'semester') + [
                    'department_id' => $course->department_id,
                    // How many other programmes have it in a plan of theirs.
                    'programs' => (int) ($elsewhere[$course->id] ?? 0),
                ])->all(),
            'letters' => $this->requirements->letters(),
            // The departments whose courses this person may draw lines to, and add some to; null for every one.
            'draws_in' => Reach::departmentIds($viewer, 'courses.update'),
            'adds_in' => Reach::departmentIds($viewer, 'courses.create'),
            'stamp' => $this->stampOf($lines),
        ];
    }

    /** What a draft is drawn from in a word: another one once its groups, or a line between any two courses, change. */
    public function stamp(StudyPlan $plan): string
    {
        return $this->stampOf(['groups' => $this->groups($plan), 'edges' => $this->map->edges(), 'pairs' => $this->pairs()]);
    }

    /** @param  array<string, mixed>  $lines */
    private function stampOf(array $lines): string
    {
        return hash('xxh128', json_encode($lines));
    }

    /** @return array<string, mixed> */
    private function header(StudyPlan $plan): array
    {
        return $plan->only(['id', 'program_id', 'code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours', 'status', 'notes']) + [
            'cloned_from' => $plan->clonedFrom?->only(['id', 'code']),
            'approved_by' => $plan->approver ? [
                'name_ar' => $plan->approver->full_name ?: $plan->approver->name_en,
                'name_en' => $plan->approver->name_en ?: $plan->approver->full_name,
            ] : null,
            'approved_at' => $plan->approved_at?->toIso8601String(),
            'updated_at' => $plan->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function groups(StudyPlan $plan): array
    {
        // Read alike twice over, for a stamp to match.
        return $plan->groups()->orderBy('id')->with(['courses' => fn ($courses) => $courses->orderBy('id')])->get()->map(fn (StudyPlanGroup $group) => [
            'required' => StudyPlanGroup::isRequired($group->type),
            'courses' => $group->courses->map->only(['id', 'course_id', 'recommended_semester', 'recommended_level'])->all(),
        ] + $group->only(['id', 'type', 'name_ar', 'name_en', 'min_credit_hours']))->all();
    }

    /** @return Collection<int, StudyPlanCourse> */
    private function entries(StudyPlan $plan): Collection
    {
        return $plan->groups->flatMap(fn (StudyPlanGroup $group) => $group->courses);
    }

    /**
     * Every pair of equivalents, from the one that counts to the one it counts
     * for, or both ways.
     *
     * @return list<array{from: string, to: string, both: bool}>
     */
    private function pairs(): array
    {
        return CourseEquivalency::query()->orderBy('course_id')->orderBy('equivalent_course_id')
            ->get(['course_id', 'equivalent_course_id', 'is_bidirectional'])
            ->map(fn (CourseEquivalency $pair) => [
                'from' => $pair->equivalent_course_id, 'to' => $pair->course_id, 'both' => $pair->is_bidirectional,
            ])->all();
    }

    /** @return array<string, bool> */
    private function can(User $viewer, StudyPlan $plan): array
    {
        $may = fn (string $code) => Reach::covers($viewer, $code, $plan->program->department_id);
        $draft = $plan->status === 'draft';

        return [
            // Its names and its notes, whatever it is; a draft's content with them.
            'update' => $may('study_plans.update'),
            'draw' => $draft && $may('study_plans.update'),
            'activate' => $may('study_plans.activate'),
            'clone' => $may('study_plans.create'),
            'delete' => $draft && $may('study_plans.delete'),
        ];
    }

    /**
     * Those studying regularly in each programme, by the year they were
     * admitted in.
     *
     * @param  list<string>  $programIds
     * @return array<string, array<int, int>>
     */
    private function admitted(array $programIds): array
    {
        $now = PlanCohorts::currentStart() ?? PlanCohorts::startYear(now());

        return DB::table('students')->join('users', 'users.id', '=', 'students.user_id')
            ->whereIn('students.program_id', $programIds)->where('students.study_status', 'regular')->where('users.is_active', true)
            ->groupBy('students.program_id', 'students.year_level')
            ->selectRaw('students.program_id, students.year_level, count(*) as students')
            ->get()->groupBy('program_id')
            ->map(fn (Collection $years) => $years->mapWithKeys(fn (object $year) => [$now + 1 - (int) $year->year_level => (int) $year->students])->all())
            ->all();
    }

    /**
     * How many of them follow each plan in force: each, the one of the year
     * they were admitted in.
     *
     * @param  Models<int, StudyPlan>  $plans  every plan of the programmes
     * @param  array<string, array<int, int>>  $admitted
     * @return array<string, int>
     */
    private function followers(Models $plans, array $admitted): array
    {
        $followers = [];
        foreach ($plans->where('status', 'active')->sortBy('effective_from_year')->groupBy('program_id') as $programId => $inForce) {
            $oldestFirst = $inForce->map(fn (StudyPlan $plan) => ['id' => $plan->id, 'from' => $plan->effective_from_year])->values()->all();
            foreach ($admitted[$programId] ?? [] as $year => $students) {
                $id = PlanCohorts::planFor($oldestFirst, $year)['id'];
                $followers[$id] = ($followers[$id] ?? 0) + $students;
            }
        }

        return $followers;
    }
}

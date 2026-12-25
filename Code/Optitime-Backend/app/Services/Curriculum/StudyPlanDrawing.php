<?php

namespace App\Services\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyPlan;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A draft's groups and courses, whole, and what was drawn with them: courses
 * added, and the requirements and equivalents of any course of the university
 * (`CourseDrawing`). Saved together or not at all.
 */
final class StudyPlanDrawing
{
    public function __construct(
        private readonly StudyPlans $plans,
        private readonly StudyPlanReader $reader,
        private readonly CourseDrawing $courses,
    ) {}

    public function save(Request $request, StudyPlan $plan): void
    {
        $this->plans->assertDraft($plan);
        $request->mergeIfMissing(['courses' => [], 'requirements' => [], 'equivalents' => []]);
        $drawn = $this->courses->checked($request, [
            'groups' => ['present', 'array'],
            // What it was drawn on; without one, it is saved over whatever is there.
            'stamp' => ['nullable', 'string'],
            // Of another department than the programme's, when it says so.
            'courses.*.department_id' => ['nullable', 'uuid', 'exists:departments,id'],
        ]);

        DB::transaction(function () use ($request, $plan, $drawn) {
            $this->hold($plan, $drawn);
            if (isset($drawn['stamp']) && $drawn['stamp'] !== $this->reader->stamp($plan)) {
                throw BusinessRuleException::of('CUR_PLAN_CHANGED', 409);
            }
            $added = $this->courses->add($request, $drawn['courses'], $plan->program->department_id);
            $this->courses->name($request, $drawn);
            $this->courses->tieAll($request, $drawn);

            $before = $this->plans->codes($plan);
            $this->plans->syncContent($plan, $this->plans->resolveContent($plan, $drawn['groups'], $added));
            $after = $this->plans->codes($plan);
            AuditLogger::log($request->user(), 'study_plans.content', StudyPlan::class, $plan->id, [
                'code' => $plan->code,
                'groups' => $plan->groups()->count(),
                'courses' => count($after),
                'joined' => array_values(array_diff_key($after, $before)),
                'left' => array_values(array_diff_key($before, $after)),
            ], $request);
        });
    }

    /**
     * One drawing of a plan is saved at a time, and one of any department
     * whose courses it ties.
     *
     * @param  array<string, mixed>  $drawn
     */
    private function hold(StudyPlan $plan, array $drawn): void
    {
        $this->plans->assertDraft(StudyPlan::query()->lockForUpdate()->findOrFail($plan->id));
        $tied = [...array_column($drawn['requirements'], 'course'), ...array_column($drawn['equivalents'], 'course')];
        if ($tied !== []) {
            Department::query()->whereIn('id', Course::query()->whereKey($tied)->select('department_id'))->orderBy('id')->lockForUpdate()->get('id');
        }
    }
}

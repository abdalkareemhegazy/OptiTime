<?php

namespace App\Services\Organization;

use App\Models\GradingScheme;
use App\Models\Program;
use App\Models\StudyPlan;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\Colleges;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Academic programmes as their screens read them: each with its department
 * and college, the grading scheme its students are marked on, how many of
 * them each of its years holds, and its study plans.
 */
final class ProgramCatalogue
{
    /**
     * The programmes' page in one answer: the programmes in reach, the
     * colleges and departments they are filed under (a department that awards
     * nothing yet is there too), and the grading schemes there are.
     *
     * @return array<string, mixed>
     */
    public function register(User $viewer): array
    {
        $reach = Reach::departmentIds($viewer, 'programs.view');

        return [
            'faculties' => Colleges::within($reach, ['graduation_hours'])->all(),
            'schemes' => GradingScheme::query()->orderByDesc('is_default')->orderBy('name_en')
                ->get(['id', 'name_ar', 'name_en', 'pass_mark', 'is_default'])->all(),
            'programs' => $this->rows(fn (Builder $query) => $query->when($reach !== null, fn (Builder $q) => $q->whereIn('department_id', $reach))),
        ];
    }

    /**
     * @param  Closure(Builder): mixed  $which
     * @return list<array<string, mixed>>
     */
    public function rows(Closure $which): array
    {
        $programs = Program::query()->tap($which)->orderBy('code')->with([
            'department.faculty',
            'gradingScheme:id,name_ar,name_en',
            'studyPlans' => fn ($plans) => $plans->orderByDesc('effective_from_year')->orderBy('code')
                ->select(['id', 'program_id', 'code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours', 'status']),
        ])->get();
        $years = $this->years($programs->modelKeys());

        return $programs->map(fn (Program $program) => $this->present($program, $years[$program->id] ?? collect()))->all();
    }

    /** @return array<string, mixed> */
    public function one(string $id): array
    {
        return $this->rows(fn (Builder $query) => $query->whereKey($id))[0];
    }

    /**
     * How many students each year of each programme holds, and how many of
     * them study regularly.
     *
     * @param  list<string>  $ids
     * @return Collection<string, Collection<int, object>>
     */
    private function years(array $ids): Collection
    {
        return DB::table('students')->whereIn('program_id', $ids)
            ->groupBy('program_id', 'year_level')->orderBy('year_level')
            ->selectRaw("program_id, year_level, count(*) as students, sum(case when study_status = 'regular' then 1 else 0 end) as regular")
            ->get()->groupBy('program_id');
    }

    /**
     * @param  Collection<int, object>  $years
     * @return array<string, mixed>
     */
    private function present(Program $program, Collection $years): array
    {
        $department = $program->department;
        $faculty = $department?->faculty;
        $thresholds = array_map('intval', $program->level_thresholds ?? []);

        return [
            'id' => $program->id,
            'code' => $program->code,
            'name_ar' => $program->name_ar,
            'name_en' => $program->name_en,
            'degree_level' => $program->degree_level,
            'total_credit_hours' => $program->total_credit_hours,
            'duration_semesters' => $program->duration_semesters,
            'max_duration_semesters' => $program->max_duration_semesters,
            'years' => (int) ceil($program->duration_semesters / 2),
            'level_thresholds' => $thresholds,
            'levels' => count($thresholds),
            'is_active' => $program->is_active,
            // Its own scheme, or null for the default.
            'grading_scheme_id' => $program->grading_scheme_id,
            'grading_scheme' => $program->gradingScheme?->only(['id', 'name_ar', 'name_en']),
            'department_id' => $program->department_id,
            'department' => $department?->only(['id', 'code', 'name_ar', 'name_en', 'is_active']),
            'faculty' => $faculty?->only(['id', 'code', 'name_ar', 'name_en', 'color']),
            'students_count' => (int) $years->sum('students'),
            'regular_students_count' => (int) $years->sum('regular'),
            // Year => students, as an object even when empty.
            'students_by_level' => (object) $years->pluck('students', 'year_level')->map(intval(...))->all(),
            // The newest first: drafts, the ones in force, and the ones replaced.
            'study_plans_count' => $program->studyPlans->count(),
            'plans' => $program->studyPlans->map(fn (StudyPlan $plan) => $plan->only([
                'id', 'code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours', 'status',
            ]))->all(),
            'created_at' => $program->created_at?->toIso8601String(),
            'updated_at' => $program->updated_at?->toIso8601String(),
        ];
    }
}

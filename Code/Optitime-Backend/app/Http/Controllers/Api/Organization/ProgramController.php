<?php

namespace App\Http\Controllers\Api\Organization;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Program;
use App\Services\AuditLogger;
use App\Services\Organization\ProgramCatalogue;
use App\Support\Access\Reach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Academic programmes (API reference §5: `/programs`).
 *
 * A programme belongs to a department and says what its degree takes: the
 * hours, how many semesters it normally lasts and the most a student may
 * stay, and the hours at which each year of study begins. Students are
 * enrolled in one, which is where their progress is measured from.
 *
 * Every list and every change stays within what the person's permission
 * reaches: a dean sees their faculty's programmes, a head their department's.
 */
class ProgramController extends Controller
{
    public function __construct(private readonly ProgramCatalogue $catalogue) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $needle = trim((string) $request->input('q', ''));

        $reached = Reach::departmentIds($user, 'programs.view');

        return response()->json($this->catalogue->rows(fn (Builder $query) => $query
            ->when($reached !== null, fn (Builder $q) => $q->whereIn('department_id', $reached))
            ->when($request->filled('department_id'), fn (Builder $q) => $q->where('department_id', $request->input('department_id')))
            ->when($request->filled('faculty_id'), fn (Builder $q) => $q->whereHas(
                'department', fn (Builder $d) => $d->where('faculty_id', $request->input('faculty_id')),
            ))
            ->when($request->filled('degree_level'), fn (Builder $q) => $q->where('degree_level', $request->input('degree_level')))
            ->when($request->has('active'), fn (Builder $q) => $q->where('is_active', $request->boolean('active')))
            ->when($needle !== '', fn (Builder $q) => $q->where(function (Builder $inner) use ($needle) {
                foreach (['code', 'name_ar', 'name_en'] as $column) {
                    $inner->orWhere($column, 'like', '%'.addcslashes($needle, '%_\\').'%');
                }
            }))));
    }

    /** `GET /programs/register`: the programmes' page in one answer. */
    public function register(Request $request): JsonResponse
    {
        return response()->json($this->catalogue->register($request->user()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $program = Program::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'programs.view', $program->department_id);

        return response()->json($this->catalogue->one($program->id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        Reach::assertCovers($request->user(), 'programs.create', $data['department_id']);

        $program = Program::query()->create($data);
        AuditLogger::log($request->user(), 'programs.create', Program::class, $program->id, $data, $request);

        return response()->json($this->catalogue->one($program->id), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $program = Program::query()->withCount('students')->findOrFail($id);
        $user = $request->user();
        Reach::assertCovers($user, 'programs.update', $program->department_id);

        $data = $this->validated($request, $program);

        // A programme moves to another department only while nobody is in it:
        // its students belong to the department it is under.
        if (array_key_exists('department_id', $data) && $data['department_id'] !== $program->department_id) {
            Reach::assertCovers($user, 'programs.update', $data['department_id']);
            if ($program->students_count > 0) {
                throw BusinessRuleException::of('ORG_PROGRAM_HAS_STUDENTS', 422, details: [
                    'students_count' => (int) $program->students_count,
                ]);
            }
        }

        $before = $program->only(array_keys($data));
        $program->fill($data)->save();

        $changed = array_filter($data, fn ($value, $field) => ($before[$field] ?? null) != $value, ARRAY_FILTER_USE_BOTH);
        AuditLogger::record(
            action: 'programs.update',
            user: $user,
            entity: Program::class,
            entityId: $program->id,
            payload: [
                'code' => $program->code,
                'name_ar' => $program->name_ar,
                'name_en' => $program->name_en,
                'fields' => array_keys($changed),
            ],
            request: $request,
            before: array_intersect_key($before, $changed),
            after: $changed,
        );

        return response()->json($this->catalogue->one($program->id));
    }

    /**
     * A programme goes only once nobody is enrolled in it. Closing it (is_active
     * false) is the way to stop new students joining while the present ones
     * finish.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $program = Program::query()->withCount(['students', 'studyPlans'])->findOrFail($id);
        Reach::assertCovers($request->user(), 'programs.delete', $program->department_id);

        if ($program->students_count > 0 || $program->study_plans_count > 0) {
            throw BusinessRuleException::of('ORG_HAS_DEPENDENTS', 422, details: [
                'students_count' => (int) $program->students_count,
                'study_plans_count' => (int) $program->study_plans_count,
            ]);
        }

        $program->delete();
        AuditLogger::log($request->user(), 'programs.delete', Program::class, $id, [
            'code' => $program->code,
            'name_ar' => $program->name_ar,
            'name_en' => $program->name_en,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Program $program): array
    {
        // Codes are compared as capitals, so "bsc-se" and "BSC-SE" are one code.
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('code')))]);
        }

        $sometimes = $program ? ['sometimes'] : [];
        $data = $request->validate([
            'department_id' => [...$sometimes, 'required', 'uuid', Rule::exists('departments', 'id')],
            // Left out when creating, it is made from the degree and the department.
            'code' => [...($program ? ['sometimes', 'required'] : ['nullable']), 'string', 'min:2', 'max:20',
                'regex:'.Program::CODE_PATTERN, Rule::unique('programs', 'code')->ignore($program?->id)],
            'name_ar' => [...$sometimes, 'required', 'string', 'max:200'],
            'name_en' => [...$sometimes, 'required', 'string', 'max:200'],
            'degree_level' => [...$sometimes, 'required', Rule::in(Program::DEGREE_LEVELS)],
            'total_credit_hours' => [...$sometimes, 'required', 'integer', 'min:1', 'max:'.Program::MAX_HOURS],
            'duration_semesters' => [...$sometimes, 'required', 'integer', 'min:1', 'max:'.Program::MAX_SEMESTERS],
            'max_duration_semesters' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Program::MAX_SEMESTERS],
            'level_thresholds' => ['sometimes', 'nullable', 'array', 'max:'.Program::MAX_LEVELS],
            'level_thresholds.*' => ['integer', 'min:0', 'max:'.Program::MAX_HOURS],
            'is_active' => ['sometimes', 'boolean'],
            // Empty: the default scheme.
            'grading_scheme_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('grading_schemes', 'id')],
        ]);

        $hours = (int) ($data['total_credit_hours'] ?? $program?->total_credit_hours);
        $semesters = (int) ($data['duration_semesters'] ?? $program?->duration_semesters);

        if (! $program) {
            $department = Department::query()->findOrFail($data['department_id']);
            if (empty($data['code'])) {
                $data['code'] = Program::suggestCode($data['degree_level'], (string) $department->code);
            }
            // Half as long again as the plan, and years spread evenly, unless said otherwise.
            $data['max_duration_semesters'] ??= min(Program::MAX_SEMESTERS, (int) ceil($semesters * 1.5));
            $data['level_thresholds'] ??= Program::evenThresholds($hours, (int) ceil($semesters / 2));
        } else {
            if (array_key_exists('max_duration_semesters', $data) && $data['max_duration_semesters'] === null) {
                unset($data['max_duration_semesters']);
            }
            if (array_key_exists('level_thresholds', $data) && $data['level_thresholds'] === null) {
                unset($data['level_thresholds']);
            }
        }

        $longest = (int) ($data['max_duration_semesters'] ?? $program?->max_duration_semesters);
        if ($longest < $semesters) {
            throw ValidationException::withMessages([
                'max_duration_semesters' => ['The longest stay cannot be shorter than the programme itself.'],
            ]);
        }

        $thresholds = array_map('intval', $data['level_thresholds'] ?? $program?->level_thresholds ?? []);
        if (($problem = Program::thresholdsProblem($thresholds, $hours)) !== null) {
            throw ValidationException::withMessages(['level_thresholds' => [$problem]]);
        }
        if (array_key_exists('level_thresholds', $data)) {
            $data['level_thresholds'] = $thresholds;
        }

        return $data;
    }
}

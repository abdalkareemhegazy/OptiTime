<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\StudyPlan;
use App\Services\AuditLogger;
use App\Services\Curriculum\StudyPlanDrawing;
use App\Services\Curriculum\StudyPlanReader;
use App\Services\Curriculum\StudyPlans;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Study plans (API reference: `/study-plans`, `/study-plans/{id}/clone`,
 * `/activate`, groups and courses).
 *
 * The list and a plan are each read in one answer (`StudyPlanReader`), and
 * whatever changes a plan answers with its page. A draft's groups and courses
 * are saved whole through `PUT /study-plans/{id}/content`, which stands for
 * the plan's separate group and course endpoints, with what was drawn with
 * them (`StudyPlanDrawing`).
 */
class StudyPlanController extends Controller
{
    public function __construct(
        private readonly StudyPlans $plans,
        private readonly StudyPlanReader $reader,
    ) {}

    /** The plans' page: the programmes in reach and all their plans. */
    public function index(Request $request): JsonResponse
    {
        return response()->json($this->reader->register($request->user()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->page($request, $this->find($request, $id, 'study_plans.view'));
    }

    /** What a draft is drawn from: every course of the university, and every line between them. */
    public function drawing(Request $request, string $id): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.update');
        $this->plans->assertDraft($plan);

        return response()->json($this->reader->drawing($request->user(), $plan));
    }

    /** A new draft for a programme, empty or with the usual groups. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $program = Program::query()->findOrFail($data['program_id']);
        Reach::assertCovers($request->user(), 'study_plans.create', (string) $program->department_id);

        $plan = DB::transaction(function () use ($data, $program, $request) {
            $plan = StudyPlan::query()->create([
                'program_id' => $program->id,
                'code' => $data['code'],
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'effective_from_year' => $data['effective_from_year'],
                'total_credit_hours' => $data['total_credit_hours'] ?? (int) $program->total_credit_hours,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
            ]);
            if (($data['template'] ?? 'standard') === 'standard') {
                $this->plans->addStandardGroups($plan);
            }
            AuditLogger::log($request->user(), 'study_plans.create', StudyPlan::class, $plan->id, ['code' => $plan->code], $request);

            return $plan;
        });

        return $this->page($request, $plan, 201);
    }

    /** The header. A plan that is no longer a draft keeps everything but its names and notes. */
    public function update(Request $request, string $id): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.update');
        $data = $this->validated($request, $plan);
        $fixed = array_diff(array_keys($data), ['name_ar', 'name_en', 'notes']);
        if ($plan->status !== 'draft' && $fixed !== []) {
            $this->plans->assertDraft($plan);
        }

        $before = $plan->only(['code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours', 'notes']);
        $plan->fill(array_intersect_key($data, $before))->save();
        AuditLogger::record(
            action: 'study_plans.update',
            user: $request->user(),
            entity: StudyPlan::class,
            entityId: (string) $plan->id,
            payload: ['code' => (string) $plan->code],
            request: $request,
            before: $before,
            after: $plan->only(array_keys($before)),
        );

        return $this->page($request, $plan);
    }

    /** A draft's groups and courses, whole, with what was drawn with them. */
    public function updateContent(Request $request, string $id, StudyPlanDrawing $drawing): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.update');
        $drawing->save($request, $plan);

        return $this->page($request, $plan);
    }

    /** A new version: a draft copy of the plan, under a new code. */
    public function clone(Request $request, string $id): JsonResponse
    {
        $from = $this->find($request, $id, 'study_plans.create');
        $this->normalised($request);
        $data = $request->validate([
            'code' => ['required', ...$this->codeRules(null)],
            'name_ar' => ['sometimes', 'string', 'max:200'],
            'name_en' => ['sometimes', 'string', 'max:200'],
            'effective_from_year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'total_credit_hours' => ['sometimes', 'integer', 'min:1', 'max:'.StudyPlans::MAX_TOTAL_HOURS],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $plan = $this->plans->clone($from, $data);
        AuditLogger::log($request->user(), 'study_plans.clone', StudyPlan::class, $plan->id, [
            'code' => (string) $plan->code,
            'from' => (string) $from->code,
        ], $request);

        return $this->page($request, $plan, 201);
    }

    /** Approves a draft; the plan active for the same programme and year is retired. */
    public function activate(Request $request, string $id): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.activate');
        $replaced = $this->plans->activate($plan, $request->user());
        AuditLogger::log($request->user(), 'study_plans.activate', StudyPlan::class, $plan->id, [
            'code' => (string) $plan->code,
            'replaced' => $replaced?->code,
        ], $request);

        return $this->page($request, $plan, also: ['replaced' => $replaced?->only(['id', 'code'])]);
    }

    /** Retires an active plan without a successor. */
    public function archive(Request $request, string $id): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.activate');
        if ($plan->status !== 'active') {
            throw BusinessRuleException::of('CUR_PLAN_NOT_ACTIVE', 409, details: ['status' => (string) $plan->status]);
        }
        $plan->forceFill(['status' => 'archived'])->save();
        AuditLogger::log($request->user(), 'study_plans.archive', StudyPlan::class, $plan->id, ['code' => (string) $plan->code], $request);

        return $this->page($request, $plan);
    }

    /** Only a draft goes: a plan that was ever active is kept, archived. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $plan = $this->find($request, $id, 'study_plans.delete');
        $this->plans->assertDraft($plan);
        $plan->delete();
        AuditLogger::log($request->user(), 'study_plans.delete', StudyPlan::class, $id, ['code' => (string) $plan->code], $request);

        return response()->json(['deleted' => true]);
    }

    private function find(Request $request, string $id, string $permission): StudyPlan
    {
        $plan = StudyPlan::query()->with(StudyPlans::PROGRAM)->findOrFail($id);
        Reach::assertCovers($request->user(), $permission, (string) $plan->program?->department_id);

        return $plan;
    }

    /**
     * The plan's page as it now stands.
     *
     * @param  array<string, mixed>  $also
     */
    private function page(Request $request, StudyPlan $plan, int $status = 200, array $also = []): JsonResponse
    {
        return response()->json($this->reader->page($request->user(), $plan->fresh()) + $also, $status);
    }

    /** A code is kept in capitals, without spaces. */
    private function normalised(Request $request): void
    {
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('code')))]);
        }
    }

    /** @return list<mixed> */
    private function codeRules(?StudyPlan $plan): array
    {
        return ['string', 'max:30', 'regex:/^[A-Z0-9._\-]+$/', Rule::unique('study_plans', 'code')->ignore($plan?->id)];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StudyPlan $plan): array
    {
        $this->normalised($request);
        $sometimes = $plan ? ['sometimes'] : ['required'];

        return $request->validate([
            'program_id' => $plan ? ['prohibited'] : ['required', 'uuid', 'exists:programs,id'],
            'code' => [...$sometimes, ...$this->codeRules($plan)],
            'name_ar' => [...$sometimes, 'string', 'max:200'],
            'name_en' => [...$sometimes, 'string', 'max:200'],
            'effective_from_year' => [...$sometimes, 'integer', 'min:2000', 'max:2100'],
            'total_credit_hours' => ['sometimes', 'integer', 'min:1', 'max:'.StudyPlans::MAX_TOTAL_HOURS],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'template' => $plan ? ['prohibited'] : ['sometimes', Rule::in(['empty', 'standard'])],
        ]);
    }
}

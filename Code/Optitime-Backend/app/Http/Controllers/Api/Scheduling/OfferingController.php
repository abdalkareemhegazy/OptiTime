<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Services\Scheduling\OfferingDemand;
use App\Services\Scheduling\TermOfferings;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A term's offerings and the demand behind them (Phase 6, step 3; plan:
 * `/offerings`).
 *
 * Reading needs `offerings.view` (the coordinator and academic affairs for
 * every faculty, a dean for theirs, a head for their department); estimating,
 * adding, adjusting, cancelling and restoring `offerings.manage`; confirming
 * and reopening `offerings.confirm`. Each works on the courses its reach
 * covers.
 */
class OfferingController extends Controller
{
    public function __construct(private readonly TermOfferings $offerings) {}

    /** The term's offerings, with what the person may do. */
    public function index(Request $request): JsonResponse
    {
        $term = $this->term($request->query('semester_id'));
        if ($term === null) {
            return response()->json([
                'term' => null,
                'terms' => [],
                'can' => ['manage' => false, 'confirm' => false],
                'offerings' => [],
                'counts' => [],
                'totals' => [],
                'defaults' => null,
            ]);
        }

        return response()->json($this->offerings->overview($term, $request->user()));
    }

    /** One offering, with the cohorts behind its estimate and the course's last runs. */
    public function show(Request $request, string $id): JsonResponse
    {
        $offering = $this->find($id);
        Reach::assertCovers($request->user(), 'offerings.view', $this->department($offering));

        return response()->json(['offering' => $this->offerings->present($offering)]);
    }

    /** The courses that can still be offered in the term, for the add box. */
    public function courses(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $term = Semester::query()->findOrFail($data['semester_id']);

        return response()->json(['courses' => $this->offerings->courseOptions($term, $request->user(), (string) ($data['q'] ?? ''))]);
    }

    /** The estimate, previewed; with `apply`, written. */
    public function forecast(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'repeat_percent' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'theory_capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.OfferingDemand::MAX_CAPACITY],
            'lab_capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.OfferingDemand::MAX_CAPACITY],
            'apply' => ['sometimes', 'boolean'],
            'skip' => ['sometimes', 'array', 'max:5000'],
            'skip.*' => ['uuid'],
        ]);
        $term = Semester::query()->findOrFail($data['semester_id']);
        $apply = (bool) ($data['apply'] ?? false);
        $options = array_intersect_key($data, array_flip(['repeat_percent', 'theory_capacity', 'lab_capacity']));

        $result = $this->offerings->forecast($term, $options, $apply, $request->user(), $data['skip'] ?? []);
        if ($apply && $result['written']['added'] + $result['written']['updated'] > 0) {
            AuditLogger::log($request->user(), 'course_offering.forecast', CourseOffering::class, (string) $term->id, [
                'semester_id' => (string) $term->id,
                'code' => $term->code,
                'options' => $options,
                'added' => $result['written']['added'],
                'updated' => $result['written']['updated'],
                'skipped' => count($data['skip'] ?? []),
            ], $request);
        }

        return response()->json($result);
    }

    /** A course offered by hand, or a cancelled one offered again with a new estimate. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'course_id' => ['required', 'uuid', 'exists:courses,id'],
        ]);
        $term = Semester::query()->findOrFail($data['semester_id']);
        $offering = $this->offerings->add($term, $data['course_id'], $request->user());
        AuditLogger::log($request->user(), 'course_offering.create', CourseOffering::class, (string) $offering->id, [
            'semester_id' => (string) $term->id,
            'course_id' => $data['course_id'],
            'code' => $offering->course?->code,
            'expected_students' => $offering->expected_students,
        ], $request);

        return response()->json(['offering' => $this->offerings->present($this->find((string) $offering->id))], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'expected_students' => ['sometimes', 'integer', 'min:0', 'max:'.TermOfferings::MAX_STUDENTS],
            'planned_theory_sections' => ['sometimes', 'integer', 'min:0', 'max:'.TermOfferings::MAX_SECTIONS],
            'planned_lab_sections' => ['sometimes', 'integer', 'min:0', 'max:'.TermOfferings::MAX_SECTIONS],
            'notes' => ['sometimes', 'nullable', 'string', 'max:'.TermOfferings::MAX_NOTES],
        ]);
        $offering = $this->find($id);
        $before = $this->figures($offering);
        $this->offerings->adjust($offering, $data, $request->user());
        AuditLogger::record(
            action: 'course_offering.update',
            user: $request->user(),
            entity: CourseOffering::class,
            entityId: (string) $offering->id,
            payload: ['code' => $offering->course?->code, 'semester_id' => (string) $offering->semester_id],
            request: $request,
            before: $before,
            after: $this->figures($offering),
        );

        return response()->json(['offering' => $this->offerings->present($this->find($id))]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return $this->step($request, $id, 'cancel');
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        return $this->step($request, $id, 'restore');
    }

    public function reopen(Request $request, string $id): JsonResponse
    {
        return $this->step($request, $id, 'reopen');
    }

    /** Academic affairs confirms the drafts named, or every draft it reaches. */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'ids' => ['sometimes', 'nullable', 'array', 'max:5000'],
            'ids.*' => ['uuid'],
        ]);
        $term = Semester::query()->findOrFail($data['semester_id']);
        $confirmed = $this->offerings->confirm($term, $data['ids'] ?? null, $request->user());
        if ($confirmed > 0) {
            AuditLogger::log($request->user(), 'course_offering.confirm', CourseOffering::class, (string) $term->id, [
                'semester_id' => (string) $term->id,
                'code' => $term->code,
                'confirmed' => $confirmed,
            ], $request);
        }

        return response()->json(['confirmed' => $confirmed]);
    }

    /* ---- Inner workings ------------------------------------------------------------------ */

    /** The term asked for, or the one the page opens on. */
    private function term(mixed $id): ?Semester
    {
        if (is_string($id) && $id !== '') {
            return Semester::query()->findOrFail($id);
        }

        return TermOfferings::target();
    }

    private function find(string $id): CourseOffering
    {
        return CourseOffering::query()
            ->with(['course.department:id,code,name_ar,name_en,faculty_id', 'confirmer:id,full_name,name_en', 'semester'])
            ->findOrFail($id);
    }

    private function department(CourseOffering $offering): ?string
    {
        return $offering->course?->department_id ? (string) $offering->course->department_id : null;
    }

    /** @return array<string, mixed> */
    private function figures(CourseOffering $offering): array
    {
        return [
            'status' => $offering->status,
            'expected_students' => $offering->expected_students,
            'planned_theory_sections' => $offering->planned_theory_sections,
            'planned_lab_sections' => $offering->planned_lab_sections,
            'adjusted' => (bool) $offering->adjusted,
            'notes' => $offering->notes,
        ];
    }

    /** Cancelling, restoring or reopening one offering, written to the trail. */
    private function step(Request $request, string $id, string $verb): JsonResponse
    {
        $offering = $this->find($id);
        $before = $offering->status;
        $this->offerings->{$verb}($offering, $request->user());
        AuditLogger::log($request->user(), 'course_offering.'.$verb, CourseOffering::class, (string) $offering->id, [
            'code' => $offering->course?->code,
            'semester_id' => (string) $offering->semester_id,
            'from' => $before,
            'to' => $offering->status,
        ], $request);

        return response()->json(['offering' => $this->offerings->present($this->find($id))]);
    }
}

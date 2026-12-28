<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\CourseSectionInstructor;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Services\Scheduling\SectionsView;
use App\Services\Scheduling\TermOfferings;
use App\Services\Scheduling\TermSections;
use App\Services\SectionMeetingPlanner;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A term's sections (Phase 6, step 4; plan: `SectionController`).
 *
 * Reading needs `sections.view` (the coordinator, academic affairs and the
 * administrator for everyone, a dean for their faculty, a head for their
 * department); making sections `sections.create`; changing them, their
 * teachers, cancelling and restoring `sections.update`; deleting
 * `sections.delete`. Each works on the courses its reach covers.
 */
class SectionController extends Controller
{
    public function __construct(private readonly TermSections $sections, private readonly SectionsView $view) {}

    /** The term's sections, its offerings with their sections against those planned, and what the person may do. */
    public function index(Request $request): JsonResponse
    {
        $asked = $request->query('semester_id');
        $term = is_string($asked) && $asked !== '' ? Semester::query()->findOrFail($asked) : TermOfferings::target();
        if ($term === null) {
            return response()->json([
                'term' => null,
                'terms' => [],
                'can' => ['create' => false, 'update' => false, 'delete' => false],
                'sections' => [],
                'courses' => [],
                'names' => (object) [],
                'counts' => (object) [],
            ]);
        }

        return response()->json($this->view->overview($term, $request->user()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $section = $this->find($id);
        Reach::assertCovers($request->user(), 'sections.view', $this->department($section));

        return response()->json(['section' => $this->view->show($section)]);
    }

    /** The teachers who could be put on the section, the qualified first. */
    public function teacherOptions(Request $request, string $id): JsonResponse
    {
        $section = $this->find($id);
        Reach::assertCovers($request->user(), 'sections.update', $this->department($section));
        $query = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100']])['q'] ?? '';

        return response()->json(['teachers' => $this->view->teacherOptions($section, (string) $query)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'course_offering_id' => ['required', 'uuid'],
            ...$this->fieldRules(),
        ]);
        $offering = CourseOffering::query()->findOrFail($data['course_offering_id']);
        $section = $this->sections->create($offering, $data, $request->user());
        AuditLogger::log($request->user(), 'sections.create', CourseSection::class, (string) $section->id, $this->summary($section), $request);

        return response()->json(['section' => $this->view->show($this->find((string) $section->id))], 201);
    }

    /** The sections each offering planned and does not have yet. */
    public function plan(Request $request): JsonResponse
    {
        [$term, $ids] = $this->batch($request);
        $result = $this->sections->createPlanned($term, $request->user(), $ids);
        if ($result['sections'] > 0) {
            AuditLogger::log($request->user(), 'sections.plan', CourseSection::class, (string) $term->id, ['code' => $term->code] + $result, $request);
        }

        return response()->json($result);
    }

    /** Each offering with no section yet takes the course's sections from the last term that had them. */
    public function copy(Request $request): JsonResponse
    {
        [$term, $ids] = $this->batch($request);
        $result = $this->sections->copyFromLastTerm($term, $request->user(), $ids);
        if ($result['sections'] > 0) {
            AuditLogger::log($request->user(), 'sections.copy', CourseSection::class, (string) $term->id, ['code' => $term->code] + $result, $request);
        }

        return response()->json($result);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate($this->fieldRules());
        $section = $this->find($id);
        $before = $this->summary($section);
        $result = $this->sections->update($section, $data, $request->user());
        AuditLogger::record(
            action: 'sections.update',
            user: $request->user(),
            entity: CourseSection::class,
            entityId: (string) $section->id,
            payload: ['code' => $section->course?->code, 'removed_draft_sessions' => $result['removed']],
            request: $request,
            before: $before,
            after: $this->summary($result['section']),
        );

        return response()->json([
            'section' => $this->view->show($this->find($id)),
            'removed_draft_sessions' => $result['removed'],
        ]);
    }

    public function setTeachers(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'teachers' => ['present', 'array', 'max:10'],
            'teachers.*.instructor_id' => ['required', 'uuid'],
            'teachers.*.role' => ['required', Rule::in(CourseSectionInstructor::ROLES)],
            'teachers.*.load_share' => ['sometimes', 'numeric', 'min:'.TermSections::MIN_SHARE, 'max:1'],
        ]);
        $section = $this->find($id);
        $before = $section->sectionInstructors->map(fn ($a) => ['instructor_id' => (string) $a->instructor_id, 'role' => $a->role, 'load_share' => (float) $a->load_share])->values()->all();
        $result = $this->sections->setTeachers($section, $data['teachers'], $request->user());
        AuditLogger::record(
            action: 'sections.teachers',
            user: $request->user(),
            entity: CourseSection::class,
            entityId: (string) $section->id,
            payload: ['code' => $section->course?->code, 'section_number' => $section->section_number] + $result,
            request: $request,
            before: ['teachers' => $before],
            after: ['teachers' => $data['teachers']],
        );

        return response()->json(['section' => $this->view->show($this->find($id))] + $result);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:'.TermSections::MAX_REASON]]);
        $section = $this->find($id);
        $removed = $this->sections->cancel($section, $data['reason'], $request->user());
        AuditLogger::log($request->user(), 'sections.cancel', CourseSection::class, (string) $section->id, $this->summary($section) + ['reason' => $data['reason'], 'removed_draft_sessions' => $removed], $request);

        return response()->json(['section' => $this->view->show($this->find($id)), 'removed_draft_sessions' => $removed]);
    }

    public function restore(Request $request, string $id): JsonResponse
    {
        $section = $this->find($id);
        $this->sections->restore($section, $request->user());
        AuditLogger::log($request->user(), 'sections.restore', CourseSection::class, (string) $section->id, $this->summary($section), $request);

        return response()->json(['section' => $this->view->show($this->find($id))]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $section = $this->find($id);
        $summary = $this->summary($section);
        $removed = $this->sections->delete($section, $request->user());
        AuditLogger::log($request->user(), 'sections.delete', CourseSection::class, $id, $summary + ['removed_draft_sessions' => $removed], $request);

        return response()->json(['deleted' => true, 'removed_draft_sessions' => $removed]);
    }

    /* ---- Inner workings ------------------------------------------------------------------------ */

    /** @return array<string, list<mixed>> */
    private function fieldRules(): array
    {
        return [
            'component' => ['sometimes', Rule::in(CourseSection::COMPONENTS)],
            'section_number' => ['sometimes', 'nullable', 'string', 'max:5', 'regex:/^[A-Za-z0-9]+$/'],
            'section_name' => ['sometimes', 'string', 'min:1', 'max:120'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:'.CourseSection::MAX_CAPACITY],
            'parent_section_id' => ['sometimes', 'nullable', 'uuid'],
            'delivery_mode' => ['sometimes', Rule::in(CourseSection::DELIVERY_MODES)],
            'language' => ['sometimes', Rule::in(CourseSection::LANGUAGES)],
            'restrictions' => ['sometimes', 'nullable', 'array'],
            'restrictions.programs' => ['sometimes', 'array', 'max:50'],
            'restrictions.programs.*' => ['uuid'],
            'restrictions.levels' => ['sometimes', 'array', 'max:'.Course::MAX_LEVEL],
            'restrictions.levels.*' => ['integer', 'min:1', 'max:'.Course::MAX_LEVEL],
            'restrictions.gender' => ['sometimes', 'nullable', Rule::in(CourseSection::GENDERS)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:'.TermSections::MAX_NOTES],
            'meetings_per_week' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.SectionMeetingPlanner::MAX_MEETINGS_PER_WEEK],
            'meeting_minutes' => ['sometimes', 'nullable', 'integer', 'min:15', 'max:'.SectionMeetingPlanner::MAX_MEETING_MINUTES],
            // Set by hand among these; cancelling and restoring have their own endpoints.
            'status' => ['sometimes', Rule::in(CourseSection::SETTABLE_STATUSES)],
        ];
    }

    /** @return array{0: Semester, 1: list<string>|null} */
    private function batch(Request $request): array
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid'],
            'offering_ids' => ['sometimes', 'nullable', 'array', 'max:2000'],
            'offering_ids.*' => ['uuid'],
        ]);

        return [Semester::query()->findOrFail($data['semester_id']), $data['offering_ids'] ?? null];
    }

    private function find(string $id): CourseSection
    {
        return CourseSection::query()
            ->with(['course.department', 'semester', 'offering', 'parent', 'sectionInstructors.instructor.user'])
            ->findOrFail($id);
    }

    private function department(CourseSection $section): ?string
    {
        return $section->course?->department_id ? (string) $section->course->department_id : null;
    }

    /** @return array<string, mixed> */
    private function summary(CourseSection $section): array
    {
        return [
            'code' => $section->course?->code,
            'section_number' => $section->section_number,
            'section_name' => $section->section_name,
            'component' => $section->component,
            'capacity' => (int) $section->capacity,
            'status' => $section->status,
            'delivery_mode' => $section->delivery_mode,
            'parent_section_id' => $section->parent_section_id,
        ];
    }
}

<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseConstraint;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Models\Semester;
use App\Services\AuditLogger;
use App\Services\CourseStructureService;
use App\Services\Curriculum\CourseCatalogue;
use App\Services\Curriculum\CourseEquivalencies;
use App\Services\Curriculum\CourseRegister;
use App\Services\Curriculum\CourseRequirements;
use App\Services\Exams\AssessmentComponents;
use App\Services\SectionMeetingPlanner;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Courses, saved whole: the course, who may take it, and its sections with their
 * teachers, in one request and one transaction. The page used to send a chain
 * of separate requests, so a failure halfway left a half-saved course.
 *
 * A course also carries what it is (Phase 4, step 2): the credit hours a
 * student earns, apart from the weekly hours it is taught; its category, which
 * decides the kinds of section it may have; the year it is meant for; its
 * descriptions; whether it is letter-graded or pass/fail; whether it may be
 * repeated; and whether it is still in use. An archived course keeps its
 * history and cannot be offered.
 */
class AdminCourseController extends Controller
{
    /** Matches faculties.studying_level and the students' year levels. */
    private const MAX_YEAR_LEVEL = 10;

    /** Matches the largest room the rooms page accepts. */
    private const MAX_SECTION_CAPACITY = 5000;

    private const MAX_SECTIONS = 40;

    public function __construct(
        private CourseStructureService $structure,
        private CourseCatalogue $catalogue,
        private CourseRequirements $requirements,
        private CourseEquivalencies $equivalencies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // A dean or head sees their own faculty's or department's courses.
        return response()->json($this->catalogue->whole(Reach::departmentIds($request->user(), 'courses.view'), $this->term($request)));
    }

    /** All the courses page shows, in one answer, for the running term. */
    public function register(Request $request, CourseRegister $register): JsonResponse
    {
        return response()->json($register->read($request->user(), Semester::query()->where('is_active', true)->first()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.view', (string) $course->department_id);

        return response()->json($this->catalogue->one($id, $this->term($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateCourse($request, null);
        Reach::assertCovers($request->user(), 'courses.create', isset($data['department_id']) ? (string) $data['department_id'] : null);

        $course = DB::transaction(function () use ($data, $request) {
            $core = $this->coreFields($data);
            // Older clients and imports send weekly hours only: the credit starts equal.
            $core['credit_hours'] ??= $core['required_hours'] ?? null;
            $core['category'] ??= $this->categoryOf(array_column($data['sections'] ?? [], 'section_type'));
            $course = Course::query()->create($core + ['has_lab_component' => false]);
            $this->syncExtras($course, $data);
            if (array_key_exists('sections', $data)) {
                $this->structure->syncSections($course, $data['sections'], $this->term($request));
            }
            $this->deriveLabFlag($course);

            AuditLogger::log($request->user(), 'courses.create', Course::class, $course->id, [
                'code' => $course->code,
                'sections' => count($data['sections'] ?? []),
            ], $request);

            return $course;
        });

        return response()->json($this->catalogue->one($course->id, $this->term($request)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $term = $this->term($request);
        $course = Course::query()->with(['sections' => fn ($sections) => $sections->inTerm($term)])->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);
        $data = $this->validateCourse($request, $course);
        if (isset($data['department_id']) && (string) $data['department_id'] !== (string) $course->department_id) {
            Reach::assertCovers($request->user(), 'courses.update', (string) $data['department_id']);
        }

        $modeBefore = (string) $course->grading_mode;
        $removed = DB::transaction(function () use ($course, $data, $request, $term) {
            $core = $this->coreFields($data);
            if ($core !== []) {
                $course->update($core);
            }
            $requirementsBefore = isset($data['_requirements']) ? $this->requirements->summary($course) : null;
            $equivalenciesBefore = isset($data['_equivalencies']) ? $this->equivalencies->summary((string) $course->id) : null;
            $this->syncExtras($course, $data);
            if ($equivalenciesBefore !== null) {
                $equivalenciesAfter = $this->equivalencies->summary((string) $course->id);
                if ($equivalenciesAfter !== $equivalenciesBefore) {
                    AuditLogger::record(
                        action: 'courses.equivalencies',
                        user: $request->user(),
                        entity: Course::class,
                        entityId: (string) $course->id,
                        payload: ['code' => (string) $course->code],
                        request: $request,
                        before: ['equivalencies' => $equivalenciesBefore],
                        after: ['equivalencies' => $equivalenciesAfter],
                    );
                }
            }
            // Requirements changed from the course panel are recorded as on their own screen.
            if ($requirementsBefore !== null) {
                $requirementsAfter = $this->requirements->summary($course);
                if ($requirementsAfter !== $requirementsBefore) {
                    AuditLogger::record(
                        action: 'courses.requirements',
                        user: $request->user(),
                        entity: Course::class,
                        entityId: (string) $course->id,
                        payload: ['code' => (string) $course->code],
                        request: $request,
                        before: $requirementsBefore,
                        after: $requirementsAfter,
                    );
                }
            }
            $removed = array_key_exists('sections', $data)
                ? $this->structure->syncSections($course, $data['sections'], $term)
                : 0;
            $this->deriveLabFlag($course);

            AuditLogger::log($request->user(), 'courses.update', Course::class, $course->id, [
                'fields' => array_values(array_diff(array_keys($data), ['_requirements', '_equivalencies'])),
                'removed_draft_sessions' => $removed,
            ], $request);

            return $removed;
        });

        // Letters or P/NP: the grades still open are given again in the new mode.
        if (isset($data['grading_mode']) && $data['grading_mode'] !== $modeBefore) {
            app(AssessmentComponents::class)->relabelCourse((string) $course->id);
        }

        // Lectures that went with a removed teacher or section, from draft timetables only.
        return response()->json($this->catalogue->one($id, $term) + ['removed_draft_sessions' => $removed]);
    }

    /**
     * Puts a course out of use: it keeps its sections, lectures, marks and
     * place in other courses' prerequisites, and can no longer be offered.
     *
     * Refused while it is offered in a term that is not closed, since that
     * term's timetable and marks still count on it.
     */
    public function archive(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);

        $open = CourseOffering::query()
            ->where('course_id', $course->id)
            ->where('is_active', true)
            ->whereHas('semester', fn ($q) => $q->where('status', '!=', 'closed'))
            ->with('semester')
            ->get();
        if ($open->isNotEmpty()) {
            throw BusinessRuleException::of('CUR_COURSE_OFFERED', 409, details: [
                'semesters' => $open->map(fn (CourseOffering $o) => [
                    'id' => (string) $o->semester_id,
                    'name_ar' => (string) $o->semester?->name_ar,
                    'name_en' => (string) $o->semester?->name_en,
                ])->values()->all(),
            ]);
        }

        if ($course->is_active) {
            $course->forceFill(['is_active' => false])->save();
            AuditLogger::log($request->user(), 'courses.archive', Course::class, $course->id, ['code' => $course->code], $request);
        }

        return response()->json($this->catalogue->one($id, $this->term($request)));
    }

    /** Back in use, to be offered again. */
    public function restore(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);

        if (! $course->is_active) {
            $course->forceFill(['is_active' => true])->save();
            AuditLogger::log($request->user(), 'courses.restore', Course::class, $course->id, ['code' => $course->code], $request);
        }

        return response()->json($this->catalogue->one($id, $this->term($request)));
    }

    /**
     * A course takes its sections, lectures and every student's marks with it,
     * and silently drops out of other courses' prerequisites. It is refused
     * while any of that is still worth keeping.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.delete', (string) $course->department_id);

        // Shared with the section and coordinator endpoints, so every way in refuses alike.
        $refusal = $this->structure->courseDeletionRefusal($course);
        if ($refusal !== null) {
            return response()->json($refusal, 422);
        }

        $sessions = $this->structure->sectionUsage(
            $course->sections()->pluck('id')->map(fn ($v) => (string) $v)->all()
        )['sessions'];

        $course->delete();
        AuditLogger::log($request->user(), 'courses.delete', Course::class, $id, [
            'code' => $course->code,
            'removed_draft_sessions' => $sessions,
        ], $request);

        return response()->json(['deleted' => true, 'removed_draft_sessions' => $sessions]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCourse(Request $request, ?Course $course): array
    {
        $creating = $course === null;
        $required = $creating ? 'required' : 'sometimes';

        // Codes are identifiers: "cs101" and "CS101" are the same course.
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }
        $departmentId = $request->input('department_id', $course?->department_id);

        $data = $request->validate([
            'department_id' => [$required, 'uuid', 'exists:departments,id'],
            'code' => [$required, 'string', 'max:50',
                Rule::unique('courses', 'code')
                    ->where(fn ($query) => $query->where('department_id', $departmentId))
                    ->ignore($course?->id)],
            'name_ar' => [$required, 'string', 'max:190'],
            'name_en' => [$required, 'string', 'max:190'],
            'required_hours' => [$required, 'integer', 'min:1', 'max:'.Course::MAX_HOURS],
            // What a student earns for it; 0 for a course that earns none.
            'credit_hours' => ['sometimes', 'integer', 'min:0', 'max:'.Course::MAX_CREDIT_HOURS],
            'category' => ['sometimes', Rule::in(Course::CATEGORIES)],
            'level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Course::MAX_LEVEL],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'grading_mode' => ['sometimes', Rule::in(Course::GRADING_MODES)],
            'is_repeatable' => ['sometimes', 'boolean'],
            // Zero is refused: the generator turns it into one lecture anyway.
            'room_consumed_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Course::MAX_HOURS],
            'lab_consumed_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Course::MAX_HOURS],
            // Accepted for older clients, but derived from the sections below.
            'has_lab_component' => ['sometimes', 'boolean'],
            'min_student_year_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_YEAR_LEVEL],
            'max_student_year_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_YEAR_LEVEL],
            // Requirements in groups (all groups needed, any one course of a
            // group): checked in CourseRequirements.
            'prerequisites' => ['sometimes', 'nullable', 'array'],
            'corequisites' => ['sometimes', 'nullable', 'array'],
            // Equivalent courses, each with how it counts: CourseEquivalencies.
            'equivalencies' => ['sometimes', 'nullable', 'array'],
            'sections' => ['sometimes', 'array', 'max:'.self::MAX_SECTIONS],
            'sections.*.id' => ['nullable', 'uuid'],
            'sections.*.section_name' => ['required', 'string', 'max:120'],
            'sections.*.section_type' => ['required', 'string', 'in:room,lab'],
            'sections.*.capacity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_SECTION_CAPACITY],
            // A section may say how its week is shaped: how many meetings, and
            // how long each is. Both empty = worked out from the weekly hours.
            'sections.*.meetings_per_week' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.SectionMeetingPlanner::MAX_MEETINGS_PER_WEEK],
            'sections.*.meeting_minutes' => ['sometimes', 'nullable', 'integer', 'min:15', 'max:'.SectionMeetingPlanner::MAX_MEETING_MINUTES],
            'sections.*.instructor_ids' => ['present', 'array'],
            'sections.*.instructor_ids.*' => ['uuid', 'distinct', 'exists:instructors,id'],
        ]);

        $errors = [];

        // Compared with what is stored, so a partial update cannot invert the range.
        $stored = $course?->courseConstraint;
        $min = array_key_exists('min_student_year_level', $data) ? $data['min_student_year_level'] : $stored?->min_student_year_level;
        $max = array_key_exists('max_student_year_level', $data) ? $data['max_student_year_level'] : $stored?->max_student_year_level;
        if ($min !== null && $max !== null && (int) $min > (int) $max) {
            $errors['max_student_year_level'][] = 'The highest year cannot be below the lowest year.';
        }

        // Equivalencies saved with the course: a course cannot be both required and equivalent.
        $pendingEquivalents = array_key_exists('equivalencies', $data)
            ? collect($data['equivalencies'] ?? [])->map(fn ($item) => is_array($item) ? (string) ($item['course_id'] ?? '') : '')->filter()->values()->all()
            : null;
        if ($errors === [] && (array_key_exists('prerequisites', $data) || array_key_exists('corequisites', $data))) {
            $data['_requirements'] = $this->requirements->resolve($course, array_intersect_key($data, array_flip(['prerequisites', 'corequisites'])), $pendingEquivalents);
        }
        if ($errors === [] && array_key_exists('equivalencies', $data)) {
            $requirementIds = isset($data['_requirements'])
                ? collect($data['_requirements'])->flatten(2)->pluck('course_id')->map(fn ($id) => (string) $id)->all()
                : null;
            $data['_equivalencies'] = $this->equivalencies->resolve($course, $data['equivalencies'] ?? [], $request->user(), $requirementIds);
        }

        // A theoretical course has classroom sections, a practical one lab
        // sections, a mixed one either. A category given has to fit; one not
        // given follows the sections (a section of the other kind makes the
        // course mixed, in CourseSection).
        if (array_key_exists('category', $data)) {
            $types = array_key_exists('sections', $data)
                ? array_column($data['sections'], 'section_type')
                : ($course ? $course->sections->pluck('section_type')->all() : []);
            if (array_diff(array_unique($types), Course::sectionTypesFor((string) $data['category'])) !== []) {
                $errors['category'][] = 'The category does not fit the sections: a theoretical course has classroom sections only, a practical one lab sections only.';
            }
        }

        if (array_key_exists('sections', $data)) {
            $owned = $course ? $course->sections->pluck('id')->map(fn ($v) => (string) $v)->all() : [];
            $names = [];
            foreach ($data['sections'] as $index => $section) {
                $name = mb_strtolower(trim((string) $section['section_name']));
                if (isset($names[$name])) {
                    $errors["sections.$index.section_name"][] = 'Two sections of a course cannot share a name.';
                }
                $names[$name] = true;

                if (! empty($section['id']) && ! in_array((string) $section['id'], $owned, true)) {
                    $errors["sections.$index.id"][] = 'This section belongs to another course.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function coreFields(array $data): array
    {
        $fields = [];
        foreach ([
            'department_id', 'code', 'name_ar', 'name_en', 'required_hours', 'room_consumed_hours', 'lab_consumed_hours',
            'credit_hours', 'category', 'level', 'description_ar', 'description_en', 'grading_mode', 'is_repeatable',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
            }
        }
        // An emptied description is no description.
        foreach (['description_ar', 'description_en'] as $key) {
            if (array_key_exists($key, $fields) && $fields[$key] === '') {
                $fields[$key] = null;
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncExtras(Course $course, array $data): void
    {
        $hasMin = array_key_exists('min_student_year_level', $data);
        $hasMax = array_key_exists('max_student_year_level', $data);
        if ($hasMin || $hasMax) {
            $current = CourseConstraint::query()->where('course_id', $course->id)->first();
            // Only the bound that was sent changes; the other one is kept, where it
            // used to be wiped to null on every partial update.
            CourseConstraint::query()->updateOrCreate(['course_id' => $course->id], [
                'min_student_year_level' => $hasMin ? $data['min_student_year_level'] : $current?->min_student_year_level,
                'max_student_year_level' => $hasMax ? $data['max_student_year_level'] : $current?->max_student_year_level,
            ]);
        }

        if (isset($data['_requirements'])) {
            [$prerequisites, $corequisites] = $data['_requirements'];
            $this->requirements->sync($course, $prerequisites, $corequisites);
        }
        if (isset($data['_equivalencies'])) {
            $this->equivalencies->sync($course, $data['_equivalencies']);
        }
    }

    /**
     * The category the section types make, for a course that did not say:
     * classroom and lab → mixed, lab only → practical, else theoretical.
     *
     * @param  list<string>  $types
     */
    private function categoryOf(array $types): string
    {
        $lab = in_array('lab', $types, true);
        $room = array_diff($types, ['lab']) !== [];

        return $lab ? ($room ? 'mixed' : 'practical') : 'theoretical';
    }

    /** The generator reads lab needs from the sections, so the flag follows them. */
    private function deriveLabFlag(Course $course): void
    {
        $course->forceFill([
            'has_lab_component' => $course->sections()->where('section_type', 'lab')->exists(),
        ])->saveQuietly();
    }

    /**
     * The term whose sections a request is about (Phase 6, step 4): the one
     * asked for, else the current one.
     */
    private function term(Request $request): ?string
    {
        $asked = $request->input('semester_id', $request->query('semester_id'));
        if (is_string($asked) && $asked !== '' && Semester::query()->whereKey($asked)->exists()) {
            return $asked;
        }

        return Semester::query()->where('is_active', true)->value('id');
    }
}

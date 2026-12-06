<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseConstraint;
use App\Models\CoursePrerequisite;
use App\Models\CourseSection;
use App\Services\AuditLogger;
use App\Services\CourseStructureService;
use App\Services\SectionMeetingPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Courses, saved whole: the course, who may take it, and its sections with their
 * teachers, in one request and one transaction. The page used to send a chain
 * of separate requests, so a failure halfway left a half-saved course.
 */
class AdminCourseController extends Controller
{
    /** A course meeting more than this many hours a week is a typing slip. */
    private const MAX_HOURS = 30;

    /** Matches faculties.studying_level and the students' year levels. */
    private const MAX_YEAR_LEVEL = 10;

    /** Matches the largest room the rooms page accepts. */
    private const MAX_SECTION_CAPACITY = 5000;

    private const MAX_SECTIONS = 40;

    public function __construct(private CourseStructureService $structure) {}

    public function index(): JsonResponse
    {
        $context = $this->usageContext();

        return response()->json(
            $this->courseQuery()->orderBy('created_at')->get()
                ->map(fn (Course $course) => $this->toResource($course, $context))
                ->values()
                ->all()
        );
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->toResource($this->courseQuery()->findOrFail($id), $this->usageContext()));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateCourse($request, null);

        $course = DB::transaction(function () use ($data, $request) {
            $course = Course::query()->create($this->coreFields($data) + ['has_lab_component' => false]);
            $this->syncExtras($course, $data);
            if (array_key_exists('sections', $data)) {
                $this->structure->syncSections($course, $data['sections']);
            }
            $this->deriveLabFlag($course);

            AuditLogger::log($request->user(), 'courses.create', Course::class, $course->id, [
                'code' => $course->code,
                'sections' => count($data['sections'] ?? []),
            ], $request);

            return $course;
        });

        return response()->json($this->toResource($this->courseQuery()->findOrFail($course->id), $this->usageContext()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $course = $this->courseQuery()->findOrFail($id);
        $data = $this->validateCourse($request, $course);

        $removed = DB::transaction(function () use ($course, $data, $request) {
            $core = $this->coreFields($data);
            if ($core !== []) {
                $course->update($core);
            }
            $this->syncExtras($course, $data);
            $removed = array_key_exists('sections', $data)
                ? $this->structure->syncSections($course, $data['sections'])
                : 0;
            $this->deriveLabFlag($course);

            AuditLogger::log($request->user(), 'courses.update', Course::class, $course->id, [
                'fields' => array_keys($data),
                'removed_draft_sessions' => $removed,
            ], $request);

            return $removed;
        });

        $resource = $this->toResource($this->courseQuery()->findOrFail($course->id), $this->usageContext());
        // Lectures that went with a removed teacher or section, from draft timetables only.
        $resource['removed_draft_sessions'] = $removed;

        return response()->json($resource);
    }

    /**
     * A course takes its sections, lectures and every student's marks with it,
     * and silently drops out of other courses' prerequisites. It is refused
     * while any of that is still worth keeping.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);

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
            'required_hours' => [$required, 'integer', 'min:1', 'max:'.self::MAX_HOURS],
            // Zero is refused: the generator turns it into one lecture anyway.
            'room_consumed_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_HOURS],
            'lab_consumed_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_HOURS],
            // Accepted for older clients, but derived from the sections below.
            'has_lab_component' => ['sometimes', 'boolean'],
            'min_student_year_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_YEAR_LEVEL],
            'max_student_year_level' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_YEAR_LEVEL],
            'prerequisite_course_ids' => ['sometimes', 'nullable', 'array'],
            'prerequisite_course_ids.*' => ['uuid', 'distinct', 'exists:courses,id'],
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

        if (array_key_exists('prerequisite_course_ids', $data) && $course !== null) {
            $ids = array_values(array_unique($data['prerequisite_course_ids'] ?? []));
            if (in_array((string) $course->id, $ids, true)) {
                $errors['prerequisite_course_ids'][] = 'A course cannot require itself.';
            } elseif ($this->structure->wouldCreateCycle((string) $course->id, $ids)) {
                $errors['prerequisite_course_ids'][] = 'These prerequisites form a loop, so no student could ever take the course.';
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
        foreach (['department_id', 'code', 'name_ar', 'name_en', 'required_hours', 'room_consumed_hours', 'lab_consumed_hours'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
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

        if (array_key_exists('prerequisite_course_ids', $data)) {
            CoursePrerequisite::query()->where('course_id', $course->id)->delete();
            foreach (array_values(array_unique($data['prerequisite_course_ids'] ?? [])) as $prerequisiteId) {
                CoursePrerequisite::query()->create([
                    'course_id' => $course->id,
                    'prerequisite_course_id' => $prerequisiteId,
                ]);
            }
        }
    }

    /** The generator reads lab needs from the sections, so the flag follows them. */
    private function deriveLabFlag(Course $course): void
    {
        $course->forceFill([
            'has_lab_component' => $course->sections()->where('section_type', 'lab')->exists(),
        ])->saveQuietly();
    }

    private function courseQuery()
    {
        return Course::query()->with(['sections.sectionInstructors', 'courseConstraint', 'coursePrerequisites']);
    }

    /**
     * Figures shared by every row, read once per request.
     *
     * @return array{usage: array<string, array{sessions: int, published: int, graded: int}>, students: array<string, int>, required_by: array<string, int>}
     */
    private function usageContext(): array
    {
        $students = [];
        $rows = DB::table('schedule_session_students as sss')
            ->join('schedule_sessions as ss', 'ss.id', '=', 'sss.schedule_session_id')
            ->join('course_offerings as co', 'co.id', '=', 'ss.course_offering_id')
            ->groupBy('co.course_id')
            ->select('co.course_id')
            ->selectRaw('COUNT(DISTINCT sss.student_id) as total')
            ->get();
        foreach ($rows as $row) {
            $students[(string) $row->course_id] = (int) $row->total;
        }

        $requiredBy = [];
        $rows = DB::table('course_prerequisites')
            ->groupBy('prerequisite_course_id')
            ->select('prerequisite_course_id')
            ->selectRaw('COUNT(*) as total')
            ->get();
        foreach ($rows as $row) {
            $requiredBy[(string) $row->prerequisite_course_id] = (int) $row->total;
        }

        return [
            'usage' => $this->structure->assignmentUsage(null),
            'students' => $students,
            'required_by' => $requiredBy,
        ];
    }

    /** Lectures one teacher gives a section each week, exactly as the generator counts them. */
    private function unitsFor(Course $course, CourseSection $section): int
    {
        $raw = $section->section_type === 'lab'
            ? ($course->lab_consumed_hours ?? $course->required_hours)
            : ($course->room_consumed_hours ?? $course->required_hours);

        return max(1, (int) $raw);
    }

    /**
     * @param  array{usage: array<string, array{sessions: int, published: int, graded: int}>, students: array<string, int>, required_by: array<string, int>}  $context
     * @return array<string, mixed>
     */
    private function toResource(Course $course, array $context): array
    {
        $sections = $course->sections->sortBy('created_at')->values()->map(function (CourseSection $section) use ($course, $context) {
            $units = $this->unitsFor($course, $section);
            $assignments = $section->sectionInstructors->map(function ($assignment) use ($context) {
                $usage = $context['usage'][(string) $assignment->id] ?? ['sessions' => 0, 'published' => 0, 'graded' => 0];

                return [
                    'id' => $assignment->id,
                    'instructor_id' => $assignment->instructor_id,
                    'sessions_count' => $usage['sessions'],
                    'published_sessions_count' => $usage['published'],
                    'graded_count' => $usage['graded'],
                ];
            })->values();

            return [
                'id' => $section->id,
                'course_id' => $section->course_id,
                'section_name' => $section->section_name,
                'meetings_per_week' => $section->meetings_per_week !== null ? (int) $section->meetings_per_week : null,
                'meeting_minutes' => $section->meeting_minutes !== null ? (int) $section->meeting_minutes : null,
                'section_type' => $section->section_type,
                'capacity' => (int) $section->capacity,
                // Kept in this shape for the screens that read section teachers.
                'instructors' => $assignments->map(fn ($assignment) => ['id' => $assignment['instructor_id']])->all(),
                'assignments' => $assignments->all(),
                // Every teacher of a section is given the full weekly hours.
                'units_per_instructor' => $units,
                'weekly_sessions' => $units * $assignments->count(),
                'sessions_count' => $assignments->sum('sessions_count'),
                'published_sessions_count' => $assignments->sum('published_sessions_count'),
                'graded_count' => $assignments->sum('graded_count'),
            ];
        });

        $constraint = $course->courseConstraint;

        return [
            'id' => $course->id,
            'department_id' => $course->department_id,
            'code' => $course->code,
            'name_ar' => $course->name_ar,
            'name_en' => $course->name_en,
            'required_hours' => (int) $course->required_hours,
            'room_consumed_hours' => $course->room_consumed_hours !== null ? (int) $course->room_consumed_hours : null,
            'lab_consumed_hours' => $course->lab_consumed_hours !== null ? (int) $course->lab_consumed_hours : null,
            'has_lab_component' => (bool) $course->has_lab_component,
            'created_at' => $course->created_at,
            'updated_at' => $course->updated_at,
            'course_constraint' => $constraint ? [
                'min_student_year_level' => $constraint->min_student_year_level !== null ? (int) $constraint->min_student_year_level : null,
                'max_student_year_level' => $constraint->max_student_year_level !== null ? (int) $constraint->max_student_year_level : null,
            ] : null,
            'course_prerequisites' => $course->coursePrerequisites
                ->map(fn ($row) => ['prerequisite_course_id' => $row->prerequisite_course_id])
                ->values()
                ->all(),
            'sections' => $sections->all(),
            'weekly_sessions' => $sections->sum('weekly_sessions'),
            'sessions_count' => $sections->sum('sessions_count'),
            'published_sessions_count' => $sections->sum('published_sessions_count'),
            'graded_count' => $sections->sum('graded_count'),
            'students_count' => $context['students'][(string) $course->id] ?? 0,
            'required_by_count' => $context['required_by'][(string) $course->id] ?? 0,
        ];
    }
}

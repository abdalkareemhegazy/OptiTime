<?php

namespace App\Http\Controllers\Api\Teaching;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Instructor;
use App\Scheduling\DayMapping;
use App\Services\AuditLogger;
use App\Services\Teaching\TeachingProfiles;
use App\Support\Access\Reach;
use App\Support\Countries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The teaching staff's profile, for whoever keeps it (Phase 6, step 1; API
 * reference: `/instructors/{id}`, `/instructors/{id}/qualified-courses`).
 *
 * Reading needs `instructors.view`, keeping it `instructors.manage`: academic
 * affairs for everyone, a dean for their faculty and a head for their
 * department; a teacher outside that reach is refused (GEN_FORBIDDEN_SCOPE).
 * Their degrees are `instructors.degrees`, the roles screen's to give: the
 * administrator who adds a teacher holds it with whoever keeps the profiles.
 * The account itself — name, e-mail, department, password — stays on the
 * instructors screen of whoever keeps the accounts.
 */
class InstructorProfileController extends Controller
{
    public function __construct(private readonly TeachingProfiles $profiles) {}

    public function options(): JsonResponse
    {
        return response()->json($this->profiles->options());
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $instructor = $this->find($request, $id, 'instructors.view');

        return response()->json($this->profiles->present($instructor, $request->user()));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $instructor = $this->find($request, $id, 'instructors.manage');
        $data = $request->validate([
            'academic_rank' => ['sometimes', 'nullable', Rule::in(array_keys(Instructor::RANKS))],
            'highest_degree' => ['sometimes', 'nullable', Rule::in(Instructor::DEGREES)],
            'specialization_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('specializations', 'id')],
            'specialization_ar' => ['sometimes', 'nullable', 'string', 'max:200'],
            'specialization_en' => ['sometimes', 'nullable', 'string', 'max:200'],
            'is_part_time' => ['sometimes', 'boolean'],
            'can_proctor' => ['sometimes', 'boolean'],
            'min_hours' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'max_hours' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'office_location' => ['sometimes', 'nullable', 'string', 'max:150'],
            ...self::officeRules(),
        ]);
        $min = $data['min_hours'] ?? (int) $instructor->min_work_hours_per_week;
        $max = $data['max_hours'] ?? (int) $instructor->max_work_hours_per_week;
        if ($max < $min) {
            throw ValidationException::withMessages(['max_hours' => ['below_min']]);
        }
        if (array_key_exists('office_hours', $data)) {
            $this->profiles->assertSlots((array) ($data['office_hours'] ?? []));
        }
        $changed = $this->profiles->update($instructor, $data, $request->user());
        if ($changed !== []) {
            AuditLogger::log($request->user(), 'instructors.profile', Instructor::class, $instructor->id, ['changed' => $changed], $request);
        }

        return response()->json($this->profiles->present($instructor->refresh(), $request->user()));
    }

    /**
     * Their degrees, the whole list at once, by whoever holds
     * `instructors.degrees`: the administrator as a teacher is added, and
     * whoever keeps the profiles. Their highest degree follows.
     */
    public function degrees(Request $request, string $id): JsonResponse
    {
        $instructor = $this->find($request, $id, 'instructors.degrees');
        $data = $request->validate(self::degreeRules());
        $this->profiles->assertDegrees($data['degrees']);

        $changed = $this->profiles->update($instructor, ['degrees' => $data['degrees']], $request->user());
        if ($changed !== []) {
            AuditLogger::log($request->user(), 'instructors.profile', Instructor::class, $instructor->id, ['changed' => $changed], $request);
        }

        return response()->json($this->profiles->present($instructor->refresh(), $request->user()));
    }

    /** The courses they can teach, the whole list at once. */
    public function courses(Request $request, string $id): JsonResponse
    {
        $instructor = $this->find($request, $id, 'instructors.manage');
        $data = $request->validate([
            'courses' => ['present', 'array', 'max:'.TeachingProfiles::MAX_COURSES],
            'courses.*.course_id' => ['required', 'uuid', 'distinct'],
            'courses.*.components' => ['required', 'array', 'min:1'],
            'courses.*.components.*' => [Rule::in(Instructor::COMPONENTS)],
        ]);

        $result = $this->profiles->replaceCourses($instructor, $data['courses'], $request->user());
        if ($result['added'] !== [] || $result['removed'] !== [] || $result['changed'] !== []) {
            AuditLogger::log($request->user(), 'instructors.qualified_courses', Instructor::class, $instructor->id, $result, $request);
        }

        return response()->json($this->profiles->present($instructor->refresh(), $request->user()) + ['result' => $result]);
    }

    /** Courses to add, found by code or name. */
    public function courseOptions(Request $request): JsonResponse
    {
        $words = trim((string) $request->query('q', ''));
        $courses = Course::query()
            ->with('department')
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('code', 'like', '%'.$words.'%')
                ->orWhere('name_ar', 'like', '%'.$words.'%')
                ->orWhere('name_en', 'like', '%'.$words.'%')))
            ->orderBy('code')
            ->limit(30)
            ->get();

        return response()->json($courses->map(fn (Course $course) => [
            'id' => (string) $course->id,
            'code' => (string) $course->code,
            'name_ar' => (string) $course->name_ar,
            'name_en' => (string) $course->name_en,
            'has_lab' => (bool) $course->has_lab_component,
            'department' => $course->department ? [
                'id' => (string) $course->department->id,
                'name_ar' => (string) $course->department->name_ar,
                'name_en' => (string) $course->department->name_en,
            ] : null,
        ])->values());
    }

    /** @return array<string, list<mixed>> a teacher's degrees, the whole list */
    private static function degreeRules(): array
    {
        return [
            'degrees' => ['present', 'array', 'max:'.TeachingProfiles::MAX_DEGREES],
            'degrees.*.level' => ['required', Rule::in(Instructor::DEGREES)],
            'degrees.*.field' => ['nullable', 'string', 'max:150'],
            'degrees.*.institution' => ['required', 'string', 'max:150'],
            'degrees.*.country' => ['nullable', Rule::in(Countries::CODES)],
            'degrees.*.year' => ['nullable', 'integer', 'min:1950', 'max:'.now()->year],
        ];
    }

    /** @return array<string, list<mixed>> office hours, as the profile and the teacher's own page take them */
    public static function officeRules(): array
    {
        return [
            'office_hours' => ['sometimes', 'nullable', 'array', 'max:'.TeachingProfiles::MAX_OFFICE_SLOTS],
            'office_hours.*.day' => ['required', Rule::in(DayMapping::WEEK)],
            'office_hours.*.start' => ['required', 'date_format:H:i'],
            'office_hours.*.end' => ['required', 'date_format:H:i'],
            'office_hours.*.mode' => ['nullable', Rule::in(['in_person', 'online'])],
            'office_hours.*.note' => ['nullable', 'string', 'max:120'],
        ];
    }

    private function find(Request $request, string $id, string $permission): Instructor
    {
        $instructor = Instructor::query()->with('user')->findOrFail($id);
        $departmentId = $instructor->user?->department_id;
        Reach::assertCovers($request->user(), $permission, $departmentId === null ? null : (string) $departmentId);

        return $instructor;
    }
}

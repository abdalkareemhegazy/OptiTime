<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CoursePrerequisite;
use App\Models\Program;
use App\Services\AuditLogger;
use App\Services\Curriculum\CourseRequirements;
use App\Services\Curriculum\RequirementsDrawing;
use App\Services\Curriculum\RequirementsMap;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A course's requirements (plan: `GET/PUT /courses/{id}/prerequisites`) and
 * the map of a department's or programme's courses
 * (`GET /prerequisites/graph?program_id=`).
 */
class PrerequisiteController extends Controller
{
    public function __construct(private readonly CourseRequirements $requirements) {}

    public function show(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.view', (string) $course->department_id);

        return response()->json($this->state($course));
    }

    /**
     * Both kinds, or one of them, replaced whole. Refused with a reason per
     * course, or with `CUR_REQUIREMENT_LOOP` naming the courses a loop would
     * tie together.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'prerequisites' => ['sometimes', 'nullable', 'array'],
            'corequisites' => ['sometimes', 'nullable', 'array'],
        ]);
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);

        $before = $this->requirements->summary($course);
        [$prerequisites, $corequisites] = $this->requirements->resolve($course, $request->only(['prerequisites', 'corequisites']));
        DB::transaction(fn () => $this->requirements->sync($course, $prerequisites, $corequisites));

        AuditLogger::record(
            action: 'courses.requirements',
            user: $request->user(),
            entity: Course::class,
            entityId: (string) $course->id,
            payload: ['code' => (string) $course->code],
            request: $request,
            before: $before,
            after: $this->requirements->summary($course),
        );

        return response()->json($this->state($course));
    }

    /** The letters a minimum grade may name, for a course not saved yet. */
    public function letters(): JsonResponse
    {
        return response()->json(['letters' => $this->requirements->letters()]);
    }

    /** `GET /prerequisites/graph`: the requirements map's page in one answer. */
    public function graph(Request $request, RequirementsMap $map): JsonResponse
    {
        $data = $request->validate([
            'program_id' => ['nullable', 'uuid', 'exists:programs,id'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,id'],
        ]);
        $program = Program::query()->find($data['program_id'] ?? null);

        return response()->json($map->read($request->user(), $program, $data['department_id'] ?? null));
    }

    /** `GET /prerequisites/courses`: the other departments' courses, to be chosen among for a department's map. */
    public function courses(Request $request, RequirementsMap $map): JsonResponse
    {
        $departmentId = $request->validate(['department_id' => ['required', 'uuid', 'exists:departments,id']])['department_id'];
        Reach::assertCovers($request->user(), 'courses.update', $departmentId);

        return response()->json($map->elsewhere($departmentId));
    }

    /** `PUT /prerequisites/graph`: what was drawn on a department's map, saved together or not at all. */
    public function draw(Request $request, RequirementsDrawing $drawing, RequirementsMap $map): JsonResponse
    {
        return response()->json($map->read($request->user(), null, $drawing->save($request)));
    }

    /** @return array<string, mixed> */
    private function state(Course $course): array
    {
        $requiredBy = CoursePrerequisite::query()
            ->where('prerequisite_course_id', $course->id)
            ->with('course:id,code,name_ar,name_en')
            ->get()
            ->map(fn (CoursePrerequisite $r) => [
                'course_id' => (string) $r->course_id,
                'code' => (string) ($r->course?->code ?? ''),
                'name_ar' => $r->course?->name_ar,
                'name_en' => $r->course?->name_en,
                'type' => (string) $r->type,
            ])
            ->sortBy('code')
            ->values()
            ->all();

        return [
            'course_id' => (string) $course->id,
            'requirements' => $this->requirements->present($course),
            'required_by' => $requiredBy,
            // What a minimum grade may name.
            'letters' => $this->requirements->letters(),
        ];
    }
}

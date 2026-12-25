<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\AuditLogger;
use App\Services\Curriculum\CourseEquivalencies;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A course's equivalent courses (plan: `GET/PUT /courses/{id}/equivalencies`).
 */
class EquivalencyController extends Controller
{
    public function __construct(private readonly CourseEquivalencies $equivalencies) {}

    public function show(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.view', (string) $course->department_id);

        return response()->json($this->state($course));
    }

    /**
     * Every equivalency of the course, replaced whole. Refused with a reason
     * per course (see `CourseEquivalencies::resolve`).
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $request->validate(['equivalencies' => ['present', 'nullable', 'array']]);
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);

        $before = $this->equivalencies->summary((string) $course->id);
        $items = $this->equivalencies->resolve($course, $request->input('equivalencies') ?? [], $request->user());
        DB::transaction(fn () => $this->equivalencies->sync($course, $items));
        $after = $this->equivalencies->summary((string) $course->id);

        if ($after !== $before) {
            AuditLogger::record(
                action: 'courses.equivalencies',
                user: $request->user(),
                entity: Course::class,
                entityId: (string) $course->id,
                payload: ['code' => (string) $course->code],
                request: $request,
                before: ['equivalencies' => $before],
                after: ['equivalencies' => $after],
            );
        }

        return response()->json($this->state($course));
    }

    /** @return array<string, mixed> */
    private function state(Course $course): array
    {
        return [
            'course_id' => (string) $course->id,
            'equivalencies' => $this->equivalencies->forCourse((string) $course->id),
        ];
    }
}

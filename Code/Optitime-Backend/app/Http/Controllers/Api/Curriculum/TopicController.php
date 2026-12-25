<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\AuditLogger;
use App\Services\Curriculum\CourseTopics;
use App\Support\Access\Reach;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A course's syllabus (plan: `GET/PUT /courses/{id}/topics`). */
class TopicController extends Controller
{
    public function __construct(private readonly CourseTopics $topics) {}

    public function show(Request $request, string $id): JsonResponse
    {
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.view', (string) $course->department_id);

        return response()->json($this->state($course));
    }

    /** The whole syllabus, in the order it is taught; see `CourseTopics::resolve`. */
    public function update(Request $request, string $id): JsonResponse
    {
        $request->validate(['topics' => ['present', 'nullable', 'array']]);
        $course = Course::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'courses.update', (string) $course->department_id);

        $clean = $this->topics->resolve((string) $course->id, $request->input('topics') ?? []);
        $before = $this->topics->summary((string) $course->id);
        DB::transaction(fn () => $this->topics->sync($course, $clean));
        $after = $this->topics->summary((string) $course->id);

        if ($after !== $before) {
            AuditLogger::record(
                action: 'courses.topics',
                user: $request->user(),
                entity: Course::class,
                entityId: (string) $course->id,
                payload: ['code' => (string) $course->code, 'topics' => count($after)],
                request: $request,
                before: ['topics' => $before],
                after: ['topics' => $after],
            );
        }

        return response()->json($this->state($course));
    }

    /** @return array<string, mixed> */
    private function state(Course $course): array
    {
        return [
            'course_id' => (string) $course->id,
            'topics' => $this->topics->forCourse((string) $course->id),
            // The parts this course's syllabus has: its lectures', its lab's, or both.
            'parts' => CourseTopics::partsOf($course),
            // How many weeks a term teaches, to lay the syllabus against.
            'weeks' => $this->topics->weeksGuide(),
            'max_week' => CourseTopics::MAX_WEEK,
            'max_topics' => CourseTopics::MAX_TOPICS,
        ];
    }
}

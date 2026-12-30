<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\ScheduleComment;
use App\Models\SemesterSchedulePlan;
use App\Services\AuditLogger;
use App\Services\Scheduling\ScheduleVersions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The review comments on a timetable version (Phase 6, step 5; plan:
 * `ScheduleCommentController`): academic affairs pins them to its lectures,
 * the coordinator answers and resolves them. Reading needs `schedules.view`;
 * writing, answering and resolving `schedules.review` or `schedules.update`;
 * a comment is deleted by its author only.
 */
class ScheduleCommentController extends Controller
{
    public function __construct(private readonly ScheduleVersions $versions) {}

    public function index(Request $request, string $id): JsonResponse
    {
        $version = SemesterSchedulePlan::query()->findOrFail($id);
        $this->versions->assertVisible($version, $request->user());

        return response()->json(['comments' => $this->versions->comments($version)]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.ScheduleComment::MAX_BODY],
            'schedule_session_id' => ['nullable', 'uuid'],
        ]);
        $version = SemesterSchedulePlan::query()->findOrFail($id);
        $this->versions->assertVisible($version, $request->user());
        $comment = $this->versions->comment($version, $request->user(), $data['body'], $data['schedule_session_id'] ?? null);
        AuditLogger::log($request->user(), 'schedules.comment', SemesterSchedulePlan::class, (string) $version->id, [
            'version_no' => $version->version_no,
            'lecture' => $comment->schedule_session_id,
        ], $request);

        return response()->json(['comment' => $this->versions->presentComment($comment)], 201);
    }

    public function update(Request $request, string $commentId): JsonResponse
    {
        $data = $request->validate(['resolved' => ['required', 'boolean']]);
        $comment = ScheduleComment::query()->with('version')->findOrFail($commentId);
        $this->versions->assertVisible($comment->version, $request->user());
        $this->versions->resolveComment($comment, $request->user(), (bool) $data['resolved']);
        AuditLogger::log($request->user(), $data['resolved'] ? 'schedules.resolve' : 'schedules.reopen', SemesterSchedulePlan::class, (string) $comment->schedule_plan_id, [
            'comment' => (string) $comment->id,
        ], $request);

        return response()->json(['comment' => $this->versions->presentComment($comment->fresh())]);
    }

    public function destroy(Request $request, string $commentId): JsonResponse
    {
        $comment = ScheduleComment::query()->with('version')->findOrFail($commentId);
        $this->versions->assertVisible($comment->version, $request->user());
        $this->versions->deleteComment($comment, $request->user());

        return response()->json(['deleted' => true]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateScheduleRequest;
use App\Models\ScheduleGenerationJob;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleGenerationController extends Controller
{
    public function generate(GenerateScheduleRequest $request): JsonResponse
    {
        $v = $request->validated();
        $job = ScheduleGenerationJob::query()->create([
            'requested_by_user_id' => $request->user()?->id,
            'status' => 'queued',
            'algorithm' => (string) $v['algorithm'],
            'semester_id' => (string) $v['semester_id'],
            'request_payload' => $v,
            'progress' => 0,
            'queued_at' => now(),
        ]);

        // Asking for a timetable is one of the heaviest things anybody does
        // here, and until now it left no trace of who asked or for which term.
        AuditLogger::record(
            action: 'schedule.queued',
            user: $request->user(),
            entity: ScheduleGenerationJob::class,
            entityId: $job->id,
            payload: ['algorithm' => (string) $job->algorithm, 'semester_id' => (string) $job->semester_id],
            request: $request,
        );

        return response()->json([
            'job_id' => $job->id,
            'status' => $job->status,
            'message' => 'Schedule generation queued. It will be processed by cron.',
        ], 202);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        $job = ScheduleGenerationJob::query()->findOrFail($id);
        if ($job->requested_by_user_id !== null && $request->user() !== null && $job->requested_by_user_id !== $request->user()->id) {
            abort(403);
        }

        $response = [
            'job_id' => $job->id,
            'status' => $job->status,
            'progress' => (int) $job->progress,
            'algorithm' => $job->algorithm,
            'semester_id' => $job->semester_id,
            'queued_at' => $job->queued_at,
            'started_at' => $job->started_at,
            'finished_at' => $job->finished_at,
            'error_message' => $job->error_message,
        ];

        if ($job->status === 'completed') {
            $response['result'] = $job->result_payload;
        } elseif ($job->status === 'failed' && is_array($job->result_payload)) {
            // The reason and diagnostics let the UI explain the failure; the
            // (unusable) session list is left out to keep the response small.
            $result = $job->result_payload;
            unset($result['sessions']);
            $response['result'] = $result;
        }

        if ($job->status === 'queued') {
            $response['queue_position'] = ScheduleGenerationJob::query()
                ->where('status', 'queued')
                ->where('queued_at', '<', $job->queued_at)
                ->count() + 1;
        }

        return response()->json($response);
    }
}

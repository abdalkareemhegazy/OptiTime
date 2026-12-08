<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\ScheduleGenerationJob;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Background work: what is waiting, what failed, and running it again
 * (API reference §4: `/admin/queues`).
 *
 * A failed job's error is shown to the people who can read this screen only,
 * as its exception class and first line, under "technical details".
 */
class QueueController extends Controller
{
    public function index(): JsonResponse
    {
        $driver = (string) config('queue.default');

        $pending = [];
        if ($driver === 'database' && Schema::hasTable('jobs')) {
            $pending = DB::table('jobs')
                ->selectRaw('queue, count(*) as total, min(created_at) as oldest')
                ->groupBy('queue')
                ->get()
                ->map(fn ($row) => [
                    'queue' => $row->queue,
                    'count' => (int) $row->total,
                    'oldest_at' => $row->oldest ? now()->setTimestamp((int) $row->oldest)->toIso8601String() : null,
                ])
                ->values()
                ->all();
        }

        $failed = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('failed_at')->limit(100)->get()->map(fn ($row) => $this->presentFailed($row))->values()->all()
            : [];

        $generation = ScheduleGenerationJob::query()
            ->selectRaw('status, count(*) as total')
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n);

        return response()->json([
            'driver' => $driver,
            'pending' => $pending,
            'failed' => $failed,
            'failed_total' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'generation' => [
                'queued' => $generation['queued'] ?? 0,
                'running' => $generation['running'] ?? 0,
                'completed' => $generation['completed'] ?? 0,
                'failed' => $generation['failed'] ?? 0,
            ],
        ]);
    }

    /** Runs failed jobs again: the ones named, or all of them. */
    public function retry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required_without:all|array',
            'ids.*' => 'string|max:64',
            'all' => 'sometimes|boolean',
        ]);

        $uuids = ($data['all'] ?? false)
            ? DB::table('failed_jobs')->pluck('uuid')->all()
            : DB::table('failed_jobs')->whereIn('uuid', $data['ids'] ?? [])->pluck('uuid')->all();
        if ($uuids === []) {
            throw BusinessRuleException::of('GEN_NOT_FOUND', 404);
        }

        Artisan::call('queue:retry', ['id' => $uuids]);
        AuditLogger::log($request->user(), 'queues.retry', 'failed_jobs', null, ['count' => count($uuids)], $request);

        return response()->json(['retried' => count($uuids)]);
    }

    /** Forgets failed jobs: the ones named, or all of them. */
    public function forget(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => 'required_without:all|array',
            'ids.*' => 'string|max:64',
            'all' => 'sometimes|boolean',
        ]);

        $query = DB::table('failed_jobs');
        if (! ($data['all'] ?? false)) {
            $query->whereIn('uuid', $data['ids'] ?? []);
        }
        $count = $query->delete();
        AuditLogger::log($request->user(), 'queues.forget', 'failed_jobs', null, ['count' => $count], $request);

        return response()->json(['forgotten' => $count]);
    }

    private function presentFailed(object $row): array
    {
        $payload = json_decode((string) $row->payload, true) ?: [];
        $firstLine = Str::before((string) $row->exception, "\n");

        return [
            'id' => $row->uuid,
            'queue' => $row->queue,
            'job' => class_basename((string) ($payload['displayName'] ?? 'job')),
            'attempts' => (int) ($payload['attempts'] ?? 0),
            'exception' => Str::limit(Str::before($firstLine, ':'), 120, ''),
            'detail' => Str::limit(trim(Str::after($firstLine, ':')), 300),
            'failed_at' => $row->failed_at ? now()->parse($row->failed_at)->toIso8601String() : null,
        ];
    }
}

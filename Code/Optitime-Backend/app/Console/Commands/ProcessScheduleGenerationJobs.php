<?php

namespace App\Console\Commands;

use App\Models\ScheduleGenerationJob;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ScheduleGenerateService;
use App\Services\SystemNotifier;
use Illuminate\Console\Command;

/**
 * Processes queued generation jobs without a daemon worker (run by cron).
 *
 * Generation runs entirely on the server: users can keep browsing, close the
 * page or sign out, and the job still completes; the requester is notified.
 */
class ProcessScheduleGenerationJobs extends Command
{
    protected $signature = 'schedule-generation:process
        {--limit=1 : Number of queued jobs to process}
        {--wait=0 : Seconds to keep checking for newly queued jobs before exiting}';

    protected $description = 'Process queued schedule generation jobs without a daemon worker.';

    public function handle(ScheduleGenerateService $service, SystemNotifier $notifier): int
    {
        $memoryLimit = (string) config('optitime.generation.memory_limit', '');
        if ($memoryLimit !== '') {
            @ini_set('memory_limit', $memoryLimit);
        }
        @set_time_limit(0);

        $this->failStaleJobs($notifier);

        $limit = max(1, (int) $this->option('limit'));
        // Keep watching for a little while so a job queued mid-minute starts
        // within seconds instead of waiting for the next cron tick.
        $watchUntil = microtime(true) + max(0, (int) $this->option('wait'));
        $processed = 0;

        while ($processed < $limit) {
            $job = $this->claimNextJob();
            if ($job === null) {
                if (microtime(true) >= $watchUntil) {
                    break;
                }
                usleep(2_000_000);

                continue;
            }

            $this->processJob($job, $service, $notifier);
            $processed++;
        }

        $this->info("Processed {$processed} generation job(s).");

        return self::SUCCESS;
    }

    private function claimNextJob(): ?ScheduleGenerationJob
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $job = ScheduleGenerationJob::query()
                ->where('status', 'queued')
                ->orderBy('queued_at')
                ->orderBy('created_at')
                ->first();

            if (! $job) {
                return null;
            }

            // Atomic claim: only one process can move a job out of "queued".
            $claimed = ScheduleGenerationJob::query()
                ->where('id', $job->id)
                ->where('status', 'queued')
                ->update([
                    'status' => 'running',
                    'progress' => 10,
                    'started_at' => now(),
                ]);

            if ($claimed > 0) {
                return $job->fresh();
            }
        }

        return null;
    }

    private function processJob(ScheduleGenerationJob $job, ScheduleGenerateService $service, SystemNotifier $notifier): void
    {
        $payload = (array) ($job->request_payload ?? []);

        // Real progress from the solver, written at most once a second.
        $lastWrite = 0.0;
        $lastPercent = 10;
        $onProgress = function (float $fraction) use ($job, &$lastWrite, &$lastPercent): void {
            $percent = (int) max(10, min(95, round(10 + $fraction * 85)));
            $now = microtime(true);
            if ($percent <= $lastPercent || ($now - $lastWrite) < 1.0) {
                return;
            }
            ScheduleGenerationJob::query()->whereKey($job->id)->where('status', 'running')->update(['progress' => $percent]);
            $lastPercent = $percent;
            $lastWrite = $now;
        };

        try {
            $result = $service->generate(
                (string) ($payload['algorithm'] ?? 'genetic'),
                (string) ($payload['semester_id'] ?? ''),
                $payload['schedule_settings'] ?? null,
                $payload['settings_id'] ?? null,
                $payload['baseDraft'] ?? null,
                $payload['rooms_override'] ?? null,
                isset($payload['seed']) ? (int) $payload['seed'] : null,
                $payload['instructor_availabilities'] ?? null,
                $onProgress,
                [
                    'faculty_id' => $payload['faculty_id'] ?? null,
                    'department_id' => $payload['department_id'] ?? null,
                ],
            );

            $success = (bool) ($result['success'] ?? false);
            $job->update([
                'status' => $success ? 'completed' : 'failed',
                'progress' => 100,
                'result_payload' => self::storable($result),
                'error_message' => $success ? null : ($result['reason'] ?? 'Generation failed'),
                'finished_at' => now(),
            ]);
            $notifier->generationFinished($job->fresh(), $result);

            // Generation runs on the server long after the request that asked
            // for it has gone, so its outcome is recorded here or nowhere.
            $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
            AuditLogger::record(
                action: $success ? 'schedule.completed' : 'schedule.failed',
                user: $this->requester($job),
                entity: ScheduleGenerationJob::class,
                entityId: $job->id,
                payload: [
                    'algorithm' => (string) $job->algorithm,
                    'semester_id' => (string) $job->semester_id,
                    'sessions' => is_array($result['sessions'] ?? null) ? count($result['sessions']) : 0,
                    'hard_violations' => (int) ($meta['hard_violations'] ?? 0),
                    'reason' => $success ? null : (string) ($result['reason'] ?? ''),
                ],
            );
        } catch (\Throwable $e) {
            report($e);
            $job->update([
                'status' => 'failed',
                'progress' => 100,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            $notifier->generationFinished($job->fresh(), [], $e->getMessage());

            AuditLogger::record(
                action: 'schedule.failed',
                user: $this->requester($job),
                entity: ScheduleGenerationJob::class,
                entityId: $job->id,
                payload: [
                    'algorithm' => (string) $job->algorithm,
                    'semester_id' => (string) $job->semester_id,
                    'reason' => $e->getMessage(),
                ],
            );
        }
    }

    /** Whoever asked for the timetable, so the entry has an actor. */
    private function requester(ScheduleGenerationJob $job): ?User
    {
        return $job->requested_by_user_id === null
            ? null
            : User::query()->find($job->requested_by_user_id);
    }

    /**
     * A process killed mid-run (out of memory, server restart) leaves its job
     * "running" forever and the requester polling. Close such jobs out.
     */
    private function failStaleJobs(SystemNotifier $notifier): void
    {
        $minutes = max(1, (int) \App\Services\System\SettingsService::value('scheduling.generation_stale_minutes'));
        $stale = ScheduleGenerationJob::query()
            ->where('status', 'running')
            ->where('started_at', '<', now()->subMinutes($minutes))
            ->get();

        foreach ($stale as $job) {
            $closed = ScheduleGenerationJob::query()
                ->whereKey($job->id)
                ->where('status', 'running')
                ->update([
                    'status' => 'failed',
                    'progress' => 100,
                    'error_message' => 'Generation stopped unexpectedly (no result after '.$minutes.' minutes).',
                    'finished_at' => now(),
                ]);
            if ($closed > 0) {
                $notifier->generationFinished($job->fresh(), [], 'timeout');
                AuditLogger::record(
                    action: 'schedule.failed',
                    user: $this->requester($job),
                    entity: ScheduleGenerationJob::class,
                    entityId: $job->id,
                    payload: ['reason' => 'timeout', 'after_minutes' => $minutes],
                );
            }
        }
    }

    /**
     * The result as the database can actually hold it.
     *
     * A score of infinity is a number PHP is happy with and JSON has no way to
     * spell, so one of them anywhere in the payload made the whole column fail
     * to encode — and a finished generation was recorded as a failure with a
     * message about JSON, which told nobody anything about their timetable.
     * Whatever produced it is a fault worth fixing at the source, but no score
     * is worth losing a computed week over, so non-finite numbers are replaced
     * by null here and the rest is saved.
     *
     * @param  mixed  $value
     * @return mixed
     */
    private static function storable($value)
    {
        if (is_float($value)) {
            return is_finite($value) ? $value : null;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::storable($item);
            }
        }

        return $value;
    }
}

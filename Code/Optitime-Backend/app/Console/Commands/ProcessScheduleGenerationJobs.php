<?php

namespace App\Console\Commands;

use App\Models\ScheduleGenerationJob;
use App\Models\User;
use App\Scheduling\GenerationCancelled;
use App\Services\AuditLogger;
use App\Services\ScheduleGenerateService;
use App\Services\Scheduling\GenerationProgress;
use App\Services\System\SettingsService;
use App\Services\SystemNotifier;
use App\Support\Database\TableWatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Processes queued generation jobs without a daemon worker (run by cron).
 *
 * Generation runs entirely on the server: users can keep browsing, close the
 * page or sign out, and the job still completes; the requester is notified.
 * A job stopped while it runs (from the board) ends within a second or so:
 * the run checks, as it reports its progress, that it is still wanted.
 */
class ProcessScheduleGenerationJobs extends Command
{
    protected $signature = 'schedule-generation:process
        {--limit=1 : Number of queued jobs to process}
        {--wait=0 : Seconds to keep checking for newly queued jobs before exiting}';

    protected $description = 'Process queued schedule generation jobs without a daemon worker.';

    /** The job this process is running, if any. */
    private ?string $runningJobId = null;

    /** A little memory held back, so a run that dies of running out can still say so. */
    private ?string $reserve = null;

    public function handle(ScheduleGenerateService $service, SystemNotifier $notifier): int
    {
        $memoryLimit = (string) config('optitime.generation.memory_limit', '');
        if ($memoryLimit !== '') {
            @ini_set('memory_limit', $memoryLimit);
        }
        @set_time_limit(0);

        // A run that dies outright (out of memory, a fatal error) used to
        // leave its job "running" until it went stale twenty minutes later,
        // while the requester watched the first step of the progress bar.
        $this->reserve = str_repeat(' ', 1 << 20);
        register_shutdown_function(function (): void {
            $this->reserve = null;
            $error = error_get_last();
            if ($error !== null && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                $this->closeOutAfterFatal((string) $error['message']);
            }
        });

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
                app(TableWatch::class)->settle();
                usleep(2_000_000);

                continue;
            }

            $this->runningJobId = (string) $job->id;
            $this->processJob($job, $service, $notifier);
            $this->runningJobId = null;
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

        // Real progress from the solver, and whether the run is still wanted.
        $onProgress = new GenerationProgress((string) $job->id);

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
                // What the board locked stays where it is (Phase 6, step 6).
                (array) ($payload['locked_sessions'] ?? []),
                // A hard rule let bend for this run, and what is kept for it alone (step 7).
                isset($payload['relax_rule']) ? (string) $payload['relax_rule'] : null,
                (array) ($payload['kept_sessions'] ?? []),
            );

            $success = (bool) ($result['success'] ?? false);
            $written = $this->finishIfRunning($job, [
                'status' => $success ? 'completed' : 'failed',
                'progress' => 100,
                'result_payload' => self::storable($result),
                'error_message' => $success ? null : ($result['reason'] ?? 'Generation failed'),
                'finished_at' => now(),
            ] + self::figuresOf($result, $onProgress));
            if (! $written) {
                // Stopped while the week was being written up: nothing of it is kept.
                return;
            }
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
        } catch (GenerationCancelled) {
            // Whoever stopped it has already marked the job; the run just ends.
            return;
        } catch (\Throwable $e) {
            report($e);
            $written = $this->finishIfRunning($job, [
                'status' => 'failed',
                'progress' => 100,
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            if (! $written) {
                return;
            }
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

    /**
     * What a finished run came to, kept beside it (Phase 6, step 7) so the
     * board can list and compare runs without reading back their weeks: its
     * penalty, how many lectures it placed, left or bent, and its course in
     * brief. Nothing until the migration that keeps them is run.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public static function figuresOf(array $result, ?GenerationProgress $progress = null): array
    {
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $number = static fn ($value): ?float => is_numeric($value) && is_finite((float) $value) ? round((float) $value, 3) : null;
        $whole = static fn ($value): ?int => is_numeric($value) ? max(0, (int) $value) : null;

        // The penalty over time, at most sixty points, as the engine kept it.
        $trajectory = array_values(array_filter(
            is_array($meta['trajectory'] ?? null) ? $meta['trajectory'] : [],
            static fn ($point) => is_array($point) && is_numeric($point['soft'] ?? null),
        ));
        if (count($trajectory) > 60) {
            $every = (int) ceil(count($trajectory) / 60);
            $last = end($trajectory);
            $trajectory = array_values(array_filter($trajectory, static fn ($point, int $i) => $i % $every === 0, ARRAY_FILTER_USE_BOTH));
            if (end($trajectory) !== $last) {
                $trajectory[] = $last;
            }
        }
        $phases = [];
        foreach (is_array($meta['phases'] ?? null) ? $meta['phases'] : [] as $name => $phase) {
            if (is_array($phase) && is_numeric($phase['ms'] ?? null)) {
                $phases[(string) $name] = (int) $phase['ms'];
            }
        }
        $engine = array_filter([
            'generations' => $whole($meta['generations'] ?? null),
            'backtracks' => $whole($meta['backtracks'] ?? null),
            'completed_by' => is_string($meta['completed_by'] ?? null) ? $meta['completed_by'] : null,
            'termination' => is_string($meta['termination_reason'] ?? $meta['ga_termination_reason'] ?? null)
                ? (string) ($meta['termination_reason'] ?? $meta['ga_termination_reason'])
                : null,
        ], static fn ($value) => $value !== null);

        return [
            'phase' => 'done',
            'objective_value' => $number($meta['soft_penalty'] ?? null),
            'hard_violations' => $whole($meta['hard_violations'] ?? null),
            'placed_count' => is_array($result['sessions'] ?? null) ? count($result['sessions']) : null,
            'unplaced_count' => $whole($meta['unplaced_count'] ?? null),
            'bent_count' => is_array($meta['relaxed'] ?? null) ? $whole($meta['relaxed']['count'] ?? 0) : null,
            'stats' => self::storable([
                'live' => $progress?->points() ?? [],
                'trajectory' => array_map(static fn (array $point) => [(int) ($point['t'] ?? 0), (float) $point['soft']], $trajectory),
                'phases' => $phases,
                'engine' => $engine,
                'preflight' => is_array($meta['preflight'] ?? null) ? count($meta['preflight']) : 0,
            ]),
        ];
    }

    /**
     * Writes a run's outcome unless the job stopped being "running" meanwhile
     * — stopped from the board, or closed out as stale — so a run finishing a
     * moment after it was stopped cannot bring its week back.
     *
     * @param  array<string, mixed>  $values
     */
    private function finishIfRunning(ScheduleGenerationJob $job, array $values): bool
    {
        return DB::transaction(function () use ($job, $values): bool {
            $current = ScheduleGenerationJob::query()->whereKey($job->id)->lockForUpdate()->first();
            if ($current === null || $current->status !== 'running') {
                return false;
            }
            $current->update($values);

            return true;
        });
    }

    /**
     * The job a run that died outright was running, marked failed at once
     * with what killed it.
     */
    public function closeOutAfterFatal(string $message): void
    {
        if ($this->runningJobId === null) {
            return;
        }
        try {
            ScheduleGenerationJob::query()->whereKey($this->runningJobId)->where('status', 'running')->update([
                'status' => 'failed',
                'progress' => 100,
                'error_message' => 'Generation stopped unexpectedly: '.mb_substr($message, 0, 400),
                'finished_at' => now(),
            ]);
            $job = ScheduleGenerationJob::query()->find($this->runningJobId);
            if ($job !== null) {
                app(SystemNotifier::class)->generationFinished($job, [], 'fatal');
            }
        } catch (\Throwable) {
            // Nothing more can be done from here; the stale check closes it later.
        }
        $this->runningJobId = null;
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
        $minutes = max(1, (int) SettingsService::value('scheduling.generation_stale_minutes'));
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

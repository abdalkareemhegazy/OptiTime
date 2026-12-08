<?php

namespace App\Services\System;

use App\Models\Backup;
use App\Models\HealthCheckResult;
use App\Models\ScheduleGenerationJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The system's health checks (plan: `RunHealthChecksJob`, `/admin/health`).
 *
 * Each check answers with a status (`ok`, `warning`, `failed`), a message code
 * the interface translates (`health.<check>.<code>`), the numbers behind it,
 * and how long it took. Nothing here sends mail or changes data beyond its own
 * probe.
 */
final class HealthChecker
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const FAILED = 'failed';

    /** The cache key the scheduler touches every minute (see Console\Kernel). */
    public const SCHEDULER_HEARTBEAT = 'optitime.scheduler.heartbeat';

    public const CHECKS = ['database', 'cache', 'storage', 'queue', 'scheduler', 'generation', 'mail', 'app', 'backups'];

    /** How long history is kept (plan: 30 days). */
    public const KEEP_DAYS = 30;

    /**
     * Runs every check.
     *
     * @return list<array{name: string, status: string, code: string, params: array, duration_ms: int}>
     */
    public function run(): array
    {
        $results = [];
        foreach (self::CHECKS as $name) {
            $started = microtime(true);
            try {
                [$status, $code, $params] = $this->{'check'.Str::studly($name)}();
            } catch (\Throwable $e) {
                [$status, $code, $params] = [self::FAILED, 'error', ['error' => class_basename($e)]];
            }
            $results[] = [
                'name' => $name,
                'status' => $status,
                'code' => $code,
                'params' => $params,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        }

        return $results;
    }

    /** The worst status among the results. */
    public static function overall(array $results): string
    {
        $statuses = array_column($results, 'status');

        return in_array(self::FAILED, $statuses, true) ? self::FAILED
            : (in_array(self::WARNING, $statuses, true) ? self::WARNING : self::OK);
    }

    /** Runs the checks and keeps their results, then drops results past the keeping period. */
    public function record(): array
    {
        $results = $this->run();
        $now = now();
        foreach ($results as $r) {
            HealthCheckResult::query()->create([
                'check_name' => $r['name'],
                'status' => $r['status'],
                'message' => $r['code'],
                'meta' => ['params' => $r['params'], 'duration_ms' => $r['duration_ms']],
                'created_at' => $now,
            ]);
        }
        HealthCheckResult::query()->where('created_at', '<', $now->copy()->subDays(self::KEEP_DAYS))->delete();

        return $results;
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkDatabase(): array
    {
        $started = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $started) * 1000);
        $driver = DB::connection()->getDriverName();
        $version = rescue(fn () => DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION), '', false);

        return [$ms > 500 ? self::WARNING : self::OK, $ms > 500 ? 'slow' : 'ok', [
            'latency_ms' => $ms,
            'driver' => $driver,
            'version' => (string) $version,
        ]];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkCache(): array
    {
        $key = 'optitime.health.'.Str::random(8);
        Cache::put($key, 'ok', 30);
        $read = Cache::get($key);
        Cache::forget($key);

        return $read === 'ok'
            ? [self::OK, 'ok', ['driver' => (string) config('cache.default')]]
            : [self::FAILED, 'unreadable', ['driver' => (string) config('cache.default')]];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkStorage(): array
    {
        $dir = storage_path('app');
        $probe = $dir.DIRECTORY_SEPARATOR.'.health-'.Str::random(6);
        $writable = @file_put_contents($probe, 'ok') !== false;
        if ($writable) {
            @unlink($probe);
        }

        $free = @disk_free_space($dir);
        $total = @disk_total_space($dir);
        $percent = ($free !== false && $total) ? round($free / $total * 100, 1) : null;
        $params = [
            'free_bytes' => $free === false ? null : (int) $free,
            'total_bytes' => $total === false ? null : (int) $total,
            'free_percent' => $percent,
        ];

        if (! $writable) {
            return [self::FAILED, 'not_writable', $params];
        }
        if ($percent !== null && $percent < 2) {
            return [self::FAILED, 'disk_full', $params];
        }
        if ($percent !== null && $percent < 10) {
            return [self::WARNING, 'disk_low', $params];
        }

        return [self::OK, 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkQueue(): array
    {
        $driver = (string) config('queue.default');
        $failed = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count()
            : 0;
        $pending = null;
        $oldestMinutes = null;
        if ($driver === 'database' && Schema::hasTable('jobs')) {
            $pending = DB::table('jobs')->count();
            $oldest = DB::table('jobs')->min('created_at');
            $oldestMinutes = $oldest ? (int) floor((now()->timestamp - (int) $oldest) / 60) : null;
        }

        $params = ['driver' => $driver, 'failed_24h' => $failed, 'pending' => $pending, 'oldest_minutes' => $oldestMinutes];
        if ($oldestMinutes !== null && $oldestMinutes > 15) {
            return [self::WARNING, 'backlog', $params];
        }
        if ($failed > 0) {
            return [self::WARNING, 'failures', $params];
        }

        return [self::OK, $driver === 'sync' ? 'inline' : 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkScheduler(): array
    {
        $last = Cache::get(self::SCHEDULER_HEARTBEAT);
        if (! $last) {
            return [self::WARNING, 'never', ['last_run_at' => null]];
        }
        $minutes = (int) floor((now()->timestamp - (int) $last) / 60);
        $params = ['last_run_at' => now()->setTimestamp((int) $last)->toIso8601String(), 'minutes_ago' => $minutes];

        return $minutes > 5 ? [self::WARNING, 'stopped', $params] : [self::OK, 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkGeneration(): array
    {
        $staleMinutes = (int) SettingsService::value('scheduling.generation_stale_minutes');
        $stuck = ScheduleGenerationJob::query()
            ->where('status', 'running')
            ->where('started_at', '<', now()->subMinutes($staleMinutes))
            ->count();
        $waiting = ScheduleGenerationJob::query()
            ->where('status', 'queued')
            ->where('queued_at', '<', now()->subMinutes(5))
            ->count();
        $params = ['stuck' => $stuck, 'waiting' => $waiting, 'stale_minutes' => $staleMinutes];

        if ($stuck > 0) {
            return [self::WARNING, 'stuck', $params];
        }
        if ($waiting > 0) {
            return [self::WARNING, 'waiting', $params];
        }

        return [self::OK, 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkMail(): array
    {
        $mailer = (string) config('mail.default');
        $params = ['mailer' => $mailer];
        if (in_array($mailer, ['log', 'array'], true)) {
            // Codes (sign-up, password reset) are written to the log, not sent.
            return [app()->environment('production') ? self::FAILED : self::WARNING, 'not_sending', $params];
        }
        if ($mailer === 'smtp' && blank(config('mail.mailers.smtp.host'))) {
            return [self::FAILED, 'no_host', $params];
        }
        if (blank(config('mail.from.address'))) {
            return [self::WARNING, 'no_sender', $params];
        }

        return [self::OK, 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkApp(): array
    {
        $params = [
            'environment' => (string) app()->environment(),
            'debug' => (bool) config('app.debug'),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
        ];
        if (blank(config('app.key'))) {
            return [self::FAILED, 'no_key', $params];
        }
        if ($params['debug'] && app()->environment('production')) {
            // Error pages would show code and settings to anyone.
            return [self::WARNING, 'debug_in_production', $params];
        }

        return [self::OK, 'ok', $params];
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function checkBackups(): array
    {
        $schedule = (string) SettingsService::value('backups.schedule');
        $last = Backup::query()->where('status', Backup::COMPLETED)->max('finished_at');
        $days = $last ? (int) floor((now()->timestamp - strtotime((string) $last)) / 86400) : null;
        $params = ['schedule' => $schedule, 'last_at' => $last ? now()->parse((string) $last)->toIso8601String() : null, 'days_ago' => $days];

        if ($last === null) {
            return [self::WARNING, 'never', $params];
        }
        $limit = match ($schedule) {
            'daily' => 2,
            'weekly' => 8,
            default => 30,
        };

        return $days > $limit ? [self::WARNING, 'old', $params] : [self::OK, 'ok', $params];
    }
}

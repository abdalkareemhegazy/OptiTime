<?php

namespace App\Console;

use App\Services\System\HealthChecker;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Cache;

class Kernel extends ConsoleKernel
{
    


    protected function schedule(Schedule $schedule): void
    {
        // Each run watches the queue for most of its minute, so new jobs start
        // within seconds. The overlap lock expires after 10 minutes (the default
        // is 24 hours), so a crashed run cannot block generation for a day.
        $schedule
            ->command('schedule-generation:process --limit=3 --wait='.(int) config('optitime.generation.worker_seconds', 50))
            ->everyMinute()
            ->withoutOverlapping(10);

        // The health screen reads this to tell whether the scheduler runs at all.
        $schedule->call(fn () => Cache::put(HealthChecker::SCHEDULER_HEARTBEAT, now()->timestamp, now()->addDay()))
            ->everyMinute()
            ->name('scheduler-heartbeat');

        $schedule->command('system:health-check')->everyFiveMinutes()->withoutOverlapping(10);
        // Whether a backup is due is the backup setting's decision.
        $schedule->command('backups:scheduled')->hourly()->withoutOverlapping(120);
        $schedule->command('system:prune')->dailyAt('03:30');
    }

    


    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

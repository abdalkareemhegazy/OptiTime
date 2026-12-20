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
        // The regulations waiting in the knowledge base are read and embedded by the AI
        // service; a run watches most of its minute, so an upload is read within seconds.
        $schedule->command('ai:knowledge-index --wait=50')->everyMinute()->withoutOverlapping(15);
        // A window of someone's work opening, or about to close, is said once.
        $schedule->command('calendar:announce-windows')->everyMinute()->withoutOverlapping(5);
        // Teachers who have not handed in their week are reminded before its window closes.
        $schedule->command('availability:remind')->hourly()->withoutOverlapping(30);
        // A planned maintenance takes its room or equipment out of use when it starts.
        $schedule->command('maintenance:sync')->everyMinute()->withoutOverlapping(5);
        // A borrower is reminded of equipment due back tomorrow, and of what is late.
        $schedule->command('equipment:remind')->dailyAt('08:00')->withoutOverlapping(30);
        // Approved resource requests whose last sitting has gone by are fulfilled.
        $schedule->command('resource-requests:settle')->dailyAt('00:20')->withoutOverlapping(30);
        // Study rooms not checked in are released; bookings over are completed.
        $schedule->command('room-bookings:sync')->everyFiveMinutes()->withoutOverlapping(10);
        // The occupancy ledger: stale and missing days, and every open day nightly.
        $schedule->command('rooms:occupancy')->everyTenMinutes()->withoutOverlapping(30);
        $schedule->command('rooms:occupancy --refresh')->dailyAt('02:40')->withoutOverlapping(60);
        // The terms' dated sittings: those marked stale at once, every running term nightly.
        $schedule->command('class-sessions:build')->everyMinute()->withoutOverlapping(10);
        $schedule->command('class-sessions:build --refresh')->dailyAt('02:50')->withoutOverlapping(60);
        // Whether a backup is due is the backup setting's decision.
        $schedule->command('backups:scheduled')->hourly()->withoutOverlapping(120);
        $schedule->command('system:prune')->dailyAt('03:30');
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}

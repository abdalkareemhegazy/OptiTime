<?php

namespace App\Console\Commands;

use App\Models\Backup;
use App\Services\System\BackupService;
use App\Services\System\SettingsService;
use Illuminate\Console\Command;

/**
 * Takes the scheduled backup when one is due (plan: `RunBackupJob`).
 *
 * Runs every hour; the setting decides whether a backup is due (daily or
 * weekly, counted from the last scheduled one), so changing the setting takes
 * effect without touching the scheduler.
 */
class RunScheduledBackup extends Command
{
    protected $signature = 'backups:scheduled {--force : Take one now whatever the schedule says}';

    protected $description = 'Take the scheduled full backup when the backup setting says one is due';

    public function handle(BackupService $backups, SettingsService $settings): int
    {
        $schedule = (string) $settings->get('backups.schedule');
        if ($schedule === 'off' && ! $this->option('force')) {
            $this->line('Scheduled backups are off.');

            return self::SUCCESS;
        }

        $last = Backup::query()->where('trigger', 'scheduled')->where('status', Backup::COMPLETED)->max('started_at');
        $interval = $schedule === 'weekly' ? 7 * 24 * 60 : 24 * 60;
        // A little early is fine: the hourly run should not drift by an hour a day.
        $due = $last === null || now()->diffInMinutes(now()->parse((string) $last)) >= $interval - 30;
        if (! $due && ! $this->option('force')) {
            $this->line('No backup is due yet.');

            return self::SUCCESS;
        }

        $backup = $backups->create('full', null, 'scheduled');
        $this->line('Backup '.$backup->file_name.': '.$backup->status);

        return $backup->status === Backup::COMPLETED ? self::SUCCESS : self::FAILURE;
    }
}

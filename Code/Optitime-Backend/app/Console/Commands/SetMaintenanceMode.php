<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use Illuminate\Console\Command;

/**
 * Closing and opening the system from the server.
 *
 * The settings screen is the usual way; this is for when nobody can reach it
 * — a deployment gone wrong, or the last administrator locked out. It writes
 * the same settings, so the screens and the audit trail see the same thing.
 */
class SetMaintenanceMode extends Command
{
    protected $signature = 'system:maintenance
        {mode : on, off or status}
        {--minutes= : how long it is expected to last}
        {--ar= : the message in Arabic}
        {--en= : the message in English}';

    protected $description = 'Close the system for maintenance, open it again, or say how it stands';

    public function handle(SettingsService $settings, MaintenanceMode $maintenance): int
    {
        $mode = strtolower((string) $this->argument('mode'));
        if (! in_array($mode, ['on', 'off', 'status'], true)) {
            $this->error('The mode must be on, off or status.');

            return self::INVALID;
        }

        if ($mode === 'status') {
            $state = $maintenance->state();
            $this->line($state['active'] ? 'Closed for maintenance.' : ($state['scheduled'] ? 'A maintenance window is announced.' : 'Open.'));
            if ($state['ends_at']) {
                $this->line('Expected back: '.$state['ends_at']);
            }

            return self::SUCCESS;
        }

        $minutes = (int) $this->option('minutes');
        $values = $mode === 'on'
            ? [
                'maintenance.enabled' => true,
                'maintenance.starts_at' => null,
                'maintenance.ends_at' => $minutes > 0 ? now()->addMinutes($minutes)->toIso8601String() : null,
                'maintenance.message_ar' => (string) ($this->option('ar') ?? ''),
                'maintenance.message_en' => (string) ($this->option('en') ?? ''),
            ]
            : [
                'maintenance.enabled' => false,
                'maintenance.starts_at' => null,
                'maintenance.ends_at' => null,
            ];

        $changes = $settings->update('maintenance', $values, null);
        AuditLogger::log(null, 'maintenance.'.$mode, 'system_settings', 'maintenance', [
            'changes' => $changes,
            'by' => 'console',
        ]);

        $this->info($mode === 'on'
            ? 'The system is closed for maintenance; accounts that manage settings can still work.'
            : 'The system is open again.');

        return self::SUCCESS;
    }
}

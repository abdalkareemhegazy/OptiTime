<?php

namespace App\Actions\System;

use App\Exceptions\BusinessRuleException;
use App\Models\Backup;
use App\Models\Restore;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Identity\PermissionResolver;
use App\Services\System\BackupService;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Puts the system back to a backup (plan: `RestoreBackupAction`).
 *
 * Only while the system is closed for maintenance, and only after the caller
 * confirmed it is them (the route asks for step-up). A safety backup of the
 * present state is taken first, so a wrong restore can itself be undone.
 *
 * Every table in the archive is emptied and refilled from its rows, keeping
 * only the columns the table still has. Some tables are never touched:
 * the record of backups and restores (so this restore and its safety copy
 * survive it), the audit trail (append-only), the device sessions, the
 * queue, the cache and the health history. The maintenance switch is kept as
 * it is now, so a restore never reopens the system by itself.
 */
final class RestoreBackupAction
{
    /** Tables a restore leaves exactly as they are. */
    public const UNTOUCHED = [
        'migrations',
        'backups',
        'restores',
        'audit_logs',
        'personal_access_tokens',
        'failed_jobs',
        'jobs',
        'job_batches',
        'cache',
        'cache_locks',
        'sessions',
        'health_check_results',
        'login_attempts',
    ];

    private const CHUNK = 250;

    public function __construct(
        private readonly BackupService $backups,
        private readonly SettingsService $settings,
        private readonly MaintenanceMode $maintenance,
    ) {}

    public function __invoke(Backup $backup, User $actor, ?\DateTimeInterface $confirmedAt, ?string $notes = null): Restore
    {
        if (! $this->maintenance->isActive()) {
            throw BusinessRuleException::of('SYS_MAINTENANCE_REQUIRED', 409);
        }
        if (! $backup->isAvailable()) {
            throw BusinessRuleException::of('SYS_BACKUP_UNAVAILABLE', 409);
        }

        try {
            $zipBytes = $this->backups->readArchive($backup);
        } catch (\Throwable) {
            throw BusinessRuleException::of('SYS_BACKUP_DAMAGED', 422);
        }

        $workDir = storage_path('app/tmp/restore-'.Str::uuid());
        File::ensureDirectoryExists($workDir);
        $zipPath = $workDir.DIRECTORY_SEPARATOR.'archive.zip';
        file_put_contents($zipPath, $zipBytes);
        unset($zipBytes);

        $zip = new ZipArchive;
        $manifest = null;
        if ($zip->open($zipPath) === true) {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        }
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== BackupService::FORMAT
            || (int) ($manifest['version'] ?? 0) > BackupService::FORMAT_VERSION) {
            $zip->close();
            File::deleteDirectory($workDir);
            throw BusinessRuleException::of('SYS_BACKUP_DAMAGED', 422);
        }

        // A copy of how things are now, taken before anything changes.
        $safety = $this->backups->create($manifest['type'] === 'files' ? 'files' : 'full', $actor, 'pre_restore');
        if ($safety->status !== Backup::COMPLETED) {
            $zip->close();
            File::deleteDirectory($workDir);
            throw BusinessRuleException::of('SYS_BACKUP_FAILED', 500);
        }

        $restore = Restore::query()->create([
            'backup_id' => $backup->id,
            'safety_backup_id' => $safety->id,
            'status' => Restore::RUNNING,
            'initiated_by' => $actor->id,
            'confirmed_2fa_at' => $confirmedAt ?? now(),
            'started_at' => now(),
            'notes' => $notes,
        ]);

        try {
            $zip->extractTo($workDir);
            $zip->close();

            $report = ['tables' => 0, 'rows' => 0, 'skipped_tables' => [], 'files' => 0];
            if (in_array($manifest['type'], ['full', 'database'], true)) {
                $report = array_merge($report, $this->restoreTables($workDir, array_keys($manifest['tables'] ?? [])));
            }
            if (in_array($manifest['type'], ['full', 'files'], true)) {
                $report['files'] = $this->restoreFiles($workDir.DIRECTORY_SEPARATOR.'files');
            }

            $restore->forceFill([
                'status' => Restore::COMPLETED,
                'finished_at' => now(),
                'meta' => $report,
            ])->save();
        } catch (\Throwable $e) {
            report($e);
            $restore->forceFill([
                'status' => Restore::FAILED,
                'finished_at' => now(),
                'error' => Str::limit(class_basename($e).': '.$e->getMessage(), 1000),
            ])->save();
        } finally {
            File::deleteDirectory($workDir);
            $this->settings->forget();
            PermissionResolver::forget($actor);
        }

        return $restore->refresh();
    }

    /**
     * @param  list<string>  $tables
     * @return array{tables: int, rows: int, skipped_tables: list<string>}
     */
    private function restoreTables(string $dir, array $tables): array
    {
        $present = BackupService::tables();
        $maintenance = SystemSetting::query()->where('group', 'maintenance')->get()->map->getAttributes()->all();

        $restored = 0;
        $rows = 0;
        $skipped = [];

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                if (in_array($table, self::UNTOUCHED, true)) {
                    continue;
                }
                if (! in_array($table, $present, true)) {
                    $skipped[] = $table;

                    continue;
                }

                $columns = array_flip(Schema::getColumnListing($table));
                DB::table($table)->delete();

                $file = $dir.DIRECTORY_SEPARATOR.'data'.DIRECTORY_SEPARATOR.$table.'.jsonl';
                if (! is_file($file)) {
                    $restored++;

                    continue;
                }

                $batch = [];
                $handle = fopen($file, 'rb');
                while (($line = fgets($handle)) !== false) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $batch[] = array_intersect_key((array) json_decode($line, true), $columns);
                    if (count($batch) >= self::CHUNK) {
                        DB::table($table)->insert($batch);
                        $rows += count($batch);
                        $batch = [];
                    }
                }
                fclose($handle);
                if ($batch !== []) {
                    DB::table($table)->insert($batch);
                    $rows += count($batch);
                }
                $restored++;
            }

            // The maintenance switch stays as it is now.
            SystemSetting::query()->where('group', 'maintenance')->delete();
            foreach ($maintenance as $row) {
                DB::table('system_settings')->insert($row);
            }

            // Sessions and sign-in records of accounts the backup does not have.
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereNotIn('tokenable_id', DB::table('users')->select('id'))
                ->delete();
            DB::table('login_attempts')
                ->whereNotNull('user_id')
                ->whereNotIn('user_id', DB::table('users')->select('id'))
                ->update(['user_id' => null]);
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return ['tables' => $restored, 'rows' => $rows, 'skipped_tables' => $skipped];
    }

    private function restoreFiles(string $source): int
    {
        $disk = Storage::disk(BackupService::DISK);
        $target = $disk->path(BackupService::FILES_ROOT);
        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
        if (! is_dir($source)) {
            return 0;
        }
        File::copyDirectory($source, $target);

        return count(File::allFiles($target));
    }
}

<?php

namespace App\Services\System;

use App\Models\Backup;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Takes backups and reads them back (plan: `BackupService`, `RunBackupAction`).
 *
 * An archive is a zip holding:
 *  - `manifest.json`  what is inside, row counts per table, the format version;
 *  - `data/<table>.jsonl`  every row of every table, one JSON object per line,
 *    which is what a restore reads (it works on any database driver and
 *    tolerates a schema that gained or lost columns since);
 *  - `database.sql`  on MySQL, a dump the `mysql` client can load by hand;
 *  - `files/…`  the uploaded files, for a `files` or `full` backup.
 *
 * Archives live on the local disk under `backups/`, encrypted with the
 * application key when the setting asks for it, with a SHA-256 checksum of
 * the stored bytes so a damaged or altered archive is refused.
 */
final class BackupService
{
    public const FORMAT = 'optitime-backup';

    public const FORMAT_VERSION = 1;

    public const DISK = 'local';

    /** Where uploaded files live on the local disk (App\Services\System\FileStorageService). */
    public const FILES_ROOT = 'files';

    public function __construct(private readonly SettingsService $settings) {}

    /** Takes a backup now and keeps it. The record says whether it worked. */
    public function create(string $type, ?User $initiator, string $trigger = 'manual'): Backup
    {
        $now = now();
        $fileName = sprintf('optitime-%s-%s.zip', $type, $now->format('Y-m-d-His'));
        $backup = Backup::query()->create([
            'type' => $type,
            'trigger' => $trigger,
            'disk' => self::DISK,
            'file_name' => $fileName,
            'is_encrypted' => (bool) $this->settings->get('backups.encrypt'),
            'status' => Backup::RUNNING,
            'initiated_by' => $initiator?->id,
            'started_at' => $now,
        ]);

        $workDir = storage_path('app/tmp/backup-'.$backup->id);
        try {
            File::ensureDirectoryExists($workDir);
            $zipPath = $workDir.DIRECTORY_SEPARATOR.$fileName;
            $meta = $this->writeArchive($zipPath, $type, $initiator);

            $bytes = (string) file_get_contents($zipPath);
            if ($backup->is_encrypted) {
                $bytes = Crypt::encryptString($bytes);
            }
            $path = 'backups/'.$now->format('Y/m').'/'.$backup->id.'.'.($backup->is_encrypted ? 'enc' : 'zip');
            Storage::disk(self::DISK)->put($path, $bytes);

            $backup->forceFill([
                'path' => $path,
                'size_bytes' => strlen($bytes),
                'checksum_sha256' => hash('sha256', $bytes),
                'status' => Backup::COMPLETED,
                'meta' => $meta,
                'finished_at' => now(),
            ])->save();
        } catch (\Throwable $e) {
            report($e);
            $backup->forceFill([
                'status' => Backup::FAILED,
                'error' => Str::limit(class_basename($e).': '.$e->getMessage(), 1000),
                'finished_at' => now(),
            ])->save();
        } finally {
            File::deleteDirectory($workDir);
        }

        if ($backup->status === Backup::COMPLETED) {
            $this->prune();
        }

        return $backup->refresh();
    }

    /**
     * The archive's bytes as a plain zip, after checking they are the ones
     * that were stored.
     *
     * @throws \RuntimeException when the archive is missing, damaged or unreadable
     */
    public function readArchive(Backup $backup): string
    {
        if (! $backup->isAvailable() || ! Storage::disk($backup->disk ?: self::DISK)->exists($backup->path)) {
            throw new \RuntimeException('missing');
        }
        $bytes = (string) Storage::disk($backup->disk ?: self::DISK)->get($backup->path);
        if ($backup->checksum_sha256 && ! hash_equals($backup->checksum_sha256, hash('sha256', $bytes))) {
            throw new \RuntimeException('checksum');
        }

        return $backup->is_encrypted ? Crypt::decryptString($bytes) : $bytes;
    }

    /** Removes the archive from the server and the record with it. */
    public function delete(Backup $backup): void
    {
        if ($backup->path) {
            Storage::disk($backup->disk ?: self::DISK)->delete($backup->path);
        }
        $backup->delete();
    }

    /** Keeps the newest archives the setting allows; older ones are removed. */
    public function prune(): int
    {
        $keep = max(1, (int) $this->settings->get('backups.keep_last'));
        $old = Backup::query()
            ->where('status', Backup::COMPLETED)
            ->whereNotNull('path')
            ->orderByDesc('finished_at')
            ->get()
            ->slice($keep);

        foreach ($old as $backup) {
            $this->delete($backup);
        }

        return $old->count();
    }

    /** Tables a backup copies: every table, whatever the driver calls them. */
    public static function tables(): array
    {
        return collect(Schema::getTableListing())
            ->map(fn ($name) => (string) str($name)->afterLast('.'))
            ->filter(fn (string $name) => $name !== '' && ! str_starts_with($name, 'sqlite_'))
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> the manifest, which is also kept on the record */
    private function writeArchive(string $zipPath, string $type, ?User $initiator): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot create the archive.');
        }

        $manifest = [
            'format' => self::FORMAT,
            'version' => self::FORMAT_VERSION,
            'type' => $type,
            'created_at' => now()->toIso8601String(),
            'created_by' => $initiator?->id,
            'driver' => DB::connection()->getDriverName(),
            'tables' => [],
            'tables_count' => 0,
            'rows_count' => 0,
            'files_count' => 0,
        ];

        $dir = dirname($zipPath);
        if ($type === 'full' || $type === 'database') {
            foreach (self::tables() as $table) {
                $rows = $this->writeTable($table, $dir.DIRECTORY_SEPARATOR.'data-'.$table.'.jsonl');
                $zip->addFile($dir.DIRECTORY_SEPARATOR.'data-'.$table.'.jsonl', 'data/'.$table.'.jsonl');
                $manifest['tables'][$table] = $rows;
                $manifest['rows_count'] += $rows;
            }
            $manifest['tables_count'] = count($manifest['tables']);

            if ($manifest['driver'] === 'mysql') {
                $sqlPath = $dir.DIRECTORY_SEPARATOR.'database.sql';
                (new SqlDumper)->dump(array_keys($manifest['tables']), $sqlPath, $initiator);
                $zip->addFile($sqlPath, 'database.sql');
            }
        }

        if ($type === 'full' || $type === 'files') {
            $root = Storage::disk(self::DISK)->path(self::FILES_ROOT);
            if (is_dir($root)) {
                foreach (File::allFiles($root) as $file) {
                    $zip->addFile($file->getPathname(), 'files/'.str_replace('\\', '/', $file->getRelativePathname()));
                    $manifest['files_count']++;
                }
            }
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->close();

        return collect($manifest)->except(['format', 'tables'])->all() + ['tables' => $manifest['tables']];
    }

    private function writeTable(string $table, string $path): int
    {
        $handle = fopen($path, 'wb');
        $count = 0;
        try {
            foreach (DB::table($table)->cursor() as $row) {
                fwrite($handle, json_encode((array) $row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                $count++;
            }
        } finally {
            fclose($handle);
        }

        return $count;
    }
}

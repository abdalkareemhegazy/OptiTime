<?php

namespace App\Console\Commands;

use App\Services\System\Exports\ExportManager;
use App\Services\System\FileStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Daily clean-up: exports past their keeping period, uploads given to
 * nothing, the bytes of files deleted more than 30 days ago, and working
 * folders a crashed backup or restore left behind.
 */
class PruneSystemFiles extends Command
{
    protected $signature = 'system:prune';

    protected $description = 'Remove expired exports, uploads given to nothing, deleted files older than 30 days and stale working folders';

    public function handle(ExportManager $exports, FileStorageService $files): int
    {
        $expired = $exports->expire();
        $unclaimed = $files->dropUnclaimed();
        $purged = $files->purgeDeleted(30);

        $stale = 0;
        $tmp = storage_path('app/tmp');
        if (is_dir($tmp)) {
            foreach (File::directories($tmp) as $dir) {
                if (filemtime($dir) < now()->subDay()->timestamp) {
                    File::deleteDirectory($dir);
                    $stale++;
                }
            }
        }

        $this->line("Expired exports: $expired, unclaimed uploads: $unclaimed, purged files: $purged, stale folders: $stale");

        return self::SUCCESS;
    }
}

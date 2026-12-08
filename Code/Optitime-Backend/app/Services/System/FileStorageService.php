<?php

namespace App\Services\System;

use App\Exceptions\BusinessRuleException;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Keeps files and hands them out (plan: `FileStorageService`).
 *
 * An upload is accepted only when its extension is allowed, the bytes are
 * what the extension says (sniffed from the content), and it is under the
 * size limit — each refusal is `GEN_FILE_REJECTED` with the reason in
 * `details.reason`. A file is only ever served through a signed link that
 * lasts a few minutes.
 */
final class FileStorageService
{
    public const DISK = BackupService::DISK;

    public const LINK_MINUTES = 10;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @param  list<string>|null  $extensions  the allowed extensions, when a caller needs fewer than the setting
     */
    public function store(
        UploadedFile $upload,
        ?User $uploader,
        string $collection = 'attachment',
        ?Model $owner = null,
        ?array $extensions = null,
        string $visibility = 'private',
    ): StoredFile {
        $extension = strtolower((string) $upload->getClientOriginalExtension());
        // The type the bytes show, not what the name or the browser says.
        $sniffed = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath()) ?: '');
        $this->assertAcceptable($extension, $sniffed, (int) $upload->getSize(), $extensions);

        $id = (string) Str::uuid();
        $path = $this->pathFor($collection, $id, $extension);
        Storage::disk(self::DISK)->putFileAs(dirname($path), $upload, basename($path));

        return StoredFile::query()->create([
            'id' => $id,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $this->cleanName((string) $upload->getClientOriginalName(), $extension),
            'extension' => $extension,
            'mime_type' => FileRules::servedMime($extension),
            'size_bytes' => (int) $upload->getSize(),
            'checksum_sha256' => hash_file('sha256', $upload->getRealPath()),
            'fileable_type' => $owner?->getMorphClass(),
            'fileable_id' => $owner?->getKey(),
            'collection' => $collection,
            'visibility' => $visibility,
            'scan_status' => StoredFile::SCAN_SKIPPED,
            'uploaded_by' => $uploader?->id,
        ]);
    }

    /** Keeps bytes the system produced itself (an export, a template). */
    public function storeContents(string $bytes, string $name, ?User $owner, string $collection, ?Model $fileable = null): StoredFile
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $id = (string) Str::uuid();
        $path = $this->pathFor($collection, $id, $extension);
        Storage::disk(self::DISK)->put($path, $bytes);

        return StoredFile::query()->create([
            'id' => $id,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $this->cleanName($name, $extension),
            'extension' => $extension,
            'mime_type' => FileRules::servedMime($extension),
            'size_bytes' => strlen($bytes),
            'checksum_sha256' => hash('sha256', $bytes),
            'fileable_type' => $fileable?->getMorphClass(),
            'fileable_id' => $fileable?->getKey(),
            'collection' => $collection,
            'visibility' => 'private',
            'scan_status' => StoredFile::SCAN_CLEAN,
            'uploaded_by' => $owner?->id,
        ]);
    }

    public function contents(StoredFile $file): string
    {
        return (string) Storage::disk($file->disk ?: self::DISK)->get($file->path);
    }

    public function absolutePath(StoredFile $file): string
    {
        return Storage::disk($file->disk ?: self::DISK)->path($file->path);
    }

    /** A link that downloads the file without signing in, for a few minutes. */
    public function signedUrl(StoredFile $file, int $minutes = self::LINK_MINUTES): string
    {
        return URL::temporarySignedRoute('files.download', now()->addMinutes($minutes), ['id' => $file->id]);
    }

    public function response(StoredFile $file): StreamedResponse
    {
        $inline = in_array($file->extension, FileRules::INLINE, true);

        return Storage::disk($file->disk ?: self::DISK)->response(
            $file->path,
            $file->original_name,
            [
                'Content-Type' => $file->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    /** Moves the file out of reach; its bytes go when the prune command runs. */
    public function delete(StoredFile $file): void
    {
        $file->delete();
    }

    /** Removes the bytes of files deleted more than `$days` ago. */
    public function purgeDeleted(int $days = 30): int
    {
        $files = StoredFile::onlyTrashed()->where('deleted_at', '<', now()->subDays($days))->get();
        foreach ($files as $file) {
            Storage::disk($file->disk ?: self::DISK)->delete($file->path);
            $file->forceDelete();
        }

        return $files->count();
    }

    /**
     * @param  list<string>|null  $extensions
     *
     * @throws BusinessRuleException GEN_FILE_REJECTED
     */
    public function assertAcceptable(string $extension, string $sniffedMime, int $size, ?array $extensions = null): void
    {
        $allowed = array_map('strtolower', (array) $this->settings->get('files.allowed_extensions'));
        if ($extensions !== null) {
            $allowed = array_values(array_intersect($allowed, array_map('strtolower', $extensions))) ?: array_map('strtolower', $extensions);
        }
        $maxBytes = (int) $this->settings->get('files.max_upload_mb') * 1024 * 1024;

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw BusinessRuleException::of('GEN_FILE_REJECTED', 422, details: ['reason' => 'extension', 'allowed' => $allowed]);
        }
        if ($size <= 0 || $size > $maxBytes) {
            throw BusinessRuleException::of('GEN_FILE_REJECTED', 422, details: ['reason' => 'size', 'max_mb' => (int) $this->settings->get('files.max_upload_mb')]);
        }
        if (! FileRules::mimeMatches($extension, $sniffedMime)) {
            throw BusinessRuleException::of('GEN_FILE_REJECTED', 422, details: ['reason' => 'content']);
        }
    }

    private function pathFor(string $collection, string $id, string $extension): string
    {
        $collection = Str::slug($collection, '_') ?: 'attachment';

        return BackupService::FILES_ROOT.'/'.$collection.'/'.now()->format('Y/m').'/'.$id.($extension !== '' ? '.'.$extension : '');
    }

    /** A name safe to send back in a header, keeping Arabic letters. */
    private function cleanName(string $name, string $extension): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $base) ?? '';
        $base = trim(Str::limit(preg_replace('/\s+/u', ' ', $base) ?? '', 180, ''));

        return ($base !== '' ? $base : 'file').($extension !== '' ? '.'.$extension : '');
    }
}

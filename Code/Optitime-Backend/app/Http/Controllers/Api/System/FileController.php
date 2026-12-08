<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Services\AuditLogger;
use App\Services\System\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploading and fetching files (API reference §4: `/files`).
 *
 * Anyone signed in may upload into the general collections; a file is
 * visible to whoever uploaded it, and reached through a signed link that
 * lasts a few minutes. Modules that attach files to their records (requests,
 * applications, materials) decide who else may see them.
 */
class FileController extends Controller
{
    /** Collections a plain upload may go into; modules add their own. */
    public const UPLOAD_COLLECTIONS = ['attachment', 'import'];

    public function __construct(private readonly FileStorageService $files) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => 'required|file',
            'collection' => 'sometimes|string|in:'.implode(',', self::UPLOAD_COLLECTIONS),
        ]);

        $file = $this->files->store($data['file'], $request->user(), $data['collection'] ?? 'attachment');
        AuditLogger::log($request->user(), 'files.upload', StoredFile::class, $file->id, [
            'name' => $file->original_name,
            'size_bytes' => $file->size_bytes,
            'collection' => $file->collection,
        ], $request);

        return response()->json($this->present($file), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->present($this->visibleFile($request, $id)));
    }

    /** The signed link's target: no sign-in, the signature is the permission. */
    public function download(string $id): StreamedResponse
    {
        $file = StoredFile::query()->findOrFail($id);

        return $this->files->response($file);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $file = $this->visibleFile($request, $id);
        // A file that belongs to a record goes with the record, not on its own.
        if ($file->fileable_type !== null) {
            throw BusinessRuleException::of('GEN_CONFLICT', 409);
        }
        $this->files->delete($file);
        AuditLogger::log($request->user(), 'files.delete', StoredFile::class, $file->id, ['name' => $file->original_name], $request);

        return response()->json(['deleted' => true]);
    }

    private function visibleFile(Request $request, string $id): StoredFile
    {
        $file = StoredFile::query()->find($id);
        if ($file === null || (string) $file->uploaded_by !== (string) $request->user()->id) {
            throw BusinessRuleException::of('GEN_NOT_FOUND', 404);
        }

        return $file;
    }

    /** @return array<string, mixed> */
    private function present(StoredFile $file): array
    {
        return [
            'id' => $file->id,
            'original_name' => $file->original_name,
            'extension' => $file->extension,
            'mime_type' => $file->mime_type,
            'size_bytes' => $file->size_bytes,
            'collection' => $file->collection,
            'scan_status' => $file->scan_status,
            'created_at' => $file->created_at?->toIso8601String(),
            'url' => $this->files->signedUrl($file),
            'url_expires_at' => now()->addMinutes(FileStorageService::LINK_MINUTES)->toIso8601String(),
        ];
    }
}

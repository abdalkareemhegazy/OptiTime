<?php

namespace App\Http\Controllers\Api\System;

use App\Actions\System\RestoreBackupAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Models\Restore;
use App\Services\AuditLogger;
use App\Services\Identity\SessionService;
use App\Services\System\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Backups kept on the server, and restoring one (API reference §4:
 * `/admin/backups`, `/admin/backups/{id}/restore`).
 */
class BackupController extends Controller
{
    public function __construct(
        private readonly BackupService $backups,
        private readonly SessionService $sessions,
    ) {}

    public function index(): JsonResponse
    {
        $backups = Backup::query()
            ->with('initiator:id,full_name,name_en')
            ->orderByDesc('started_at')
            ->limit(200)
            ->get()
            ->map(fn (Backup $b) => $this->present($b));

        $restores = Restore::query()
            ->with(['initiator:id,full_name,name_en', 'backup:id,file_name,type,started_at'])
            ->orderByDesc('started_at')
            ->limit(50)
            ->get()
            ->map(fn (Restore $r) => [
                'id' => $r->id,
                'status' => $r->status,
                'backup' => $r->backup ? ['id' => $r->backup->id, 'file_name' => $r->backup->file_name, 'type' => $r->backup->type, 'started_at' => $r->backup->started_at?->toIso8601String()] : null,
                'safety_backup_id' => $r->safety_backup_id,
                'initiator' => $r->initiator ? ['id' => $r->initiator->id, 'full_name' => $r->initiator->full_name, 'name_en' => $r->initiator->name_en] : null,
                'started_at' => $r->started_at?->toIso8601String(),
                'finished_at' => $r->finished_at?->toIso8601String(),
                'notes' => $r->notes,
                'meta' => $r->meta,
                'failed' => $r->status === Restore::FAILED,
            ]);

        return response()->json(['backups' => $backups, 'restores' => $restores]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['sometimes', Rule::in(Backup::TYPES)]]);
        $backup = $this->backups->create($data['type'] ?? 'full', $request->user());

        AuditLogger::log($request->user(), 'backups.create', Backup::class, $backup->id, [
            'type' => $backup->type,
            'status' => $backup->status,
            'tables_count' => $backup->meta['tables_count'] ?? null,
            'rows_count' => $backup->meta['rows_count'] ?? null,
        ], $request);

        if ($backup->status !== Backup::COMPLETED) {
            throw BusinessRuleException::of('SYS_BACKUP_FAILED', 500, details: ['backup_id' => $backup->id]);
        }

        return response()->json($this->present($backup->load('initiator:id,full_name,name_en')), 201);
    }

    /** The archive as a plain zip (decrypted), after checking it is intact. */
    public function download(Request $request, string $id): Response
    {
        $backup = Backup::query()->findOrFail($id);
        try {
            $bytes = $this->backups->readArchive($backup);
        } catch (\Throwable) {
            throw BusinessRuleException::of('SYS_BACKUP_DAMAGED', 422);
        }

        AuditLogger::log($request->user(), 'backups.download', Backup::class, $backup->id, ['file_name' => $backup->file_name], $request);

        return response($bytes, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.$backup->file_name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $backup = Backup::query()->findOrFail($id);
        if ($backup->status === Backup::RUNNING) {
            throw BusinessRuleException::of('GEN_CONFLICT', 409);
        }
        $this->backups->delete($backup);
        AuditLogger::log($request->user(), 'backups.delete', Backup::class, $id, ['file_name' => $backup->file_name], $request);

        return response()->json(['deleted' => true]);
    }

    public function restore(Request $request, string $id, RestoreBackupAction $restore): JsonResponse
    {
        $data = $request->validate(['notes' => 'nullable|string|max:500']);
        $backup = Backup::query()->findOrFail($id);

        $result = $restore($backup, $request->user(), $this->sessions->steppedUpAt($request->user()), $data['notes'] ?? null);

        AuditLogger::log($request->user(), 'backups.restore', Backup::class, $backup->id, [
            'restore_id' => $result->id,
            'status' => $result->status,
            'safety_backup_id' => $result->safety_backup_id,
            'tables' => $result->meta['tables'] ?? null,
            'rows' => $result->meta['rows'] ?? null,
        ], $request);

        if ($result->status !== Restore::COMPLETED) {
            throw BusinessRuleException::of('SYS_RESTORE_FAILED', 500, details: ['restore_id' => $result->id, 'safety_backup_id' => $result->safety_backup_id]);
        }

        return response()->json([
            'id' => $result->id,
            'status' => $result->status,
            'safety_backup_id' => $result->safety_backup_id,
            'meta' => $result->meta,
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Backup $b): array
    {
        return [
            'id' => $b->id,
            'type' => $b->type,
            'trigger' => $b->trigger,
            'file_name' => $b->file_name,
            'size_bytes' => $b->size_bytes,
            'is_encrypted' => $b->is_encrypted,
            'status' => $b->status,
            'available' => $b->isAvailable(),
            'meta' => collect($b->meta ?? [])->except('tables')->all(),
            'initiator' => $b->initiator ? ['id' => $b->initiator->id, 'full_name' => $b->initiator->full_name, 'name_en' => $b->initiator->name_en] : null,
            'started_at' => $b->started_at?->toIso8601String(),
            'finished_at' => $b->finished_at?->toIso8601String(),
            'failed' => $b->status === Backup::FAILED,
        ];
    }
}

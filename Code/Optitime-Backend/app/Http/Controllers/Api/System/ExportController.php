<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Export;
use App\Services\AuditLogger;
use App\Services\System\Exports\ExportManager;
use App\Services\System\FileStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The export centre (API reference §4: `/exports`): each account sees the
 * files it asked for, and may ask only for lists it can already see.
 */
class ExportController extends Controller
{
    public function __construct(
        private readonly ExportManager $exports,
        private readonly FileStorageService $files,
    ) {}

    public function types(Request $request): JsonResponse
    {
        $definitions = ExportManager::definitions();

        return response()->json(array_map(fn (string $type) => [
            'type' => $type,
            'formats' => ExportManager::FORMATS,
            'filters' => $definitions[$type]['filters'],
            'columns' => $definitions[$type]['columns'],
        ], ExportManager::typesFor($request->user())));
    }

    public function index(Request $request): JsonResponse
    {
        $this->exports->expire();

        return response()->json(
            Export::query()
                ->where('created_by', $request->user()->id)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(fn (Export $e) => $this->present($e))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(ExportManager::definitions()))],
            'format' => ['sometimes', Rule::in(ExportManager::FORMATS)],
            'params' => 'sometimes|array',
            'params.*' => 'nullable|string|max:100',
        ]);

        $export = $this->exports->create($data['type'], $data['format'] ?? 'xlsx', $data['params'] ?? [], $request->user());
        AuditLogger::log($request->user(), 'exports.create', Export::class, $export->id, [
            'number' => $export->number,
            'type' => $export->type,
            'format' => $export->format,
            'rows' => $export->rows_count,
            'status' => $export->status,
        ], $request);

        if ($export->status !== Export::READY) {
            throw BusinessRuleException::of('EXP_FAILED', 500, details: ['export_id' => $export->id]);
        }

        return response()->json($this->present($export), 201);
    }

    /** A fresh signed link to the file, while it is kept. */
    public function download(Request $request, string $id): JsonResponse
    {
        $export = $this->own($request, $id);
        if ($export->status === Export::EXPIRED || ($export->expires_at && $export->expires_at->isPast())) {
            throw BusinessRuleException::of('EXP_EXPIRED', 410);
        }
        if (! $export->isDownloadable() || ! $export->file) {
            throw BusinessRuleException::of('EXP_NOT_READY', 409);
        }

        return response()->json(['url' => $this->files->signedUrl($export->file), 'file_name' => $export->file->original_name]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $export = $this->own($request, $id);
        if ($export->file) {
            $this->files->delete($export->file);
        }
        $export->delete();

        return response()->json(['deleted' => true]);
    }

    private function own(Request $request, string $id): Export
    {
        $export = Export::query()->with('file')->find($id);
        if ($export === null || (string) $export->created_by !== (string) $request->user()->id) {
            throw BusinessRuleException::of('GEN_NOT_FOUND', 404);
        }

        return $export;
    }

    /** @return array<string, mixed> */
    private function present(Export $e): array
    {
        return [
            'id' => $e->id,
            'number' => $e->number,
            'type' => $e->type,
            'format' => $e->format,
            'params' => $e->params ?? [],
            'status' => $e->status,
            'rows_count' => $e->rows_count,
            'downloadable' => $e->isDownloadable(),
            'expires_at' => $e->expires_at?->toIso8601String(),
            'created_at' => $e->created_at?->toIso8601String(),
            'finished_at' => $e->finished_at?->toIso8601String(),
        ];
    }
}

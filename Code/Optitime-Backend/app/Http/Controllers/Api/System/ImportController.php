<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Import;
use App\Services\AuditLogger;
use App\Services\System\FileStorageService;
use App\Services\System\Imports\ImportManager;
use App\Services\System\Imports\ImportTemplates;
use App\Services\System\NumberSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The import centre (API reference §4: `/imports`): upload → map columns →
 * check → import → report.
 *
 * Opening the centre needs `imports.manage`; each kind of import also needs
 * the permission that creates its records by hand (students need
 * `users.create`, courses `courses.create`, …).
 */
class ImportController extends Controller
{
    public function __construct(
        private readonly ImportManager $imports,
        private readonly FileStorageService $files,
        private readonly NumberSequenceService $numbers,
    ) {}

    /** The kinds of import this account may run, with their columns. */
    public function types(Request $request): JsonResponse
    {
        return response()->json(array_map(function (string $type) {
            $importer = ImportManager::importer($type);

            return [
                'type' => $type,
                'update_supported' => $importer->supportsUpdate(),
                'fields' => collect($importer->fields())->map(fn (array $f, string $key) => [
                    'key' => $key,
                    'required' => (bool) ($f['required'] ?? false),
                    'options' => $f['options'] ?? null,
                    'example' => $f['example'] ?? null,
                ])->values(),
            ];
        }, ImportManager::typesFor($request->user())));
    }

    public function index(): JsonResponse
    {
        return response()->json(
            Import::query()
                ->with(['creator:id,full_name,name_en', 'file:id,original_name,size_bytes'])
                ->orderByDesc('created_at')
                ->limit(100)
                ->get()
                ->map(fn (Import $i) => $this->present($i, false))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|string|in:'.implode(',', array_keys(ImportManager::IMPORTERS)),
            'file' => 'required|file',
        ]);
        $this->assertCanImport($request, $data['type']);

        $file = $this->files->store($data['file'], $request->user(), 'import', extensions: ['xlsx', 'csv']);
        $import = Import::query()->create([
            'number' => $this->numbers->next('import'),
            'type' => $data['type'],
            'file_id' => $file->id,
            'status' => Import::UPLOADED,
            'created_by' => $request->user()->id,
        ]);
        $file->forceFill(['fileable_type' => $import->getMorphClass(), 'fileable_id' => $import->id])->save();

        try {
            $analysis = $this->imports->analyse($import, ImportTemplates::labelIndex($data['type']));
        } catch (BusinessRuleException $e) {
            $import->forceFill(['status' => Import::FAILED, 'finished_at' => now()])->save();
            throw $e;
        }

        AuditLogger::log($request->user(), 'imports.upload', Import::class, $import->id, [
            'number' => $import->number,
            'type' => $import->type,
            'rows' => $import->total_rows,
        ], $request);

        return response()->json($this->present($import->refresh()) + [
            'preview' => $analysis['preview'],
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->present($this->find($request, $id)));
    }

    /** Sets the column mapping and options, and checks every row. */
    public function mapping(Request $request, string $id): JsonResponse
    {
        $import = $this->find($request, $id);
        if (! $import->isOpen()) {
            throw BusinessRuleException::of('IMP_CLOSED', 409);
        }
        $fields = array_keys(ImportManager::importer($import->type)->fields());
        $columns = count($import->headers ?? []);
        $data = $request->validate([
            'mapping' => 'required|array',
            'mapping.*' => 'nullable|integer|min:0|max:'.max(0, $columns - 1),
            'options' => 'sometimes|array',
            'options.on_existing' => 'sometimes|in:skip,update',
            'options.mode' => 'sometimes|in:valid_only,all_or_nothing',
        ]);
        $mapping = array_intersect_key($data['mapping'], array_flip($fields)) + array_fill_keys($fields, null);
        $used = array_filter($mapping, fn ($v) => $v !== null);
        if (count($used) !== count(array_unique($used))) {
            throw BusinessRuleException::of('IMP_MAPPING_DUPLICATE', 422);
        }

        $options = [
            'on_existing' => $data['options']['on_existing'] ?? 'skip',
            'mode' => $data['options']['mode'] ?? 'valid_only',
        ];
        $this->imports->validate($import, $mapping, $options);

        return response()->json($this->present($import->refresh()));
    }

    public function commit(Request $request, string $id): JsonResponse
    {
        $import = $this->find($request, $id);
        $this->assertCanImport($request, $import->type);
        if (($import->valid_rows ?? 0) === 0) {
            throw BusinessRuleException::of('IMP_NO_VALID_ROWS', 422);
        }

        $import = $this->imports->commit($import, $request->user());
        AuditLogger::log($request->user(), 'imports.commit', Import::class, $import->id, [
            'number' => $import->number,
            'type' => $import->type,
            'status' => $import->status,
            'created' => $import->imported_rows,
            'updated' => $import->updated_rows,
            'skipped' => $import->skipped_rows,
            'failed' => $import->failed_rows,
        ], $request);

        return response()->json($this->present($import));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $import = $this->find($request, $id);
        if (! $import->isOpen()) {
            throw BusinessRuleException::of('IMP_CLOSED', 409);
        }
        $import->forceFill(['status' => Import::CANCELLED, 'finished_at' => now()])->save();

        return response()->json($this->present($import));
    }

    /** The problems as a spreadsheet, in the request's language. */
    public function errors(Request $request, string $id): Response
    {
        $import = $this->find($request, $id);
        $bytes = ImportTemplates::errorReport($import);

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$import->number.'-errors.xlsx"',
        ]);
    }

    /** An empty workbook with the right columns, instructions and allowed values. */
    public function template(Request $request, string $type): Response
    {
        $this->assertCanImport($request, $type);
        $bytes = ImportTemplates::template($type);

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="optitime-'.$type.'-template.xlsx"',
        ]);
    }

    private function find(Request $request, string $id): Import
    {
        $import = Import::query()->with(['creator:id,full_name,name_en', 'file:id,original_name,size_bytes'])->find($id);
        if ($import === null) {
            throw BusinessRuleException::of('GEN_NOT_FOUND', 404);
        }
        $this->assertCanImport($request, $import->type);

        return $import;
    }

    private function assertCanImport(Request $request, string $type): void
    {
        if (! array_key_exists($type, ImportManager::IMPORTERS)) {
            throw BusinessRuleException::of('IMP_TYPE_UNKNOWN', 404);
        }
        $permission = ImportManager::importer($type)->permission();
        if (! $request->user()->canPermission($permission)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => $permission]);
        }
    }

    /** @return array<string, mixed> */
    private function present(Import $i, bool $withErrors = true): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'type' => $i->type,
            'status' => $i->status,
            'file' => $i->file ? ['id' => $i->file->id, 'original_name' => $i->file->original_name, 'size_bytes' => $i->file->size_bytes] : null,
            'headers' => $i->headers ?? [],
            'mapping' => $i->column_mapping ?? [],
            'options' => $i->options ?? ['on_existing' => 'skip', 'mode' => 'valid_only'],
            'total_rows' => $i->total_rows,
            'valid_rows' => $i->valid_rows,
            'imported_rows' => $i->imported_rows,
            'updated_rows' => $i->updated_rows,
            'skipped_rows' => $i->skipped_rows,
            'failed_rows' => $i->failed_rows,
            'errors_count' => count($i->errors ?? []),
            'errors' => $withErrors ? array_slice($i->errors ?? [], 0, 200) : [],
            'creator' => $i->creator ? ['id' => $i->creator->id, 'full_name' => $i->creator->full_name, 'name_en' => $i->creator->name_en] : null,
            'created_at' => $i->created_at?->toIso8601String(),
            'started_at' => $i->started_at?->toIso8601String(),
            'finished_at' => $i->finished_at?->toIso8601String(),
        ];
    }
}

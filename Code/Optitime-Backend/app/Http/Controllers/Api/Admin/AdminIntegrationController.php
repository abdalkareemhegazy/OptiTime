<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\AuditLogger;
use App\Services\Integrations\IntegrationCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The systems this one talks to (API reference §4:
 * `GET/PUT /admin/integrations/{key}` and `POST …/test`).
 *
 * What goes out never includes a secret: the screen is told which secrets are
 * set, not what they are, and a secret left untouched on the screen keeps the
 * one already stored.
 */
class AdminIntegrationController extends Controller
{
    public function index(): JsonResponse
    {
        $stored = Integration::query()->get()->keyBy('key');

        $rows = [];
        foreach (IntegrationCatalogue::all() as $key => $shape) {
            $row = $stored->get($key);
            $rows[] = $this->toArray($key, $row, $shape);
        }

        return response()->json(['integrations' => $rows]);
    }

    public function show(string $key): JsonResponse
    {
        $this->ensureKnown($key);
        $row = Integration::query()->find($key);

        return response()->json($this->toArray($key, $row, IntegrationCatalogue::all()[$key]));
    }

    public function update(Request $request, string $key): JsonResponse
    {
        $this->ensureKnown($key);

        $data = $request->validate([
            'driver' => ['required', 'string', 'max:40'],
            'is_enabled' => ['nullable', 'boolean'],
            'config' => ['nullable', 'array'],
        ]);

        if (! IntegrationCatalogue::allowsDriver($key, $data['driver'])) {
            throw ValidationException::withMessages([
                'driver' => __('validation.in', ['attribute' => 'driver']),
            ]);
        }

        $row = Integration::query()->firstOrNew(['key' => $key]);
        $merged = IntegrationCatalogue::mergeConfig($key, (array) ($data['config'] ?? []), $row->config());

        // A switched-off integration may be half filled in — it is being
        // prepared. One that is on has to be complete, or it will fail at the
        // moment somebody needs it.
        $enabled = (bool) ($data['is_enabled'] ?? false);
        if ($enabled && $merged['missing'] !== []) {
            throw ValidationException::withMessages(
                collect($merged['missing'])
                    ->mapWithKeys(fn (string $field) => [
                        "config.{$field}" => __('validation.required', ['attribute' => $field]),
                    ])
                    ->all()
            );
        }

        $row->fill([
            'key' => $key,
            'driver' => $data['driver'],
            'is_enabled' => $enabled,
            'updated_by' => $request->user()?->id,
        ]);
        $row->setConfig($merged['config']);
        $row->save();

        AuditLogger::log(
            $request->user(),
            'integrations.update',
            Integration::class,
            $key,
            // The settings themselves are not written to the trail: they hold
            // passwords, and the trail is read by more people than this screen.
            ['driver' => $data['driver'], 'is_enabled' => $enabled],
            $request,
        );

        return response()->json($this->toArray($key, $row->fresh(), IntegrationCatalogue::all()[$key]));
    }

    public function test(Request $request, string $key): JsonResponse
    {
        $this->ensureKnown($key);
        $row = Integration::query()->find($key);
        if ($row === null) {
            return response()->json([
                'result' => 'failed',
                'message' => 'This integration has not been set up yet.',
            ], 422);
        }

        $answer = IntegrationCatalogue::test($row);
        $row->forceFill([
            'last_tested_at' => now(),
            'last_test_result' => $answer['result'],
            'last_test_message' => $answer['message'],
        ])->save();

        AuditLogger::log(
            $request->user(),
            'integrations.test',
            Integration::class,
            $key,
            ['result' => $answer['result']],
            $request,
        );

        return response()->json($answer + [
            'integration' => $this->toArray($key, $row->fresh(), IntegrationCatalogue::all()[$key]),
        ]);
    }

    private function ensureKnown(string $key): void
    {
        abort_unless(IntegrationCatalogue::isKnown($key), 404);
    }

    /** @param  array{drivers: list<string>, fields: array<string, array{secret: bool, required: bool}>}  $shape */
    private function toArray(string $key, ?Integration $row, array $shape): array
    {
        return [
            'key' => $key,
            'driver' => (string) ($row?->driver ?? $shape['drivers'][0]),
            'drivers' => $shape['drivers'],
            'fields' => $shape['fields'],
            'is_enabled' => (bool) ($row?->is_enabled ?? false),
            'config' => IntegrationCatalogue::maskConfig($key, $row?->config() ?? []),
            'last_tested_at' => $row?->last_tested_at?->toIso8601String(),
            'last_test_result' => $row?->last_test_result,
            'last_test_message' => $row?->last_test_message,
            'configured' => $row !== null,
        ];
    }
}

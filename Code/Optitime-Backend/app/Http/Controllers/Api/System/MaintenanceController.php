<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Closing the system for maintenance, now or in an announced window
 * (API reference §4: `POST /admin/maintenance`).
 */
class MaintenanceController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly MaintenanceMode $maintenance,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json($this->maintenance->state());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            // on = closed now until switched off; window = closed between the two times; off = open.
            'mode' => 'required|in:on,window,off',
            'starts_at' => 'required_if:mode,window|nullable|date',
            'ends_at' => array_values(array_filter([
                'nullable',
                'date',
                'after:now',
                $request->filled('starts_at') ? 'after:starts_at' : null,
            ])),
            'message_ar' => 'nullable|string|max:500',
            'message_en' => 'nullable|string|max:500',
        ]);

        $values = match ($data['mode']) {
            'on' => [
                'maintenance.enabled' => true,
                'maintenance.starts_at' => null,
                'maintenance.ends_at' => $data['ends_at'] ?? null,
            ],
            'window' => [
                'maintenance.enabled' => false,
                'maintenance.starts_at' => $data['starts_at'],
                'maintenance.ends_at' => $data['ends_at'] ?? null,
            ],
            'off' => [
                'maintenance.enabled' => false,
                'maintenance.starts_at' => null,
                'maintenance.ends_at' => null,
            ],
        };
        if ($data['mode'] !== 'off') {
            $values['maintenance.message_ar'] = $data['message_ar'] ?? null;
            $values['maintenance.message_en'] = $data['message_en'] ?? null;
        }

        $changes = $this->settings->update('maintenance', $values, $request->user());
        AuditLogger::log($request->user(), 'maintenance.'.$data['mode'], 'system_settings', 'maintenance', ['changes' => $changes], $request);

        return response()->json($this->maintenance->state());
    }
}

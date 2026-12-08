<?php

namespace App\Http\Controllers\Api\System;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Identity\SessionService;
use App\Services\System\SettingsCatalogue;
use App\Services\System\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The settings screen: every group with its settings, and saving one group
 * (API reference §4: `/admin/settings`).
 *
 * Saving the security or backup group asks the editor to confirm it is them
 * first, since those settings decide how accounts and data are protected.
 */
class SettingController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SessionService $sessions,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'groups' => array_map(fn (string $group) => $this->presentGroup($group), SettingsCatalogue::GROUPS),
        ]);
    }

    public function show(string $group): JsonResponse
    {
        $this->assertEditableGroup($group);

        return response()->json($this->presentGroup($group));
    }

    public function update(Request $request, string $group): JsonResponse
    {
        $this->assertEditableGroup($group);
        $data = $request->validate(['values' => 'required|array|min:1']);

        if (in_array($group, SettingsCatalogue::STEP_UP_GROUPS, true)) {
            $this->sessions->assertSteppedUp($request->user());
        }

        $changes = $this->settings->update($group, $data['values'], $request->user());
        if ($changes !== []) {
            AuditLogger::log($request->user(), 'settings.update', 'system_settings', $group, ['group' => $group, 'changes' => $changes], $request);
        }

        return response()->json($this->presentGroup($group) + ['changed' => array_keys($changes)]);
    }

    /** Puts a group, or some of its settings, back on the defaults. */
    public function reset(Request $request, string $group): JsonResponse
    {
        $this->assertEditableGroup($group);
        $data = $request->validate(['keys' => 'sometimes|array', 'keys.*' => 'string']);

        if (in_array($group, SettingsCatalogue::STEP_UP_GROUPS, true)) {
            $this->sessions->assertSteppedUp($request->user());
        }

        $changes = $this->settings->reset($group, $data['keys'] ?? []);
        if ($changes !== []) {
            AuditLogger::log($request->user(), 'settings.reset', 'system_settings', $group, ['group' => $group, 'changes' => $changes], $request);
        }

        return response()->json($this->presentGroup($group) + ['changed' => array_keys($changes)]);
    }

    /** @return array<string, mixed> */
    private function presentGroup(string $group): array
    {
        return [
            'group' => $group,
            'step_up' => in_array($group, SettingsCatalogue::STEP_UP_GROUPS, true),
            'settings' => $this->settings->describe($group),
        ];
    }

    private function assertEditableGroup(string $group): void
    {
        if (! in_array($group, SettingsCatalogue::GROUPS, true)) {
            throw BusinessRuleException::of('GEN_NOT_FOUND', 404);
        }
    }
}

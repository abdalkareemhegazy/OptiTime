<?php

namespace App\Http\Controllers\Api\System;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Specialization;
use App\Services\System\MaintenanceMode;
use App\Services\System\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Reference data (API reference §4: `/lookups`, and the public status the
 * sign-in page reads).
 *
 * `/lookups` answers with an `ETag`; a caller that sends it back in
 * `If-None-Match` gets `304` and keeps what it has.
 */
class LookupController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly MaintenanceMode $maintenance,
    ) {}

    /** What anyone may know before signing in: public settings and maintenance. */
    public function status(): JsonResponse
    {
        return response()->json([
            'settings' => $this->settings->publicValues(),
            'maintenance' => $this->maintenance->state(),
            'server_time' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): JsonResponse|Response
    {
        $data = [
            'settings' => $this->settings->publicValues(),
            'faculties' => Faculty::query()->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en', 'color', 'is_active']),
            'departments' => Department::query()->orderBy('code')->get(['id', 'faculty_id', 'code', 'name_ar', 'name_en', 'is_active']),
            'specializations' => Specialization::query()->orderBy('code')->get(['id', 'code', 'name_ar', 'name_en', 'is_active']),
            'semesters' => Semester::query()->orderByDesc('start_date')->get(['id', 'code', 'name', 'academic_year', 'start_date', 'end_date', 'is_active']),
            'roles' => Role::query()->orderBy('name_en')->get(['id', 'code', 'name_ar', 'name_en', 'scope_level', 'sidebar_color', 'is_active']),
        ];

        $etag = '"'.sha1((string) json_encode($data)).'"';
        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304)->header('ETag', $etag);
        }

        return response()->json($data)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'private, no-cache');
    }
}

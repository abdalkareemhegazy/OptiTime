<?php

namespace App\Http\Controllers\Api\Identity;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The interface language and theme, kept on the account so they follow the
 * person from one device to the next instead of living in one browser.
 */
class PreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(['locale', 'theme']));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['sometimes', Rule::in(['ar', 'en'])],
            'theme' => ['sometimes', Rule::in(['light', 'dark', 'system'])],
        ]);

        $user = $request->user();
        $before = $user->only(array_keys($data));
        $user->fill($data)->save();

        if ($before !== $user->only(array_keys($data))) {
            AuditLogger::changed('profile.preferences_update', $user, $user->id, $before, $user->only(array_keys($data)), $user, $request);
        }

        return response()->json($user->only(['locale', 'theme']));
    }
}

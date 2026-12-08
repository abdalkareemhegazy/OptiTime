<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserDeviceToken;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationDeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fcm_token' => 'required|string|min:20',
            'device_label' => 'nullable|string|max:80',
            'platform' => 'nullable|string|max:30',
        ]);

        $hash = hash('sha256', $data['fcm_token']);

        // A browser belongs to whoever is signed in on it. Leaving the token on
        // previous accounts made one device receive other users' notifications,
        // and several copies of any event sent to more than one of them.
        UserDeviceToken::query()
            ->where('fcm_token_sha256', $hash)
            ->where('user_id', '!=', (string) $request->user()->id)
            ->delete();

        $row = UserDeviceToken::query()->updateOrCreate(
            [
                'user_id' => (string) $request->user()->id,
                'fcm_token_sha256' => $hash,
            ],
            [
                'fcm_token' => $data['fcm_token'],
                'device_label' => $data['device_label'] ?? null,
                'platform' => $data['platform'] ?? null,
                'last_seen_at' => now(),
            ]
        );

        // The token itself is a credential and never reaches the trail; which
        // device was registered, and when, is what an administrator needs.
        AuditLogger::record(
            action: 'notifications.device_registered',
            user: $request->user(),
            entity: UserDeviceToken::class,
            entityId: $row->getKey(),
            payload: [
                'device_label' => $data['device_label'] ?? null,
                'platform' => $data['platform'] ?? null,
            ],
            request: $request,
            subject: (string) ($data['device_label'] ?? $data['platform'] ?? ''),
        );

        return response()->json($row, 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fcm_token' => 'required|string|min:20',
        ]);

        $removed = UserDeviceToken::query()
            ->where('user_id', (string) $request->user()->id)
            ->where('fcm_token_sha256', hash('sha256', $data['fcm_token']))
            ->delete();

        if ($removed > 0) {
            AuditLogger::record(
                action: 'notifications.device_removed',
                user: $request->user(),
                entity: UserDeviceToken::class,
                payload: ['removed' => $removed],
                request: $request,
            );
        }

        return response()->json(['deleted' => true]);
    }
}

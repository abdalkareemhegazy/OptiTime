<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Services\AuditLogger;
use App\Services\Integrations\ApiKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Keys for the systems outside this one (API reference §4:
 * `GET/POST/DELETE /admin/api-keys`).
 *
 * The key itself is in the answer to the call that made it and nowhere else
 * ever again. Deleting is revoking: a key that has been used belongs in the
 * record of what called in.
 */
class AdminApiKeyController extends Controller
{
    public function index(): JsonResponse
    {
        $keys = ApiKey::query()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ApiKey $key) => ApiKeyService::toArray($key))
            ->values()
            ->all();

        return response()->json(['keys' => $keys, 'scopes' => ApiKeyService::SCOPES]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(ApiKeyService::SCOPES)],
            'allowed_ips' => ['nullable', 'array', 'max:20'],
            'allowed_ips.*' => ['string', 'ip'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $issued = ApiKeyService::issue(
            name: $data['name'],
            scopes: $data['scopes'],
            allowedIps: $data['allowed_ips'] ?? [],
            expiresAt: $data['expires_at'] ?? null,
            createdBy: $request->user()?->id,
        );

        AuditLogger::log(
            $request->user(),
            'api_keys.create',
            ApiKey::class,
            $issued['model']->id,
            ['name' => $data['name'], 'scopes' => $data['scopes']],
            $request,
        );

        return response()->json([
            'key' => ApiKeyService::toArray($issued['model']),
            // Shown once. There is no way to see it again, by design.
            'secret' => $issued['secret'],
        ], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $key = ApiKey::query()->findOrFail($id);
        if (! $key->isRevoked()) {
            $key->forceFill(['revoked_at' => now()])->save();
            AuditLogger::log(
                $request->user(),
                'api_keys.revoke',
                ApiKey::class,
                $key->id,
                ['name' => $key->name],
                $request,
            );
        }

        return response()->json(['key' => ApiKeyService::toArray($key->fresh())]);
    }
}

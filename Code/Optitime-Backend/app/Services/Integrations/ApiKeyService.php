<?php

namespace App\Services\Integrations;

use App\Models\ApiKey;
use Illuminate\Support\Str;

/**
 * Making and checking the keys outside systems call in with.
 *
 * A key is shown once, when it is made, and never again: what is stored is a
 * hash, so a stolen database is not a set of working keys. The hash is a plain
 * SHA-256 rather than a password hash, because a key is 32 random bytes — it
 * has nothing to guess — and a lookup has to be one indexed query.
 */
final class ApiKeyService
{
    /** So a person can see at a glance that a key belongs to this system. */
    public const PREFIX = 'ot_';

    /** What a key may be allowed to do. Anything else is refused. */
    public const SCOPES = [
        'attendance.push',
        'schedule.read',
        'lookups.read',
    ];

    /**
     * A new key, and the one and only time its text exists.
     *
     * @param  list<string>  $scopes
     * @param  list<string>  $allowedIps
     * @return array{model: ApiKey, secret: string}
     */
    public static function issue(
        string $name,
        array $scopes,
        array $allowedIps = [],
        ?string $expiresAt = null,
        ?string $createdBy = null,
    ): array {
        $secret = self::PREFIX.Str::random(40);

        $model = ApiKey::query()->create([
            'name' => $name,
            // Enough to recognise, not enough to use.
            'key_prefix' => substr($secret, 0, 11),
            'key_hash' => hash('sha256', $secret),
            'scopes' => array_values(array_intersect($scopes, self::SCOPES)),
            'allowed_ips' => array_values(array_filter(array_map('trim', $allowedIps))),
            'expires_at' => $expiresAt,
            'created_by' => $createdBy,
        ]);

        return ['model' => $model, 'secret' => $secret];
    }

    /**
     * The key behind a piece of text, if it is one that may still be used.
     *
     * Returns null for anything that is not a live key: unknown, revoked,
     * expired. The caller is told no more than "this will not do", because
     * saying which of the three would help somebody probing for a valid key.
     */
    public static function resolve(?string $secret): ?ApiKey
    {
        $secret = trim((string) $secret);
        if ($secret === '' || ! str_starts_with($secret, self::PREFIX)) {
            return null;
        }

        $key = ApiKey::query()->where('key_hash', hash('sha256', $secret))->first();

        return $key !== null && $key->isUsable() ? $key : null;
    }

    /** The key as the screen shows it: everything but the secret. */
    public static function toArray(ApiKey $key): array
    {
        return [
            'id' => (string) $key->id,
            'name' => (string) $key->name,
            'key_prefix' => (string) $key->key_prefix,
            'scopes' => $key->scopes ?? [],
            'allowed_ips' => $key->allowed_ips ?? [],
            'last_used_at' => $key->last_used_at?->toIso8601String(),
            'expires_at' => $key->expires_at?->toIso8601String(),
            'revoked_at' => $key->revoked_at?->toIso8601String(),
            'is_usable' => $key->isUsable(),
            'created_at' => $key->created_at?->toIso8601String(),
        ];
    }
}

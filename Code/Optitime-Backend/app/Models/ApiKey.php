<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A key something outside this system calls in with.
 *
 * The key itself is never here: only its hash, and the few characters that let
 * a person tell one key from another. Revoking is a timestamp rather than a
 * delete, because a key that has been used belongs in the record of what
 * called in even after it is switched off.
 */
class ApiKey extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'name', 'key_prefix', 'key_hash', 'scopes', 'allowed_ips',
        'last_used_at', 'expires_at', 'revoked_at', 'created_by',
    ];

    protected $hidden = ['key_hash'];

    protected $casts = [
        'scopes' => 'array',
        'allowed_ips' => 'array',
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Whether this key may be used at all, whatever it is being asked to do. */
    public function isUsable(): bool
    {
        return ! $this->isRevoked() && ! $this->hasExpired();
    }

    public function allowsScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** An empty list means "from anywhere"; otherwise only from these. */
    public function allowsAddress(?string $ip): bool
    {
        $allowed = array_filter(array_map('trim', $this->allowed_ips ?? []));
        if ($allowed === []) {
            return true;
        }

        return $ip !== null && in_array($ip, $allowed, true);
    }
}

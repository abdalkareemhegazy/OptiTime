<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A person's calendar subscription address. The secret in the address is
 * never kept, only its hash (as for API keys), so the address is shown once
 * and a lost one is replaced.
 */
class CalendarFeed extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'token_hash', 'token_prefix', 'with_lectures', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected $attributes = ['with_lectures' => true];

    protected $casts = [
        'with_lectures' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A new secret: letters and digits only, so it sits in an address as it is. */
    public static function newToken(): string
    {
        return Str::random(48);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'prefix' => $this->token_prefix,
            'with_lectures' => (bool) $this->with_lectures,
            'created_at' => $this->created_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}

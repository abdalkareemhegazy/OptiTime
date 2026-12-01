<?php

namespace App\Models;

use App\Enums\ScopeType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One role held by one account, over one reach, possibly for a limited time.
 */
class UserRole extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'role_id',
        'scope_type',
        'scope_id',
        'starts_at',
        'ends_at',
        'assigned_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Kept here rather than by every caller, so the unique index always
        // sees the same key for the same reach.
        static::saving(function (self $assignment): void {
            $type = $assignment->scope_type ?: ScopeType::Global->value;
            $assignment->scope_type = $type;
            if ($type === ScopeType::Global->value) {
                $assignment->scope_id = null;
            }
            $assignment->scope_key = self::keyFor($type, $assignment->scope_id);
        });
    }

    public static function keyFor(string $scopeType, ?string $scopeId): string
    {
        return $scopeType === ScopeType::Global->value || ! $scopeId
            ? ScopeType::Global->value
            : $scopeType.':'.$scopeId;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** Assignments in force at this moment. */
    public function scopeCurrent(Builder $query): Builder
    {
        $now = now();

        return $query
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    public function isCurrent(): bool
    {
        $now = now();

        return ($this->starts_at === null || $this->starts_at->lte($now))
            && ($this->ends_at === null || $this->ends_at->gt($now));
    }
}

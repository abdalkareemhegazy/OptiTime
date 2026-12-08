<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One status change of anything that has a status (plan: `status_transitions`).
 * Append-only: rows are written by App\Models\Concerns\HasStatusTransitions
 * and never changed or removed.
 */
class StatusTransition extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['subject_type', 'subject_id', 'from_status', 'to_status', 'action', 'actor_id', 'comment', 'meta', 'created_at'];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

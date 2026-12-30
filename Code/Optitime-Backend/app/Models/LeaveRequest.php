<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person's leave (the plan's HR `leave_requests`, Phase 6, step 9, part 3):
 * the dates, the kind, why, the colleague they suggest to stand in, and the
 * decision of the head of their department or their dean. Approved, it asks
 * for a substitute for each of their lectures in its dates.
 */
class LeaveRequest extends Model
{
    use HasUuids;

    public const PENDING = 'pending_manager';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /** Pending or approved: a leave that stands, and that another must not overlap. */
    public const STANDING = [self::PENDING, self::APPROVED];

    public const TYPES = ['annual', 'sick', 'official', 'conference', 'personal', 'other'];

    /** The longest leave asked for here; longer ones are HR's (P17). */
    public const MAX_DAYS = 120;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id', 'instructor_id', 'type', 'starts_on', 'ends_on', 'reason', 'suggested_substitute_id',
        'status', 'manager_id', 'manager_decided_at', 'manager_comment', 'cancelled_at', 'cancelled_by',
        'affects_sessions_count', 'created_by',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'manager_decided_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'affects_sessions_count' => 'integer',
    ];

    /** Approved leaves that cover a date. */
    public function scopeApprovedOn(Builder $query, string $date): Builder
    {
        return $query->where('status', self::APPROVED)
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date);
    }

    public function isStanding(): bool
    {
        return in_array($this->status, self::STANDING, true);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function suggestedSubstitute(): BelongsTo
    {
        return $this->belongsTo(Instructor::class, 'suggested_substitute_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function substitutions(): HasMany
    {
        return $this->hasMany(Substitution::class);
    }
}

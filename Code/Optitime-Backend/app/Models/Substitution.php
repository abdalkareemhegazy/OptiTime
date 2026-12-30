<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone else teaching a lecture on its date (the plan's `substitutions`,
 * Phase 6, step 9, part 3): the sitting, the teacher it was planned with, the
 * one proposed to stand in, the leave or the apology it comes from (when it
 * does), and whether it was confirmed. Proposed with nobody yet, it is a sitting waiting
 * for a substitute. Confirmed, the sitting is taught by the substitute (a
 * session change of type `instructor_change`).
 */
class Substitution extends Model
{
    use HasUuids;

    public const PROPOSED = 'proposed';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'class_session_id', 'original_instructor_id', 'substitute_instructor_id', 'leave_request_id', 'lecture_request_id', 'reason',
        'status', 'proposed_at', 'proposed_by', 'confirmed_at', 'confirmed_by', 'cancelled_at', 'cancelled_by',
        'cancel_reason', 'cancel_note', 'proposal_notified_at', 'notified_at', 'created_by',
    ];

    protected $casts = [
        'proposed_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'proposal_notified_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    /** Proposed or confirmed: one stands per sitting. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', self::CANCELLED);
    }

    /**
     * Where it stands for the screens: needed (nobody yet), proposed,
     * confirmed or cancelled.
     */
    public function state(): string
    {
        if ($this->status === self::PROPOSED && $this->substitute_instructor_id === null) {
            return 'needed';
        }

        return $this->status;
    }

    public function sitting(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(Instructor::class, 'original_instructor_id');
    }

    public function substitute(): BelongsTo
    {
        return $this->belongsTo(Instructor::class, 'substitute_instructor_id');
    }

    public function leave(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class, 'leave_request_id');
    }

    /** The teacher's apology for this one lecture, when it is what the substitute covers. */
    public function apology(): BelongsTo
    {
        return $this->belongsTo(LectureRequest::class, 'lecture_request_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}

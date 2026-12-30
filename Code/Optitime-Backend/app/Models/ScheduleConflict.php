<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A conflict of a timetable version as its last check found it (Phase 6,
 * step 8): its type, hard or soft, its lectures and details, and what became
 * of it — open, set aside with a reason (soft only), or resolved.
 */
class ScheduleConflict extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const IGNORED = 'ignored';

    public const RESOLVED = 'resolved';

    protected $table = 'schedule_conflicts';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'schedule_plan_id', 'conflict_key', 'type', 'severity', 'rule', 'session_ids', 'details',
        'status', 'note', 'ignored_by', 'ignored_at', 'resolved_at',
    ];

    protected $casts = [
        'session_ids' => 'array',
        'details' => 'array',
        'ignored_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SemesterSchedulePlan::class, 'schedule_plan_id');
    }

    public function ignoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ignored_by');
    }
}

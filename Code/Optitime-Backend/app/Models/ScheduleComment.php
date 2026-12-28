<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A review comment on a timetable version (Phase 6, step 5; plan:
 * `schedule_comments`): pinned to one of its lectures, or on the whole
 * version; answered by the coordinator and resolved.
 */
class ScheduleComment extends Model
{
    use HasUuids;

    protected $table = 'schedule_comments';

    public $incrementing = false;

    protected $keyType = 'string';

    public const MAX_BODY = 2000;

    protected $fillable = [
        'schedule_plan_id', 'schedule_session_id', 'author_id', 'body',
        'is_resolved', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'is_resolved' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(SemesterSchedulePlan::class, 'schedule_plan_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ScheduleSession::class, 'schedule_session_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}

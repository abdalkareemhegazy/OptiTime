<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change to a lecture on its date (Phase 6, step 9; the plan's
 * `session_changes`): what changed — called off, moved to another time or
 * room, made up, given back — the values before and after, why, where it came
 * from and who decided it, and when the people concerned were told. A change
 * taken back is kept, marked void.
 */
class SessionChange extends Model
{
    use HasUuids;

    public const CANCELLATION = 'cancellation';

    public const TIME_CHANGE = 'time_change';

    public const ROOM_CHANGE = 'room_change';

    public const MAKEUP_CREATED = 'makeup_created';

    public const REINSTATED = 'reinstated';

    /** Taught by someone else on its date: a substitute confirmed (step 9, part 3). */
    public const INSTRUCTOR_CHANGE = 'instructor_change';

    /** Who or what it came from. */
    public const SOURCES = ['coordinator', 'apology', 'makeup', 'room_problem', 'resource_request', 'substitution'];

    /** Sources whose changes are made where they are decided, never by the sync of decisions. */
    public const OWN_SOURCES = ['coordinator', 'substitution'];

    protected $table = 'session_changes';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'class_session_id', 'type', 'source', 'source_id', 'old_values', 'new_values', 'reason',
        'decided_at', 'notified_at', 'created_by', 'voided_at', 'voided_by',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'decided_at' => 'datetime',
        'notified_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    public function sitting(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

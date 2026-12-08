<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LectureRequest extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /** Why a teacher cannot give a lecture, in words that can be counted. */
    public const REASONS = ['illness', 'official_duty', 'conference', 'family', 'other'];

    protected $fillable = [
        'schedule_session_id', 'instructor_id', 'request_type', 'requested_date',
        'requested_start', 'requested_end', 'requested_room_id', 'reason_code',
        'note', 'status', 'review_note', 'reviewed_at',
    ];

    protected $casts = [
        'requested_date' => 'date',
        'reviewed_at' => 'datetime',
    ];

    public function scheduleSession(): BelongsTo
    {
        return $this->belongsTo(ScheduleSession::class);
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    /** The room a make-up asks for, when it asks for one. */
    public function requestedRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'requested_room_id');
    }
}

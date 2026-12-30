<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A lecture of the published timetable on one date (Phase 6, step 9; the
 * plan's `class_sessions`): the weekly lecture held that day, or an approved
 * make-up. It keeps the room it is held in beside its lecture's, whether it
 * was called off, and what changed it.
 */
class ClassSession extends Model
{
    use HasUuids;

    public const REGULAR = 'regular';

    public const MAKEUP = 'makeup';

    /** Held at another time instead of its own: the sitting it replaces is `rescheduled` (step 9, part 2). */
    public const MOVED = 'moved';

    public const SCHEDULED = 'scheduled';

    public const CANCELLED = 'cancelled';

    public const RESCHEDULED = 'rescheduled';

    /** The statuses of a sitting not held where it was planned: it counts for nothing. */
    public const NOT_HELD = [self::CANCELLED, self::RESCHEDULED];

    /** What may change a sitting: a teacher's apology, a problem with its room, a request for another room, a make-up, the coordinator, a substitute (step 9, part 3). */
    public const SOURCES = ['apology', 'room_problem', 'resource_request', 'makeup', 'coordinator', 'substitution'];

    protected $table = 'class_sessions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'semester_id', 'schedule_plan_id', 'schedule_session_id', 'section_id', 'course_offering_id',
        'section_instructor_id', 'instructor_id', 'planned_instructor_id', 'department_id', 'room_id', 'planned_room_id',
        'date', 'start_time', 'end_time', 'week_no', 'sitting_no', 'kind', 'status',
        'change_source', 'change_ref', 'original_session_id', 'topic', 'regular_key',
    ];

    protected $casts = [
        'date' => 'date',
        'week_no' => 'integer',
        'sitting_no' => 'integer',
    ];

    /** "lecture id|Y-m-d": the key of a weekly lecture's sitting on a date. */
    public static function regularKey(string $lectureId, string $date): string
    {
        return $lectureId.'|'.$date;
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SemesterSchedulePlan::class, 'schedule_plan_id');
    }

    public function lecture(): BelongsTo
    {
        return $this->belongsTo(ScheduleSession::class, 'schedule_session_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The teacher its lecture has; `instructor` teaches it, a substitute once one is confirmed (step 9, part 3). */
    public function plannedInstructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class, 'planned_instructor_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function plannedRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'planned_room_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_session_id');
    }

    /** The sittings standing in for it: its make-ups, or the one it was moved to. */
    public function replacements(): HasMany
    {
        return $this->hasMany(self::class, 'original_session_id');
    }

    /** What happened to it, in order (step 9, part 2). */
    public function changes(): HasMany
    {
        return $this->hasMany(SessionChange::class, 'class_session_id')->orderBy('decided_at')->orderBy('created_at')->orderBy('id');
    }
}

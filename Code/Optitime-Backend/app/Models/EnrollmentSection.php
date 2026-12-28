<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One section of a student's subject, theory or practical, in one timetable
 * version (the ERD's `enrollment_sections`, with the version and how the seat
 * was given beside it): they sit in every lecture of the section in that
 * version. Given by the version's seating (`auto`) or by hand (`manual`).
 */
class EnrollmentSection extends Model
{
    use HasUuids;

    public const AUTO = 'auto';

    public const MANUAL = 'manual';

    public $timestamps = false;

    protected $fillable = [
        'enrollment_id', 'section_id', 'component', 'status', 'added_at', 'schedule_plan_id', 'source',
    ];

    protected $casts = [
        'added_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SemesterSchedulePlan::class, 'schedule_plan_id');
    }
}

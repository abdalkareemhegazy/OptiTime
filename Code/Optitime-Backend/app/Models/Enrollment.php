<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student taking a subject in a term (the ERD's `enrollments`): the student
 * and the subject's offering, its credit hours and whether it counts in the
 * GPA. Which of its sections they sit in, theory or practical, is `sections`,
 * in each timetable version (App\Support\Scheduling\Seats). A version's
 * seating makes it; the subject's grade is its `final_grades` row.
 */
class Enrollment extends Model
{
    use HasUuids;

    public const ENROLLED = 'enrolled';

    public $timestamps = false;

    protected $fillable = [
        'student_id', 'course_offering_id', 'status', 'source', 'is_repeat', 'credit_hours', 'counts_in_gpa', 'enrolled_at',
    ];

    protected $casts = [
        'is_repeat' => 'boolean',
        'counts_in_gpa' => 'boolean',
        'enrolled_at' => 'datetime',
        'dropped_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id', 'user_id');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(EnrollmentSection::class);
    }
}

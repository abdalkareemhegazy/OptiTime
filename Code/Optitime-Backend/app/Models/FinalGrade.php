<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's grade in a subject in one term (the plan's `final_grades`):
 * one per student and course offering, whatever sections they sit — theory,
 * practical and every other component of the subject marked on it once. Its
 * total is the running sum of the marks entered; once every component has a
 * mark it is complete (`graded_at`) and carries its letter, points and pass.
 * Or the exams office gives it one of the student's scheme's special codes
 * instead (`code`: withdrawn, incomplete, deprived, exempt), with why, by whom
 * and when: complete with that code as its letter, its marks kept.
 */
class FinalGrade extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'course_offering_id', 'student_id', 'semester_id', 'course_id',
        'total', 'letter', 'grade_points', 'is_passed', 'graded_at',
        'code', 'code_reason', 'coded_by', 'coded_at',
    ];

    protected $casts = [
        'total' => 'float',
        'grade_points' => 'float',
        'is_passed' => 'boolean',
        'graded_at' => 'datetime',
        'coded_at' => 'datetime',
    ];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id', 'user_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Who gave the grade its code. */
    public function coder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coded_by');
    }

    /** A code given instead of a mark. */
    public function isCoded(): bool
    {
        return (string) ($this->code ?? '') !== '';
    }

    public function marks(): HasMany
    {
        return $this->hasMany(GradeMark::class);
    }

    /**
     * Grades that hold something: complete, or with at least one mark. A grade
     * whose marks were all cleared again is a row with nothing in it, and
     * must not keep a student on a sheet or count as "has grades".
     */
    public function scopeHeld(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNotNull($q->qualifyColumn('graded_at'))
            ->orWhereHas('marks', fn (Builder $m) => $m->whereNotNull('mark')));
    }

    /** The same as the scope, for a grade already loaded with its marks. */
    public function holdsSomething(): bool
    {
        return $this->graded_at !== null || $this->marks->contains(fn (GradeMark $m) => $m->mark !== null);
    }
}

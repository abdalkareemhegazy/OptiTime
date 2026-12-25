<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Course extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /** Taught in classrooms, in labs, or both; its sections follow. */
    public const CATEGORIES = ['theoretical', 'practical', 'mixed'];

    /** A letter on the student's scale, or a pass (P) or no pass (NP). */
    public const GRADING_MODES = ['letter', 'pass_fail'];

    /** A credit figure above this is a typing slip. */
    public const MAX_CREDIT_HOURS = 30;

    /** A course meeting more than this many hours a week is a typing slip. */
    public const MAX_HOURS = 30;

    /** Matches the students' year levels. */
    public const MAX_LEVEL = 10;

    /**
     * `required_hours` is the weekly contact time a section of it takes, with
     * `room_consumed_hours` and `lab_consumed_hours` for each kind of section;
     * `credit_hours` is what a student earns for passing it. The two are kept
     * apart: a three-credit course may be taught three hours of theory and
     * two of lab a week.
     */
    protected $fillable = [
        'department_id', 'code', 'name_ar', 'name_en',
        'required_hours', 'room_consumed_hours', 'lab_consumed_hours',
        'has_lab_component',
        'credit_hours', 'category', 'level', 'description_ar', 'description_en',
        'grading_mode', 'is_repeatable', 'is_active',
    ];

    protected $casts = [
        'has_lab_component' => 'boolean',
        'is_repeatable' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** Which section types a category takes. */
    public static function sectionTypesFor(string $category): array
    {
        return match ($category) {
            'practical' => ['lab'],
            'mixed' => ['room', 'lab'],
            default => ['room'],
        };
    }

    public function getNameAttribute(): string
    {
        return (string) ($this->name_en ?? $this->name_ar ?? '');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class);
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(CourseOffering::class);
    }

    public function courseConstraint(): HasOne
    {
        return $this->hasOne(CourseConstraint::class);
    }

    public function coursePrerequisites(): HasMany
    {
        return $this->hasMany(CoursePrerequisite::class, 'course_id');
    }

    /** Equivalencies written from this course: passing the other counts for it. */
    public function equivalencies(): HasMany
    {
        return $this->hasMany(CourseEquivalency::class, 'course_id');
    }

    /** Its syllabus: what it teaches, week by week. */
    public function topics(): HasMany
    {
        return $this->hasMany(CourseTopic::class)->orderBy('week_no')->orderBy('sort');
    }
}

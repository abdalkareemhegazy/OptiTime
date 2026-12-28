<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Instructor extends Model
{
    use HasUuids;

    /**
     * The academic ranks, highest first, and the weekly teaching hours each
     * usually carries: the least they are given and the most. A common
     * starting point — each teacher's own limits are set on their profile.
     */
    public const RANKS = [
        'professor' => [8, 12],
        'associate_professor' => [10, 14],
        'assistant_professor' => [12, 16],
        'lecturer' => [12, 18],
        'teaching_assistant' => [10, 16],
    ];

    public const DEGREES = ['phd', 'master', 'bachelor'];

    /** The parts of a course a teacher can give. */
    public const COMPONENTS = ['theory', 'lab'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id', 'specialization_id', 'min_work_hours_per_week', 'max_work_hours_per_week',
        'academic_rank', 'highest_degree',
        'specialization_ar', 'specialization_en',
        'is_part_time', 'can_proctor', 'office_location', 'office_hours',
    ];

    protected $casts = [
        'is_part_time' => 'boolean',
        'can_proctor' => 'boolean',
        'office_hours' => 'array',
        // Every degree they hold, as {id, level, field, institution, country, year}; the highest is their `highest_degree`.
        'degrees' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function specialization(): BelongsTo
    {
        return $this->belongsTo(Specialization::class);
    }

    public function sectionAssignments(): HasMany
    {
        return $this->hasMany(CourseSectionInstructor::class);
    }

    /** The courses they can teach, the parts of each, and how much they would like to. */
    public function qualifiedCourses(): HasMany
    {
        return $this->hasMany(InstructorQualifiedCourse::class);
    }

    /** @return array{0: int, 1: int}|null the usual weekly hours for a rank */
    public static function hoursFor(?string $rank): ?array
    {
        return $rank !== null ? (self::RANKS[$rank] ?? null) : null;
    }
}

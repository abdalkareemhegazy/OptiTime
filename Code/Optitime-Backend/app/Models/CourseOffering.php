<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A course offered in a term, with the students it is expected to draw and
 * the sections that takes (Phase 6, step 3; App\Services\Scheduling).
 *
 * `status` is where the figures stand: a draft the coordinator works on,
 * confirmed by academic affairs, or cancelled. `is_active` follows it
 * (cancelled is off), and is what the generator and the other screens read.
 */
class CourseOffering extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::DRAFT, self::CONFIRMED, self::CANCELLED];

    /**
     * Where the figures come from: the study plans, the catalogue (a
     * programme with no plan), only earlier failures, a person (a course
     * offered by hand that the estimate finds nobody for), or nowhere (the
     * estimate found nobody).
     */
    public const SOURCES = ['plan', 'catalogue', 'repeaters', 'manual', 'none'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'course_id', 'semester_id', 'is_active',
        'status', 'expected_students', 'forecast_demand', 'planned_theory_sections', 'planned_lab_sections',
        'source', 'demand', 'adjusted', 'notes', 'estimated_at',
    ];

    /** The estimate behind the figures is read on the offerings screen, not with every list of offerings. */
    protected $hidden = ['demand'];

    protected $casts = [
        'is_active' => 'boolean',
        'expected_students' => 'integer',
        'forecast_demand' => 'integer',
        'planned_theory_sections' => 'integer',
        'planned_lab_sections' => 'integer',
        'demand' => 'array',
        'adjusted' => 'boolean',
        'estimated_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Sections made for the course in that term before it was offered
        // (from the courses screen, say) become this offering's.
        static::created(function (CourseOffering $offering) {
            CourseSection::query()
                ->where('course_id', $offering->course_id)
                ->where('semester_id', $offering->semester_id)
                ->whereNull('course_offering_id')
                ->update(['course_offering_id' => $offering->id]);
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** The course's sections in this term (Phase 6, step 4). */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class, 'course_offering_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** What this subject is marked on this term, in order. */
    public function assessmentComponents(): HasMany
    {
        return $this->hasMany(AssessmentComponent::class)->orderBy('sort');
    }
}

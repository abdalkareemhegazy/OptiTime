<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A programme's study plan, for the students admitted from a given year: its
 * requirement groups and the courses in each, with the semester each is
 * suggested for. A draft is edited; an active plan is fixed, and changed by
 * making a new version from it; an archived one has been replaced.
 */
class StudyPlan extends Model
{
    use HasUuids;

    public const STATUSES = ['draft', 'active', 'archived'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'program_id', 'code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours',
        'status', 'notes', 'cloned_from_id', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'effective_from_year' => 'integer',
        'total_credit_hours' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(StudyPlanGroup::class)->orderBy('sort');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(StudyPlanCourse::class);
    }

    public function clonedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'cloned_from_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

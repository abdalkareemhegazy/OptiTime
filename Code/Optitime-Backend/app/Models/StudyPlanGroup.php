<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A requirement group of a study plan: university, faculty or major courses,
 * required or elective, or free electives, with the credit hours a student
 * takes from it.
 */
class StudyPlanGroup extends Model
{
    use HasUuids;

    public const TYPES = [
        'university_required', 'university_elective',
        'faculty_required', 'faculty_elective',
        'major_required', 'major_elective',
        'free_elective',
    ];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['study_plan_id', 'type', 'name_ar', 'name_en', 'min_credit_hours', 'sort'];

    protected $casts = [
        'min_credit_hours' => 'integer',
        'sort' => 'integer',
    ];

    /** Every course of a required group is taken; an elective one is chosen from. */
    public static function isRequired(string $type): bool
    {
        return str_ends_with($type, '_required');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class, 'study_plan_id');
    }

    public function courses(): HasMany
    {
        return $this->hasMany(StudyPlanCourse::class)->orderBy('sort');
    }
}

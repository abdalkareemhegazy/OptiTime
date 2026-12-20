<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A course of a study plan, in its group, with the semester it is suggested for. */
class StudyPlanCourse extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'study_plan_id', 'study_plan_group_id', 'course_id', 'recommended_level', 'recommended_semester', 'sort',
    ];

    protected $casts = [
        'recommended_level' => 'integer',
        'recommended_semester' => 'integer',
        'sort' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class, 'study_plan_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StudyPlanGroup::class, 'study_plan_group_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}

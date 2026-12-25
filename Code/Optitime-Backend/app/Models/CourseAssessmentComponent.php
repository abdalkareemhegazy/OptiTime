<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course's usual grade components, which each new term of it starts from
 * (the plan's `course_assessment_templates`).
 */
class CourseAssessmentComponent extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'course_id', 'name_ar', 'name_en', 'type', 'weight', 'max_mark', 'is_final_exam', 'sort',
    ];

    protected $casts = [
        'weight' => 'float',
        'max_mark' => 'float',
        'is_final_exam' => 'boolean',
        'sort' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}

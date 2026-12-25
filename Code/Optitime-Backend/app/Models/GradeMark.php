<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's mark in one component of a subject, out of that component's
 * `max_mark`. A missing row, or a null mark, is "not entered yet", which is
 * not 0.
 */
class GradeMark extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'final_grade_id', 'assessment_component_id', 'mark', 'entered_by', 'entered_at',
    ];

    protected $casts = [
        'mark' => 'float',
        'entered_at' => 'datetime',
    ];

    public function grade(): BelongsTo
    {
        return $this->belongsTo(FinalGrade::class, 'final_grade_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(AssessmentComponent::class, 'assessment_component_id');
    }
}

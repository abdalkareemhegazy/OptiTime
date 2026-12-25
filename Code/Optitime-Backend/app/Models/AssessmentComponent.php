<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One part of a subject's grade in one term: "Practical, 30 of the 100,
 * entered out of 30". Every section of the subject is marked on the same
 * components.
 */
class AssessmentComponent extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'course_offering_id', 'name_ar', 'name_en', 'type', 'weight', 'max_mark',
        'is_final_exam', 'sort', 'legacy_key',
    ];

    protected $casts = [
        'weight' => 'float',
        'max_mark' => 'float',
        'is_final_exam' => 'boolean',
        'sort' => 'integer',
    ];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    /** The marks entered in it, one in each student's grade (`grade_marks`). */
    public function marks(): HasMany
    {
        return $this->hasMany(GradeMark::class);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => (string) $this->id,
            'name_ar' => (string) $this->name_ar,
            'name_en' => (string) $this->name_en,
            'type' => (string) $this->type,
            'weight' => (float) $this->weight,
            'max_mark' => (float) $this->max_mark,
            'is_final_exam' => (bool) $this->is_final_exam,
            'sort' => (int) $this->sort,
        ];
    }
}

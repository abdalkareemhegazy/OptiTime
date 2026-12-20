<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One letter of a scheme (plan: `grading_scale_items`): the marks that earn it
 * and its grade points, or a special code no mark reaches (W, I, P, NP, FA,
 * EX), with what each means for passing, the GPA and the hours earned.
 */
class GradingScaleItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'grading_scheme_id', 'letter', 'min_mark', 'max_mark', 'grade_points',
        'description_ar', 'description_en', 'is_passing', 'counts_in_gpa',
        'counts_as_earned', 'is_special', 'sort',
    ];

    protected $casts = [
        'min_mark' => 'float',
        'max_mark' => 'float',
        'grade_points' => 'float',
        'is_passing' => 'boolean',
        'counts_in_gpa' => 'boolean',
        'counts_as_earned' => 'boolean',
        'is_special' => 'boolean',
        'sort' => 'integer',
    ];

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class, 'grading_scheme_id');
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'letter' => $this->letter,
            'min_mark' => $this->min_mark,
            'max_mark' => $this->max_mark,
            'grade_points' => $this->grade_points,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'is_passing' => (bool) $this->is_passing,
            'counts_in_gpa' => (bool) $this->counts_in_gpa,
            'counts_as_earned' => (bool) $this->counts_as_earned,
            'is_special' => (bool) $this->is_special,
            'sort' => (int) $this->sort,
        ];
    }
}

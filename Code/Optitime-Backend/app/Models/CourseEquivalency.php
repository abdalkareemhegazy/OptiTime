<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Two equivalent courses: passing the equivalent course counts as passing the
 * course, and, when it works both ways, the other way round too.
 */
class CourseEquivalency extends Model
{
    use HasUuids;

    protected $table = 'course_equivalencies';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['course_id', 'equivalent_course_id', 'is_bidirectional', 'notes'];

    protected $casts = [
        'is_bidirectional' => 'boolean',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function equivalentCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'equivalent_course_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One requirement of a course: a course passed before it (a prerequisite) or
 * taken with it at the latest (a co-requisite), in a group. Every group of a
 * kind is needed, and within a group any one course will do. A prerequisite
 * may ask for a minimum letter.
 */
class CoursePrerequisite extends Model
{
    use HasUuids;

    public const TYPES = ['prerequisite', 'corequisite'];

    protected $table = 'course_prerequisites';

    public $incrementing = false;

    protected $keyType = 'string';

    const UPDATED_AT = null;

    protected $fillable = ['course_id', 'prerequisite_course_id', 'type', 'group_no', 'min_grade'];

    protected $casts = [
        'group_no' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function prerequisiteCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'prerequisite_course_id');
    }
}

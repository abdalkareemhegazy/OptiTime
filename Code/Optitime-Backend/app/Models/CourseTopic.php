<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One topic of a course's syllabus: of its lectures or of its lab, in its
 * week and its place within the week.
 */
class CourseTopic extends Model
{
    use HasUuids;

    /** The lectures' part of the syllabus and the lab's, in the order shown. */
    public const COMPONENTS = ['theory', 'lab'];

    protected $table = 'course_topics';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['course_id', 'component', 'week_no', 'title_ar', 'title_en', 'description', 'sort'];

    protected $casts = [
        'week_no' => 'integer',
        'sort' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}

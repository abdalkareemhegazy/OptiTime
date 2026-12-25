<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course a teacher can teach (Phase 6, step 1): which parts of it (theory,
 * lab), and how much they would like to, from 1 to 5. Whoever keeps the
 * teaching profiles decides the courses and parts; the teacher says the
 * preference. `source` tells a row found among the sections they already held
 * when profiles began (`assigned`) from one chosen since (`set`).
 */
class InstructorQualifiedCourse extends Model
{
    use HasUuids;

    public const PREFERENCE_DEFAULT = 3;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['instructor_id', 'course_id', 'components', 'preference', 'source', 'set_by'];

    protected $casts = [
        'components' => 'array',
        'preference' => 'integer',
    ];

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}

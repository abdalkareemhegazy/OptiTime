<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subject's marks as a whole in one term (the plan's `grade_sheets`, one per
 * subject here): open while marks are entered, closed once they are final. A
 * closed subject takes no marks and no change of components until reopened.
 */
class GradeSheet extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['course_offering_id', 'status', 'closed_at', 'closed_by', 'reopened_at'];

    protected $casts = [
        'closed_at' => 'datetime',
        'reopened_at' => 'datetime',
    ];

    public function offering(): BelongsTo
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }
}

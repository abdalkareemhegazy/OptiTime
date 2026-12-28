<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reminder sent to a teacher to give their availability for a term: by
 * whoever follows it (the coordinator, a dean or a head), or by the scheduler
 * as the window was about to close.
 */
class InstructorAvailabilityReminder extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'semester_id',
        'instructor_id',
        'sent_by',
        'automatic',
    ];

    protected $casts = [
        'automatic' => 'boolean',
    ];

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}

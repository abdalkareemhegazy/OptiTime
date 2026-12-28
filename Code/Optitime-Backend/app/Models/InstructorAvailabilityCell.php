<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a teacher's week that they spoke about: preferred, or closed.
 * A closed one can say why, from the list below and in a few words.
 */
class InstructorAvailabilityCell extends Model
{
    use HasUuids;

    /** What a cell can say; a step with no cell is open. */
    public const STATUSES = [self::PREFERRED, self::UNAVAILABLE];

    public const PREFERRED = 'preferred';

    public const UNAVAILABLE = 'unavailable';

    /** Why a time is closed. */
    public const REASONS = [
        'teaching_elsewhere',
        'administrative',
        'research',
        'professional',
        'study',
        'personal',
        'health',
        'travel',
        'other',
    ];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'availability_profile_id',
        'day_value',
        'start_time',
        'end_time',
        'status',
        'reason_code',
        'reason',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(InstructorAvailabilityProfile::class, 'availability_profile_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A teacher's week for one term (Phase 6, step 2): the cells they prefer and
 * the cells they cannot teach in, whatever they did not mark being open.
 * Saved as a draft, then submitted; a change after submitting makes it a
 * draft again until it is submitted once more.
 */
class InstructorAvailabilityProfile extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'instructor_id',
        'semester_id',
        'status',
        'submitted_at',
        'submitted_by',
        'notes',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function cells(): HasMany
    {
        return $this->hasMany(InstructorAvailabilityCell::class, 'availability_profile_id');
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::SUBMITTED;
    }
}

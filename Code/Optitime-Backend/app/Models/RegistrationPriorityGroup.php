<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One slice of a term's registration (plan: `registration_priority_groups`):
 * the students who meet its conditions may begin registering at `opens_at`.
 * Groups are read in `priority` order, 1 first; a student belongs to the
 * first one whose conditions they meet (App\Services\Calendar\RegistrationPriority).
 */
class RegistrationPriorityGroup extends Model
{
    use HasUuids;

    protected $fillable = ['semester_id', 'priority', 'name_ar', 'name_en', 'criteria', 'opens_at', 'announced_at'];

    protected $casts = [
        'priority' => 'integer',
        'criteria' => 'array',
        'opens_at' => 'datetime',
        'announced_at' => 'datetime',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'priority' => $this->priority,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'criteria' => (object) ($this->criteria ?? []),
            'opens_at' => $this->opens_at?->toIso8601String(),
        ];
    }
}

<?php

namespace App\Models;

use App\Enums\WindowType;
use App\Support\Calendar\WindowKind;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stretch of time in which one kind of work is open for a semester (plan:
 * `semester_windows`). A switched-off window is kept but opens nothing.
 */
class SemesterWindow extends Model
{
    use HasUuids;

    protected $fillable = ['semester_id', 'type', 'starts_at', 'ends_at', 'is_active', 'notes'];

    /** A new window opens what it names unless switched off. */
    protected $attributes = ['is_active' => true];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
        'opened_notified_at' => 'datetime',
        'closing_notified_at' => 'datetime',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function typeEnum(): ?WindowType
    {
        return WindowType::tryFrom((string) $this->type);
    }

    /** Its kind, from the kinds the installation keeps (a setting); null for a code no longer kept. */
    public function getKindAttribute(): ?WindowKind
    {
        return WindowKind::find((string) $this->type);
    }

    /** Open now: switched on, begun, and not yet ended (the end is exclusive). */
    public function isOpenAt(DateTimeInterface $at): bool
    {
        return $this->is_active && $this->starts_at <= $at && $at < $this->ends_at;
    }

    /** suspended | upcoming | open | closed */
    public function stateAt(DateTimeInterface $at): string
    {
        return match (true) {
            ! $this->is_active => 'suspended',
            $at < $this->starts_at => 'upcoming',
            $at < $this->ends_at => 'open',
            default => 'closed',
        };
    }

    /** @return array<string, mixed> */
    public function present(?DateTimeInterface $at = null): array
    {
        $at ??= now();

        return [
            'id' => $this->id,
            'semester_id' => $this->semester_id,
            'type' => $this->type,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
            'notes' => $this->notes,
            'state' => $this->stateAt($at),
            'enforced' => (bool) $this->typeEnum()?->enforced(),
        ];
    }
}

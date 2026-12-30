<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that happened to a unit of equipment: put on record, moved,
 * its state changed, out of service or back in it, lost or found, or lent for
 * longer. Written by App\Services\Resources\EquipmentDesk, EquipmentCounts
 * and EquipmentLoans, never changed.
 *
 * What it was lent for, its repairs and its stock-takes have records of their
 * own; App\Services\Resources\EquipmentStory reads them all together.
 */
class EquipmentEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Put on record, moved, state changed, left service, back in service, not found, found again, its loan extended. */
    public const KINDS = ['added', 'moved', 'state', 'retired', 'restored', 'lost', 'found', 'extended'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'equipment_id', 'kind', 'from_room_id', 'to_room_id', 'from_place', 'to_place',
        'from_status', 'to_status', 'due_from', 'due_to', 'reason', 'note', 'made_by', 'created_at',
    ];

    protected $casts = ['due_from' => 'date:Y-m-d', 'due_to' => 'date:Y-m-d', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /** What to call a change from one state to another. */
    public static function kindOf(?string $from, ?string $to): string
    {
        return match (true) {
            $from === $to => 'moved',
            $to === 'retired' => 'retired',
            $from === 'retired' => 'restored',
            $to === 'missing' => 'lost',
            $from === 'missing' => 'found',
            default => 'state',
        };
    }
}

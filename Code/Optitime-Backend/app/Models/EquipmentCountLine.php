<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One unit in a stock-take: the room it should be in (none: the store), and
 * whether it was found, and where. An `unexpected` one is in it only for
 * having been found where it looks.
 */
class EquipmentCountLine extends Model
{
    use HasUuids;

    /** found (in its room or another); away: lent or in repair when the stock-take closed; missing. */
    public const RESULTS = ['found', 'away', 'missing'];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'equipment_count_id', 'equipment_id', 'asset_tag', 'expected_room_id', 'unexpected', 'result', 'found_room_id', 'counted_by', 'counted_at',
    ];

    protected $casts = ['unexpected' => 'boolean', 'counted_at' => 'datetime'];

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}

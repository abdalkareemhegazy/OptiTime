<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A closure prepared in the emergency mode (Phase 6, step 9, part 4): a
 * building, or some rooms, closed between two dates, all day or between two
 * times each day. A draft keeps the decision for each of the lectures it
 * touches; applied once, it keeps what it did.
 */
class EmergencyPlan extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const APPLIED = 'applied';

    public const BUILDING = 'building';

    public const ROOMS = 'rooms';

    /** The longest closure planned at once. */
    public const MAX_DAYS = 31;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'name', 'scope_type', 'building_id', 'room_ids', 'starts_on', 'ends_on', 'from_time', 'to_time',
        'reason', 'status', 'choices', 'summary', 'results', 'applied_at', 'applied_by', 'created_by',
    ];

    protected $casts = [
        'room_ids' => 'array',
        'choices' => 'array',
        'summary' => 'array',
        'results' => 'array',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'applied_at' => 'datetime',
    ];

    /**
     * The rooms it closes: the building's, or the ones chosen.
     *
     * @return list<string>
     */
    public function closedRoomIds(): array
    {
        if ($this->scope_type === self::BUILDING) {
            return $this->building_id === null ? [] : Room::query()->where('building_id', $this->building_id)
                ->pluck('id')->map(fn ($id) => (string) $id)->all();
        }

        return array_values(array_map('strval', $this->room_ids ?? []));
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }
}

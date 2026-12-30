<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One piece of equipment (Phase 5, step 2): a unit with its own asset tag,
 * where it is (a room, or the store when it is in none), its state, and
 * whether it can be carried from room to room; which device it is and what it
 * cost; and, once it leaves service, when and why.
 *
 * Units of the same kind share a name, a category and an owning faculty; the
 * equipment screen shows them together as a kind. What happens to a unit is
 * kept beside it: who it was lent to (EquipmentLoan), where it moved and how
 * its state changed (EquipmentEvent), what each stock-take found
 * (EquipmentCount), and its documents (App\Services\Resources\EquipmentFiles).
 */
class Equipment extends Model
{
    use HasUuids;

    protected $table = 'equipment';

    public $incrementing = false;

    protected $keyType = 'string';

    /** Each category, with the letters its asset tags start with. */
    public const CATEGORIES = [
        'computer' => 'CMP',
        'projector' => 'PRJ',
        'display' => 'DSP',
        'audio' => 'AUD',
        'network' => 'NET',
        'printer' => 'PRN',
        'lab_device' => 'LAB',
        'microscope' => 'MIC',
        'oscilloscope' => 'OSC',
        'vr' => 'VR',
        'furniture' => 'FRN',
        'other' => 'EQP',
    ];

    /**
     * in_use: lent to somebody, and only then (EquipmentLoan); missing: a
     * stock-take could not find it, and its room is the last it was known to
     * be in; retired: kept on record only, in no room.
     */
    public const STATUSES = ['available', 'in_use', 'maintenance', 'out_of_service', 'missing', 'retired'];

    /** States a person sets by hand: lending is what makes a unit "in use". */
    public const SETTABLE = ['available', 'maintenance', 'out_of_service', 'missing', 'retired'];

    /** States a unit is never given out in, to a lecture or to a person. */
    public const UNAVAILABLE = ['maintenance', 'out_of_service', 'missing', 'retired'];

    /** Why a unit left service. */
    public const RETIRED_REASONS = ['worn_out', 'beyond_repair', 'obsolete', 'lost', 'sold', 'donated', 'other'];

    /** What prices are written in (ISO 4217). */
    public const CURRENCIES = ['USD', 'SYP', 'EUR', 'TRY', 'AED', 'SAR'];

    protected $fillable = [
        'asset_tag', 'name_ar', 'name_en', 'category', 'faculty_id', 'room_id',
        'is_portable', 'status', 'serial_number', 'manufacturer', 'model', 'supplier', 'invoice_number', 'price', 'currency',
        'purchased_on', 'warranty_until', 'life_years', 'counted_on', 'retired_on', 'retired_reason', 'notes',
    ];

    protected $casts = [
        'is_portable' => 'boolean',
        'price' => 'decimal:2',
        'life_years' => 'integer',
        'purchased_on' => 'date:Y-m-d',
        'warranty_until' => 'date:Y-m-d',
        'counted_on' => 'date:Y-m-d',
        'retired_on' => 'date:Y-m-d',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** Everyone it was lent to, the latest first. */
    public function loans(): HasMany
    {
        return $this->hasMany(EquipmentLoan::class)->orderByDesc('taken_at')->orderByDesc('id');
    }

    /** Who has it now, when it is lent. */
    public function loan(): HasOne
    {
        return $this->hasOne(EquipmentLoan::class)->whereNull('returned_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EquipmentEvent::class);
    }

    /** Its documents, some of them other units' too. */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(StoredFile::class, 'equipment_files', 'equipment_id', 'file_id');
    }

    public static function prefixOf(?string $category): string
    {
        return self::CATEGORIES[(string) $category] ?? self::CATEGORIES['other'];
    }
}

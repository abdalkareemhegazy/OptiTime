<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A building on a campus: the rooms in it, and the faculties housed in it.
 *
 * A building is in service only while it and its campus are both active; a
 * room in a building out of service is not offered to the timetable, whatever
 * the room's own status says.
 */
class Building extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'campus_id', 'code', 'name_ar', 'name_en', 'floors_count',
        'latitude', 'longitude', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'floors_count' => 'integer',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /** Faculties whose home this building is. */
    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }

    public function inService(): bool
    {
        return $this->is_active && ($this->campus?->is_active ?? true);
    }
}

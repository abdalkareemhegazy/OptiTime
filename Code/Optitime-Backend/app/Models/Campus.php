<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * One site of the institution. A campus that is switched off takes every
 * building on it, and so every room in them, out of the timetable.
 */
class Campus extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'code', 'name_ar', 'name_en', 'address_ar', 'address_en', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    public function rooms(): HasManyThrough
    {
        return $this->hasManyThrough(Room::class, Building::class);
    }
}

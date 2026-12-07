<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Resource extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'faculty_id',
        'name_ar', 'name_en', 'type', 'quantity',
        'location_ar', 'location_en', 'status', 'notes_ar', 'notes_en',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    /** The rooms this equipment is installed in. */
    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'room_resources')->using(RoomResource::class);
    }
}

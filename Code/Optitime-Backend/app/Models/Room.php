<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Room extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'faculty_id',
        'name_ar', 'name_en', 'type', 'capacity',
        'location_ar', 'location_en', 'status', 'notes_ar', 'notes_en',
    ];

    public function getNameAttribute(): string
    {
        return (string) ($this->name_en ?? $this->name_ar ?? '');
    }

    public function isLabType(): bool
    {
        return $this->type === 'lab';
    }

    /** The faculty that owns the room; none means it is shared by the whole institution. */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(Resource::class, 'room_resources')->using(RoomResource::class);
    }
}

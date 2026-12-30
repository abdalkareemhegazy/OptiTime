<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A feature a room holds, and how many of it. */
class RoomFeature extends Pivot
{
    use HasUuids;

    protected $table = 'room_features';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $casts = [
        'quantity' => 'integer',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** The last number handed out for one kind of document in one period (plan: `number_sequences`). */
class NumberSequence extends Model
{
    use HasUuids;

    protected $fillable = ['key', 'period', 'prefix', 'last_value', 'padding'];

    protected $casts = [
        'last_value' => 'integer',
        'padding' => 'integer',
    ];
}

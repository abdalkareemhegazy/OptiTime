<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One open stretch of one teaching day.
 *
 * Not a period of fixed length: a lecture may begin anywhere inside a stretch
 * and run for as long as it runs. A day with no stretches is open from the
 * first hour to the last.
 *
 * @property string $day_value
 * @property string $starts_at
 * @property string $ends_at
 * @property string $kind
 * @property bool $is_active
 * @property int $sort
 */
class TimeSlot extends Model
{
    use HasUuids;

    /** What a stretch is for. A label; it narrows nothing on its own. */
    public const KINDS = ['standard', 'lab', 'evening'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['day_value', 'starts_at', 'ends_at', 'kind', 'is_active', 'sort'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort' => 'integer',
    ];

    public function startHhmm(): string
    {
        return substr((string) $this->starts_at, 0, 5);
    }

    public function endHhmm(): string
    {
        return substr((string) $this->ends_at, 0, 5);
    }
}

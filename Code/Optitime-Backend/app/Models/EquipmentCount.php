<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock-take (App\Services\Resources\EquipmentCounts): every unit that
 * should be there when it opened, of the whole institution, a faculty or a
 * building, looked for room by room. Closed, what it came to is kept on it.
 */
class EquipmentCount extends Model
{
    use HasUuids;

    public const SCOPES = ['all', 'faculty', 'building'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'reference', 'scope', 'faculty_id', 'building_id', 'status', 'note',
        'opened_by', 'opened_at', 'closed_by', 'closed_at', 'expected', 'found', 'elsewhere', 'away', 'missing',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'expected' => 'integer',
        'found' => 'integer',
        'elsewhere' => 'integer',
        'away' => 'integer',
        'missing' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(EquipmentCountLine::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}

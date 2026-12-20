<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A grading scheme (plan: `grading_schemes`): the letters marks earn, what
 * each is worth, and the special codes a transcript uses. One scheme is the
 * default; a programme may name its own (proposal: "grading scales
 * configurable per programme").
 */
class GradingScheme extends Model
{
    use HasUuids;

    protected $fillable = ['name_ar', 'name_en', 'max_points', 'pass_mark', 'is_default'];

    /** Worked out by the database; never written. */
    protected $hidden = ['default_key'];

    protected $attributes = ['is_default' => false, 'max_points' => 4.00, 'pass_mark' => 50];

    protected $casts = [
        'max_points' => 'float',
        'pass_mark' => 'float',
        'is_default' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(GradingScaleItem::class)->orderBy('sort');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    public static function default(): ?self
    {
        return self::query()->where('is_default', true)->first();
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'max_points' => (float) $this->max_points,
            'pass_mark' => (float) $this->pass_mark,
            'is_default' => (bool) $this->is_default,
            'items' => $this->items->map(fn (GradingScaleItem $item) => $item->present())->values()->all(),
        ];
    }
}

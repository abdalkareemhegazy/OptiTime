<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An office of the institution's administrative side, under the unit it
 * reports to: the presidency at the top, directorates and offices below.
 */
class AdministrativeUnit extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    /** Letters, digits and dashes, starting with a letter or digit. */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]*$/';

    /** Deeper than this a chart stops being read; the tree is refused past it. */
    public const MAX_DEPTH = 6;

    protected $fillable = [
        'parent_id', 'code', 'name_ar', 'name_en', 'manager_user_id',
        'building_id', 'email', 'phone', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** The person the unit's staff report to. */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /** The staff accounts placed in this unit. */
    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'administrative_unit_id');
    }

    /**
     * Every unit's parent, read once: the tree is small, and walking it in
     * memory beats a query per level.
     *
     * @return array<string, string|null> unit id => parent id
     */
    public static function parentMap(): array
    {
        return self::query()->pluck('parent_id', 'id')
            ->map(fn ($parent) => $parent !== null ? (string) $parent : null)
            ->all();
    }

    /**
     * The units below this one, at any depth.
     *
     * @param  array<string, string|null>|null  $parents
     * @return list<string>
     */
    public static function descendantsOf(string $id, ?array $parents = null): array
    {
        $parents ??= self::parentMap();
        $children = [];
        foreach ($parents as $unit => $parent) {
            if ($parent !== null) {
                $children[$parent][] = (string) $unit;
            }
        }

        $found = [];
        $queue = $children[$id] ?? [];
        while ($queue !== []) {
            $next = array_shift($queue);
            if (isset($found[$next])) {
                continue;
            }
            $found[$next] = true;
            foreach ($children[$next] ?? [] as $child) {
                $queue[] = $child;
            }
        }

        return array_keys($found);
    }

    /**
     * How far down the tree a unit sits: 1 at the top.
     *
     * @param  array<string, string|null>|null  $parents
     */
    public static function depthOf(?string $id, ?array $parents = null): int
    {
        if ($id === null) {
            return 0;
        }
        $parents ??= self::parentMap();
        $depth = 0;
        $seen = [];
        while ($id !== null && ! isset($seen[$id])) {
            $seen[$id] = true;
            $depth++;
            $id = $parents[$id] ?? null;
        }

        return $depth;
    }

    /**
     * How many levels a unit and everything under it spans: 1 for a unit
     * with nothing below it.
     *
     * @param  array<string, string|null>|null  $parents
     */
    public static function heightOf(string $id, ?array $parents = null): int
    {
        $parents ??= self::parentMap();
        $height = 1;
        foreach (self::descendantsOf($id, $parents) as $below) {
            // Levels from this unit down to that one.
            $levels = 1;
            $cursor = $below;
            while ($cursor !== null && $cursor !== $id) {
                $levels++;
                $cursor = $parents[$cursor] ?? null;
            }
            $height = max($height, $levels);
        }

        return $height;
    }
}

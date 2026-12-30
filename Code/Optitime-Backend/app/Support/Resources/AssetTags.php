<?php

namespace App\Support\Resources;

use App\Models\Equipment;
use Illuminate\Support\Facades\DB;

/**
 * Asset tags: the label stuck on each piece of equipment, "PRJ-0007".
 *
 * The letters come from the category and the number counts on from the
 * highest one in use with those letters, so two units never share a tag (the
 * column is unique as well). Capitals, digits and dashes, at most 30.
 */
final class AssetTags
{
    public const MAX = 30;

    public const PATTERN = '/^[A-Z0-9](?:[A-Z0-9-]{0,28}[A-Z0-9])?$/';

    public static function normalize(?string $tag): string
    {
        $tag = strtoupper(trim((string) $tag));
        $tag = preg_replace('/[\s_]+/', '-', $tag) ?? '';

        return trim(preg_replace('/-{2,}/', '-', $tag) ?? '', '-');
    }

    /**
     * The next $count tags for a category.
     *
     * @param  array<string, int>  $counters  prefix => highest number handed out so far in this run
     * @return list<string>
     */
    public static function next(string $category, int $count, array &$counters = []): array
    {
        $prefix = Equipment::prefixOf($category);
        $counters[$prefix] ??= self::highest($prefix);

        $tags = [];
        for ($i = 0; $i < $count; $i++) {
            $counters[$prefix]++;
            $tags[] = sprintf('%s-%04d', $prefix, $counters[$prefix]);
        }

        return $tags;
    }

    /** The highest number used after "$prefix-" so far. */
    public static function highest(string $prefix): int
    {
        $highest = 0;
        $tags = DB::table('equipment')->where('asset_tag', 'like', $prefix.'-%')->pluck('asset_tag');
        foreach ($tags as $tag) {
            $rest = substr((string) $tag, strlen($prefix) + 1);
            if ($rest !== '' && ctype_digit($rest)) {
                $highest = max($highest, (int) $rest);
            }
        }

        return $highest;
    }
}

<?php

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One page of a long list: the rows of the page asked for and how many there
 * are in all. A page past the end answers the last one, so a list that got
 * shorter never opens empty.
 */
final class ListPage
{
    public const SIZE = 25;

    public const MOST = 100;

    /** @return array<string, string> what a request for a page may say */
    public static function rules(): array
    {
        return [
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:5|max:'.self::MOST,
        ];
    }

    /**
     * @param  array<string, mixed>  $ask  what the request said, by the rules above
     * @param  callable(Collection): iterable<mixed>  $present  the page's models as the screen reads them
     * @return array{rows: list<mixed>, total: int, page: int, per_page: int}
     */
    public static function of(Builder $query, array $ask, callable $present): array
    {
        $size = (int) ($ask['per_page'] ?? self::SIZE);
        $total = $query->toBase()->getCountForPagination();
        $page = min((int) ($ask['page'] ?? 1), max(1, (int) ceil($total / $size)));

        return [
            'rows' => $total === 0 ? [] : collect($present($query->forPage($page, $size)->get()))->values()->all(),
            'total' => $total,
            'page' => $page,
            'per_page' => $size,
        ];
    }
}

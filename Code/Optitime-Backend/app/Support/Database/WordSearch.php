<?php

namespace App\Support\Database;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Finding rows by what a person typed: every word has to be somewhere in the
 * columns, in any order, so "أحمد هندسة" finds Ahmad of engineering.
 */
final class WordSearch
{
    /**
     * What a person types is text, never a pattern: this marks the wildcards
     * in it as letters, so a search for "100%" looks for that text. Not a
     * backslash: MySQL takes one inside a string literal as an escape of its
     * own while SQLite does not, and the same query would mean two things.
     */
    private const ESCAPE = '~';

    /**
     * @template T of Builder
     *
     * @param  T  $query
     * @param  list<string>  $columns
     * @return T
     */
    public static function in(Builder $query, ?string $typed, array $columns): Builder
    {
        foreach (preg_split('/\s+/u', (string) $typed, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(function (Builder $either) use ($columns, $word) {
                $grammar = $either->getGrammar();
                foreach ($columns as $column) {
                    $either->orWhereRaw($grammar->wrap($column)." like ? escape '".self::ESCAPE."'", ['%'.self::literal($word).'%']);
                }
            });
        }

        return $query;
    }

    private static function literal(string $word): string
    {
        return strtr($word, [
            self::ESCAPE => self::ESCAPE.self::ESCAPE,
            '%' => self::ESCAPE.'%',
            '_' => self::ESCAPE.'_',
        ]);
    }
}

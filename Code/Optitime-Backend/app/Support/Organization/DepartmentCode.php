<?php

namespace App\Support\Organization;

/**
 * A department's code: two to four capital letters (CS, SE, ACC), unique
 * across the institution, because it goes into the university numbers of the
 * department's students (plan: departments.code).
 */
final class DepartmentCode
{
    public const PATTERN = '/^[A-Z]{2,4}$/';

    /** Words that carry no meaning in a code. */
    private const FILLER = ['AND', 'OF', 'THE', 'FOR', 'IN', 'ON'];

    public static function normalize(?string $value): string
    {
        return strtoupper(trim((string) $value));
    }

    public static function isValid(?string $value): bool
    {
        return (bool) preg_match(self::PATTERN, (string) $value);
    }

    /**
     * A code for a department that has none of this shape yet, from its
     * English name: the initials of its words (Software Engineering → SE),
     * or the start of its one word (Accounting → ACC), with further tries
     * when those are taken.
     *
     * @param  list<string>  $taken  codes already in use
     */
    public static function suggest(string $nameEn, string $current = '', array $taken = []): string
    {
        $taken = array_flip(array_map([self::class, 'normalize'], $taken));
        $free = static fn (string $code): bool => self::isValid($code) && ! isset($taken[$code]);

        // A code that is already letters of the right length is kept, in capitals.
        $upper = self::normalize($current);
        if ($free($upper)) {
            return $upper;
        }

        $words = array_values(array_filter(
            preg_split('/[^A-Z]+/', self::normalize($nameEn)) ?: [],
            fn (string $word) => $word !== '' && ! in_array($word, self::FILLER, true),
        ));
        if ($words === []) {
            $words = array_values(array_filter(preg_split('/[^A-Z]+/', $upper) ?: []));
        }

        $first = $words[0] ?? '';
        $candidates = [];
        if (count($words) > 1) {
            $candidates[] = substr(implode('', array_map(fn (string $w) => $w[0], $words)), 0, 4);
        }
        $candidates[] = substr($first, 0, 3);
        $candidates[] = substr($first, 0, 4);
        if (isset($words[1])) {
            $candidates[] = substr($first, 0, 2).$words[1][0];
            $candidates[] = substr($first, 0, 3).$words[1][0];
        }
        $candidates[] = substr($first, 0, 2);

        foreach ($candidates as $candidate) {
            if ($free($candidate)) {
                return $candidate;
            }
        }

        // Every sensible reading is taken: the first two letters and a third
        // that makes it unique.
        $stem = str_pad(substr($first, 0, 2), 2, 'D');
        foreach (range('A', 'Z') as $letter) {
            if ($free($stem.$letter)) {
                return $stem.$letter;
            }
        }
        foreach (range('A', 'Z') as $a) {
            foreach (range('A', 'Z') as $b) {
                if ($free($stem.$a.$b)) {
                    return $stem.$a.$b;
                }
            }
        }

        throw new \RuntimeException('No department code is left for '.$nameEn);
    }
}

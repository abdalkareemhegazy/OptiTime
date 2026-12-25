<?php

namespace Database\Seeders\Curriculum\Syllabi;

use RuntimeException;

/**
 * Where each course's syllabus is written: the university's own courses in
 * one class, each faculty's in classes by year, and each department's in
 * two (its required courses with its draft electives, and its electives).
 *
 * A syllabus is written once for every department that teaches the course:
 * `university.91` is the Arabic of all six departments, `common.12` the Data
 * Structures of both informatics departments, `software.54` Machine Learning
 * in software engineering alone. A faculty may teach a university course in
 * its own way (`university.95.business`, Business English).
 *
 * Each part has fifteen topics, «Arabic | English», in the order taught.
 */
final class Syllabi
{
    /** The classes holding each faculty's syllabi. */
    public const FACULTIES = [
        'informatics' => [
            InformaticsYear1Syllabi::class,
            InformaticsYear2Syllabi::class,
            InformaticsYear3Syllabi::class,
            InformaticsElectivesSyllabi::class,
            SoftwareSyllabi::class,
            SoftwareElectivesSyllabi::class,
            NetworksSyllabi::class,
            NetworksElectivesSyllabi::class,
        ],
        'civil' => [
            CivilYear1Syllabi::class,
            CivilYear2Syllabi::class,
            CivilYear3Syllabi::class,
            CivilYear4Syllabi::class,
            StructuresSyllabi::class,
            StructuresElectivesSyllabi::class,
            TransportSyllabi::class,
            TransportElectivesSyllabi::class,
        ],
        'business' => [
            BusinessYear1Syllabi::class,
            BusinessYear2Syllabi::class,
            BusinessYear3Syllabi::class,
            AccountingSyllabi::class,
            AccountingElectivesSyllabi::class,
            MarketingSyllabi::class,
            MarketingElectivesSyllabi::class,
        ],
    ];

    /**
     * Every syllabus a faculty's courses can have, the university's included.
     *
     * @return array<string, array{theory?: list<string>, lab?: list<string>}>
     */
    public static function of(string $faculty): array
    {
        $all = UniversitySyllabi::SYLLABI;
        foreach (self::FACULTIES[$faculty] ?? [] as $class) {
            foreach ($class::SYLLABI as $key => $syllabus) {
                if (isset($all[$key])) {
                    throw new RuntimeException("The syllabus {$key} is written twice ({$class}).");
                }
                $all[$key] = $syllabus;
            }
        }

        return $all;
    }

    /**
     * The syllabus of one course of the curriculum (as `CurriculumSeeder::catalogue`
     * describes it) in one of the faculty's departments, or null.
     *
     * @param  array<string, array{theory?: list<string>, lab?: list<string>}>  $syllabi  from `of`
     * @param  array<string, mixed>  $course
     * @return array{key: string, theory?: list<string>, lab?: list<string>}|null
     */
    public static function find(array $syllabi, string $faculty, string $department, array $course): ?array
    {
        $number = (int) $course['number'];
        $keys = match (true) {
            // The university's courses, and English 3 of the 2019 plans.
            $course['origin'] === 'university' || ($course['origin'] === 'previous' && $number === 85) => ["university.{$number}.{$faculty}", "university.{$number}"],
            in_array($course['origin'], ['common', 'previous'], true) => ["{$course['origin']}.{$number}"],
            default => ["{$department}.{$number}"],
        };
        foreach ($keys as $key) {
            if (isset($syllabi[$key])) {
                return ['key' => $key] + $syllabi[$key];
            }
        }

        return null;
    }

    /**
     * A topic as written, split into its two titles.
     *
     * @return array{0: string, 1: string}
     */
    public static function titles(string $topic): array
    {
        $parts = array_map('trim', explode(' | ', $topic, 2));

        return [$parts[0], $parts[1] ?? ''];
    }
}

<?php

namespace App\Services\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * A version's seating while it is worked out, in memory: its sections and
 * their meetings, the seats each meeting has and has given, and each
 * student's week so far. A student is seated in a whole section, every
 * meeting of it; what it gives is a section for a student.
 *
 * A student takes a course in one section of each of its parts, a theory
 * section and a lab group tied to it, together or not at all: in meetings
 * that clash with nothing else in their week, while each of them has a seat
 * left, and where the sections' restrictions let them in. Of the ways into
 * a course, the emptiest is taken, so its students spread over its sections;
 * of a student's courses, the one with the fewest ways in is placed first,
 * and the others' ways are tried again when one leaves the rest no room.
 */
final class SeatingRun
{
    /** How many steps the search for one student's week may take before it keeps the best it found. */
    private const BUDGET = 2500;

    /** The most ways into one course that are weighed. */
    private const MOST_WAYS = 400;

    /** @var array<string, array{course: string, part: string, parent: ?string, sessions: list<string>, windows: list<array{0: string, 1: int, 2: int, 3: string}>, restrictions: array<string, mixed>}> */
    private array $sections = [];

    /** @var array<string, list<string>> each course's sections */
    private array $byCourse = [];

    /** @var array<string, string> each meeting's section */
    private array $sectionOf = [];

    /** @var array<string, int> each meeting's seats: the section's or the room's, whichever is fewer */
    private array $limit = [];

    /** @var array<string, int> each meeting's seats given */
    private array $taken = [];

    /** @var array<string, array<string, true>> who sits in each meeting */
    private array $seated = [];

    /** @var array<string, list<array{0: string, 1: int, 2: int, 3: string}>> each student's week: day, start, end, weeks */
    private array $weeks = [];

    /** @var array<string, array<string, string>> student => "course|part" => the section they sit in */
    private array $partOf = [];

    /** @var array<string, array{0: ?int, 1: ?int}> each course's lowest and highest year */
    private array $years = [];

    /** @var array<string, list<list<string>>> each course's ways in: a section of each of its parts */
    private array $ways = [];

    /** @var array<string, list<bool>> whether each way covers every part of the course */
    private array $whole = [];

    /** @var array<string, int> students placed in each course by this run */
    private array $placed = [];

    /** @var array<string, array{section_id: string, student_id: string}> the sections given, by "section|student" */
    private array $rows = [];

    /* ---- What there is -------------------------------------------------------------------- */

    /** @param  array<string, mixed>  $restrictions */
    public function addSection(string $id, string $course, string $part, ?string $parent, array $restrictions): void
    {
        if (isset($this->sections[$id])) {
            return;
        }
        $this->sections[$id] = ['course' => $course, 'part' => $part, 'parent' => $parent, 'sessions' => [], 'windows' => [], 'restrictions' => $restrictions];
        $this->byCourse[$course][] = $id;
    }

    /** @param  array{0: string, 1: int, 2: int, 3: string}  $window */
    public function addMeeting(string $section, string $session, int $limit, array $window): void
    {
        $this->sections[$section]['sessions'][] = $session;
        $this->sections[$section]['windows'][] = $window;
        $this->sectionOf[$session] = $section;
        $this->limit[$session] = max(0, $limit);
        $this->taken[$session] ??= 0;
    }

    public function setYears(string $course, ?int $min, ?int $max): void
    {
        $this->years[$course] = [$min, $max];
    }

    /** @param  list<array{0: string, 1: int, 2: int, 3: string}>  $windows  meetings the student already has, here or in another version in force */
    public function addToWeek(string $student, array $windows): void
    {
        foreach ($windows as $window) {
            $this->weeks[$student][] = $window;
        }
    }

    /**
     * A section somebody already holds (given by hand): its meetings' seats
     * count, and it fixes the student's section of that part. Its meetings
     * are in the student's week already (addToWeek).
     */
    public function hold(string $section, string $student): void
    {
        if (! isset($this->sections[$section])) {
            return;
        }
        foreach ($this->sections[$section]['sessions'] as $session) {
            if (! isset($this->seated[$session][$student])) {
                $this->seated[$session][$student] = true;
                $this->taken[$session] = ($this->taken[$session] ?? 0) + 1;
            }
        }
        $this->partOf[$student][$this->sections[$section]['course'].'|'.$this->sections[$section]['part']] = $section;
    }

    /* ---- One student's courses ---------------------------------------------------------- */

    /**
     * Seats a student in as many of their needs as fit together: each need
     * is one course of those it names (a required course names one, an
     * elective place the group's), in a way into it.
     *
     * @param  array{program_id: ?string, year_level: int, gender: ?string}  $profile
     * @param  list<list<string>>  $needs
     * @return int the needs met
     */
    public function seat(string $student, array $profile, array $needs): int
    {
        $candidates = [];
        foreach ($needs as $i => $courses) {
            $list = [];
            foreach ($courses as $course) {
                if (! $this->mayTake($course, $profile)) {
                    continue;
                }
                foreach ($this->waysInto($course) as $w => $way) {
                    $windows = $this->open($student, $course, $way, $profile);
                    if ($windows === null) {
                        continue;
                    }
                    $list[] = [$course, $w, $windows, $this->whole[$course][$w] ? 0 : 1, $this->placed[$course] ?? 0, $this->fullness($course, $way, $student)];
                }
            }
            if ($list === []) {
                continue;
            }
            // A way that covers the whole course first; then the course fewest have
            // taken (an elective place); then the emptiest sections.
            usort($list, fn (array $a, array $b) => [$a[3], $a[4], $a[5], $a[1]] <=> [$b[3], $b[4], $b[5], $b[1]]);
            $candidates[$i] = $list;
        }
        if ($candidates === []) {
            return 0;
        }

        $order = array_keys($candidates);
        usort($order, fn (int $a, int $b) => [count($candidates[$a]), $a] <=> [count($candidates[$b]), $b]);
        $total = count($order);
        $best = [];
        $path = [];
        $steps = 0;
        $search = function (int $depth, array $week, array $chosen) use (&$search, &$best, &$path, &$steps, $order, $candidates, $total): bool {
            if (count($path) > count($best)) {
                $best = $path;
                if (count($best) === $total) {
                    return true;
                }
            }
            if ($depth === $total || count($path) + ($total - $depth) <= count($best)) {
                return false;
            }
            if (++$steps > self::BUDGET) {
                return true;
            }
            foreach ($candidates[$order[$depth]] as [$course, $w, $windows]) {
                if (isset($chosen[$course]) || self::clashes($windows, $week)) {
                    continue;
                }
                $path[] = [$course, $w];
                if ($search($depth + 1, [...$week, ...$windows], $chosen + [$course => true])) {
                    return true;
                }
                array_pop($path);
            }

            // This need left unmet, the rest may still be.
            return $search($depth + 1, $week, $chosen);
        };
        $search(0, [], []);

        foreach ($best as [$course, $w]) {
            $this->take($student, $course, $this->ways[$course][$w]);
        }

        return count($best);
    }

    /* ---- One section at a time (the department-wide pass) --------------------------------------- */

    /** Whether the student sits in the section: in any of its meetings. */
    public function sits(string $section, string $student): bool
    {
        foreach ($this->sections[$section]['sessions'] ?? [] as $session) {
            if (isset($this->seated[$session][$student])) {
                return true;
            }
        }

        return false;
    }

    /** The seats a section has left: those of its fullest meeting. */
    public function seatsLeft(string $section): int
    {
        $sessions = $this->sections[$section]['sessions'] ?? [];

        return $sessions === [] ? 0 : min(array_map(fn (string $session) => max(0, ($this->limit[$session] ?? 0) - ($this->taken[$session] ?? 0)), $sessions));
    }

    public function sectionIn(string $student, string $key): ?string
    {
        return $this->partOf[$student][$key] ?? null;
    }

    /** Whether one of the section's meetings clashes with the student's week. */
    public function busyIn(string $section, string $student): bool
    {
        return self::clashes($this->sections[$section]['windows'] ?? [], $this->weeks[$student] ?? []);
    }

    /** Seats the student in every meeting of the section. */
    public function seatIn(string $section, string $student, string $key): void
    {
        foreach ($this->sections[$section]['sessions'] as $session) {
            $this->give($session, $student);
        }
        foreach ($this->sections[$section]['windows'] as $window) {
            $this->weeks[$student][] = $window;
        }
        $this->partOf[$student][$key] = $section;
        $this->rows[$section.'|'.$student] = ['section_id' => $section, 'student_id' => $student];
    }

    /** @return list<array{section_id: string, student_id: string}> the sections given, each to a student */
    public function rows(): array
    {
        return array_values($this->rows);
    }

    /* ---- Inner workings ------------------------------------------------------------------------ */

    /** @param  array{program_id: ?string, year_level: int, gender: ?string}  $profile */
    private function mayTake(string $course, array $profile): bool
    {
        [$min, $max] = $this->years[$course] ?? [null, null];

        return ($min === null || $profile['year_level'] >= $min) && ($max === null || $profile['year_level'] <= $max);
    }

    /**
     * Each way into a course: a section of each part with no section above it
     * (its theory sections, or lab groups standing alone), and with each, a
     * section of each part tied to it. Ways whose own meetings clash are left
     * out.
     *
     * @return list<list<string>>
     */
    private function waysInto(string $course): array
    {
        if (isset($this->ways[$course])) {
            return $this->ways[$course];
        }
        $roots = [];
        $children = [];
        $parts = [];
        foreach ($this->byCourse[$course] ?? [] as $id) {
            $section = $this->sections[$id];
            if ($section['sessions'] === []) {
                continue;
            }
            $parts[$section['part']] = true;
            $parent = $section['parent'];
            if ($parent !== null && isset($this->sections[$parent]) && $this->sections[$parent]['sessions'] !== []) {
                $children[$parent][$section['part']][] = $id;
            } else {
                $roots[$section['part']][] = $id;
            }
        }
        ksort($roots);

        $ways = $roots === [] ? [] : [[]];
        foreach ($roots as $ids) {
            $next = [];
            foreach ($ways as $way) {
                foreach ($ids as $id) {
                    $grown = [[...$way, $id]];
                    foreach ($children[$id] ?? [] as $childIds) {
                        $wider = [];
                        foreach ($grown as $partial) {
                            foreach ($childIds as $child) {
                                $wider[] = [...$partial, $child];
                            }
                        }
                        $grown = $wider;
                    }
                    array_push($next, ...$grown);
                }
            }
            $ways = array_slice($next, 0, self::MOST_WAYS);
        }

        $kept = [];
        $whole = [];
        foreach ($ways as $way) {
            $windows = [];
            $covered = [];
            foreach ($way as $id) {
                array_push($windows, ...$this->sections[$id]['windows']);
                $covered[$this->sections[$id]['part']] = true;
            }
            if (self::clashAmong($windows)) {
                continue;
            }
            $kept[] = $way;
            $whole[] = count($covered) === count($parts);
        }

        $this->whole[$course] = $whole;

        return $this->ways[$course] = $kept;
    }

    /**
     * Whether the student can take this way in, and if so the meetings it adds
     * to their week; null when a section is closed to them, full, or clashes.
     *
     * @param  list<string>  $way
     * @param  array{program_id: ?string, year_level: int, gender: ?string}  $profile
     * @return list<array{0: string, 1: int, 2: int, 3: string}>|null
     */
    private function open(string $student, string $course, array $way, array $profile): ?array
    {
        $adds = [];
        foreach ($way as $id) {
            $section = $this->sections[$id];
            $held = $this->partOf[$student][$course.'|'.$section['part']] ?? null;
            if ($held !== null) {
                if ($held !== $id) {
                    return null;
                }

                continue;
            }
            if (! self::admits($section['restrictions'], $profile)) {
                return null;
            }
            foreach ($section['sessions'] as $session) {
                if (($this->taken[$session] ?? 0) >= ($this->limit[$session] ?? 0)) {
                    return null;
                }
            }
            array_push($adds, ...$section['windows']);
        }
        if ($adds === [] || self::clashes($adds, $this->weeks[$student] ?? [])) {
            return null;
        }

        return $adds;
    }

    /** How full the way's sections are, at the fullest of the meetings the student would join. */
    private function fullness(string $course, array $way, string $student): float
    {
        $fullest = 0.0;
        foreach ($way as $id) {
            $section = $this->sections[$id];
            if (($this->partOf[$student][$course.'|'.$section['part']] ?? null) === $id) {
                continue;
            }
            foreach ($section['sessions'] as $session) {
                $fullest = max($fullest, ($this->taken[$session] ?? 0) / max(1, $this->limit[$session] ?? 1));
            }
        }

        return $fullest;
    }

    /** @param  list<string>  $way */
    private function take(string $student, string $course, array $way): void
    {
        foreach ($way as $id) {
            $section = $this->sections[$id];
            $key = $course.'|'.$section['part'];
            if (($this->partOf[$student][$key] ?? null) === $id) {
                continue;
            }
            foreach ($section['sessions'] as $session) {
                $this->give($session, $student);
            }
            foreach ($section['windows'] as $window) {
                $this->weeks[$student][] = $window;
            }
            $this->partOf[$student][$key] = $id;
            $this->rows[$id.'|'.$student] = ['section_id' => $id, 'student_id' => $student];
        }
        $this->placed[$course] = ($this->placed[$course] ?? 0) + 1;
    }

    private function give(string $session, string $student): void
    {
        if (isset($this->seated[$session][$student])) {
            return;
        }
        $this->seated[$session][$student] = true;
        $this->taken[$session] = ($this->taken[$session] ?? 0) + 1;
    }

    /**
     * Whether a section's restrictions let a student in: its programmes, its
     * years, its gender; one not set lets everybody in.
     *
     * @param  array<string, mixed>  $restrictions
     * @param  array{program_id: ?string, year_level: int, gender: ?string}  $profile
     */
    public static function admits(array $restrictions, array $profile): bool
    {
        $programs = array_map('strval', (array) ($restrictions['programs'] ?? []));
        if ($programs !== [] && ! in_array((string) $profile['program_id'], $programs, true)) {
            return false;
        }
        $levels = array_map('intval', (array) ($restrictions['levels'] ?? []));
        if ($levels !== [] && ! in_array((int) $profile['year_level'], $levels, true)) {
            return false;
        }
        $gender = $restrictions['gender'] ?? null;

        return $gender === null || $gender === '' || (string) ($profile['gender'] ?? '') === (string) $gender;
    }

    /**
     * Whether any of these meetings meets any of those: the same day, the
     * hours overlapping, in a week both are held.
     *
     * @param  list<array{0: string, 1: int, 2: int, 3: string}>  $these
     * @param  list<array{0: string, 1: int, 2: int, 3: string}>  $those
     */
    private static function clashes(array $these, array $those): bool
    {
        foreach ($these as [$day, $start, $end, $weeks]) {
            foreach ($those as [$otherDay, $otherStart, $otherEnd, $otherWeeks]) {
                if ($day === $otherDay && $start < $otherEnd && $otherStart < $end && WeekPattern::overlaps($weeks, $otherWeeks)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param  list<array{0: string, 1: int, 2: int, 3: string}>  $windows */
    private static function clashAmong(array $windows): bool
    {
        $count = count($windows);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                if (self::clashes([$windows[$i]], [$windows[$j]])) {
                    return true;
                }
            }
        }

        return false;
    }
}

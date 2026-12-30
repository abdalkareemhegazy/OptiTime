<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

/**
 * How good a week is, out of 100, from the eight soft rules (Phase 6, step 8;
 * the plan: "the quality score from the eight weighted soft rules, with its
 * breakdown").
 *
 * Each rule is measured on its own ground — the lectures, the teachers' days,
 * the pairs of lectures that share students, the hours of the week — as a
 * score out of 100 with the figures behind it. The week's score is their
 * average, weighted as the scheduling rules weigh them; a rule switched off,
 * weighted 0, or with nothing to measure in this week does not count. Each
 * measure follows the engine's own penalty for its rule, so a week the engine
 * prefers scores higher here.
 *
 * Measuring also finds what the conflicts list names as soft conflicts: a
 * lecture outside its teacher's preferred hours, students in two lectures at
 * once or idle for hours between them, a teacher's long run of lectures or a
 * day past its limit, a room fuller than the fill threshold, a scoped wish
 * not met.
 */
final class QualityReport
{
    /** The eight soft rules, in the order they are shown. */
    public const RULES = [
        'instructor_preferences',
        'student_gaps',
        'load_balance',
        'avoid_back_to_back',
        'morning_preference',
        'spread_over_day',
        'department_proximity',
        'max_daily_lectures',
    ];

    /** Students idle this many steps of the grid or more between two lectures: a conflict. */
    public const LONG_GAP_STEPS = 3;

    /** A teacher's run of this many lectures, each straight into the next: a conflict. */
    public const LONG_RUN = 3;

    /** The credit of an afternoon lecture of a teacher who gave no preferred hours. */
    private const AFTERNOON_CREDIT = 0.75;

    /** @var array<string, array<string, mixed>> */
    private array $rules = [];

    /** @var list<array{type:string,indexes:list<int>,meta:array<string,mixed>}> */
    private array $findings = [];

    private ?float $score = null;

    /** @var list<array{0: string, 1: string, 2: list<int>}>|null */
    private ?array $teacherDays = null;

    private function __construct(private readonly WeekUnderCheck $week) {}

    public static function measure(WeekUnderCheck $week): self
    {
        $report = new self($week);
        $report->run();

        return $report;
    }

    /** The week's score out of 100; null when no rule counts. */
    public function score(): ?float
    {
        return $this->score;
    }

    /** @return array<string, array<string, mixed>> each rule's measure, by its key */
    public function rules(): array
    {
        return $this->rules;
    }

    /**
     * What the measures found that is worth a conflict of its own.
     *
     * @return list<array{type:string,indexes:list<int>,meta:array<string,mixed>}>
     */
    public function findings(): array
    {
        return $this->findings;
    }

    /** @return array{score: ?float, rules: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return ['score' => $this->score, 'rules' => array_values($this->rules)];
    }

    private function run(): void
    {
        $settings = $this->week->settings;
        $measures = [
            'instructor_preferences' => $this->preferences(),
            'student_gaps' => $this->studentGaps(),
            'load_balance' => $this->loadBalance(),
            'avoid_back_to_back' => $this->backToBack(),
            'morning_preference' => $this->morning(),
            'spread_over_day' => $this->spread(),
            'department_proximity' => $this->proximity(),
            'max_daily_lectures' => $this->dailyLimit(),
        ];

        $weighted = 0.0;
        $weights = 0.0;
        foreach (self::RULES as $key) {
            $soft = $settings->getSoft($key);
            $measure = $measures[$key];
            $counts = $soft['enabled'] && $soft['weight'] > 0 && $measure['units'] > 0;
            $this->rules[$key] = [
                'key' => $key,
                'enabled' => $soft['enabled'],
                'weight' => round((float) $soft['weight'], 2),
                'counts' => $counts,
                'score' => round($measure['score'], 1),
                'units' => $measure['units'],
                'missed' => $measure['missed'],
                'figures' => $measure['figures'],
            ];
            if ($counts) {
                $weighted += $soft['weight'] * $measure['score'];
                $weights += $soft['weight'];
            }
        }
        $this->score = $weights > 0 ? round($weighted / $weights, 1) : null;

        $this->fillThreshold();
        $this->wishes();
    }

    /* ---- The eight rules ------------------------------------------------------------------- */

    /**
     * Lectures inside the hours their teacher prefers, and out of the hours
     * they closed; for a teacher who gave none, a morning lecture is as good
     * as it gets and an afternoon one nearly so.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function preferences(): array
    {
        $ctx = $this->week->ctx;
        $closedIsWall = $this->week->settings->isHardEnabled('instructor_availability');
        $units = 0;
        $credit = 0.0;
        $outside = 0;
        $closed = 0;
        $afternoon = 0;
        foreach ($this->week->assignments as $index => $placement) {
            $event = $this->week->events[$index] ?? null;
            if ($event === null) {
                continue;
            }
            $units++;
            $preferred = $ctx->instructorPreferredAvailabilityByInstructorId[$event->instructorId] ?? [];
            $unavailable = $ctx->instructorUnavailableAvailabilityByInstructorId[$event->instructorId] ?? [];
            if (self::overlapsAny($placement, $unavailable)) {
                $closed++;
                // A wall already names it among the hard conflicts.
                if (! $closedIsWall) {
                    $this->find('preference_violated', [$index], ['teacher_id' => $event->instructorId, 'reason' => 'closed']);
                }

                continue;
            }
            if ($preferred !== [] && ! self::insideAny($placement, $preferred)) {
                $outside++;
                $this->find('preference_violated', [$index], ['teacher_id' => $event->instructorId, 'reason' => 'outside']);

                continue;
            }
            if ($preferred === [] && $placement->startMin >= 12 * 60) {
                $afternoon++;
                $credit += self::AFTERNOON_CREDIT;

                continue;
            }
            $credit++;
        }

        return [
            'score' => $units > 0 ? 100 * $credit / $units : 100.0,
            'units' => $units,
            'missed' => $outside + $closed,
            'figures' => ['outside' => $outside, 'closed' => $closed, 'afternoon' => $afternoon],
        ];
    }

    /**
     * Pairs of lectures that share students on one day: neither at the same
     * time nor hours apart, a short break between them best — as the engine
     * prices them.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function studentGaps(): array
    {
        $week = $this->week;
        $step = max(5, $week->settings->stepMinutes());
        $bySection = [];
        foreach ($week->assignments as $index => $placement) {
            $event = $week->events[$index] ?? null;
            if ($event !== null) {
                $bySection[$event->courseSectionId][] = (int) $index;
            }
        }

        $seen = [];
        $units = 0;
        $credit = 0.0;
        $clashes = 0;
        $long = 0;
        $idle = 0;
        $idlePairs = 0;
        foreach ($week->ctx->sectionPairsWithSharedStudents as $pair) {
            [$a, $b] = [(string) $pair[0], (string) $pair[1]];
            $key = $a < $b ? $a.'|'.$b : $b.'|'.$a;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            foreach ($bySection[$a] ?? [] as $i) {
                foreach ($bySection[$b] ?? [] as $j) {
                    // A section with itself: each pair of its lectures once.
                    if ($a === $b && $j <= $i) {
                        continue;
                    }
                    $one = $week->assignments[$i];
                    $two = $week->assignments[$j];
                    if ($one->day !== $two->day || ! WeekPattern::overlaps($one->weeks, $two->weeks)) {
                        continue;
                    }
                    [$first, $second, $firstIndex, $secondIndex] = $one->startMin <= $two->startMin
                        ? [$one, $two, $i, $j]
                        : [$two, $one, $j, $i];
                    $gap = $second->startMin - $first->endMin;
                    $cost = match (true) {
                        $gap < 0 => 4.0,
                        $gap === 0 => 1.0,
                        $gap === $step => 0.5,
                        default => min(3.0, $gap / $step),
                    };
                    $units++;
                    $credit += max(0.0, min(1.0, 1 - ($cost - 0.5) / 3.5));
                    if ($gap < 0) {
                        $clashes++;
                        // One section twice at once is a hard conflict already.
                        if ($a === $b) {
                            continue;
                        }
                        $this->find('cohort_clash', [$firstIndex, $secondIndex], [
                            'sections' => [$week->events[$firstIndex]->courseSectionId, $week->events[$secondIndex]->courseSectionId],
                            'day' => $first->day,
                        ]);
                    } else {
                        $idle += $gap;
                        $idlePairs++;
                        if ($gap >= self::LONG_GAP_STEPS * $step) {
                            $long++;
                            $this->find('gap_too_long', [$firstIndex, $secondIndex], [
                                'sections' => [$week->events[$firstIndex]->courseSectionId, $week->events[$secondIndex]->courseSectionId],
                                'day' => $first->day,
                                'gap' => $gap,
                            ]);
                        }
                    }
                }
            }
        }

        return [
            'score' => $units > 0 ? 100 * $credit / $units : 100.0,
            'units' => $units,
            'missed' => $clashes + $long,
            'figures' => [
                'clashes' => $clashes,
                'long' => $long,
                'average_gap' => $idlePairs > 0 ? (int) round($idle / $idlePairs) : 0,
            ],
        ];
    }

    /**
     * The teachers' lectures as even as they can be: one minus how far their
     * counts spread around the average, as a share of it.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function loadBalance(): array
    {
        $counts = [];
        foreach ($this->week->assignments as $index => $placement) {
            $event = $this->week->events[$index] ?? null;
            if ($event !== null) {
                $counts[$event->instructorId] = ($counts[$event->instructorId] ?? 0) + 1;
            }
        }
        $teachers = count($counts);
        if ($teachers < 2) {
            return ['score' => 100.0, 'units' => 0, 'missed' => 0, 'figures' => ['teachers' => $teachers]];
        }
        $mean = array_sum($counts) / $teachers;
        $variance = 0.0;
        foreach ($counts as $count) {
            $variance += ($count - $mean) ** 2;
        }
        $spread = sqrt($variance / $teachers);
        arsort($counts);
        $most = array_key_first($counts);
        $least = array_key_last($counts);

        return [
            'score' => 100 * max(0.0, 1 - $spread / $mean),
            'units' => $teachers,
            'missed' => 0,
            'figures' => [
                'teachers' => $teachers,
                'mean' => round($mean, 1),
                'spread' => round($spread, 1),
                'most' => ['teacher_id' => (string) $most, 'count' => $counts[$most]],
                'least' => ['teacher_id' => (string) $least, 'count' => $counts[$least]],
            ],
        ];
    }

    /**
     * A teacher's day without one class running straight into another;
     * a long run of them is named.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function backToBack(): array
    {
        $units = 0;
        $touching = 0;
        $runs = 0;
        foreach ($this->teacherDays() as [$teacherId, $day, $indexes]) {
            $count = count($indexes);
            if ($count < 2) {
                continue;
            }
            $units += $count - 1;
            $rows = $this->ordered($indexes);
            for ($a = 0; $a < $count; $a++) {
                for ($b = $a + 1; $b < $count; $b++) {
                    if ($this->week->events[$rows[$a]]->courseSectionId !== $this->week->events[$rows[$b]]->courseSectionId
                        && SoftConstraintScorer::touching($this->week->assignments[$rows[$a]]->endMin, $this->week->assignments[$rows[$b]]->startMin)) {
                        $touching++;
                    }
                }
            }
            // Runs of lectures, each starting as the one before it ends.
            $run = [$rows[0]];
            foreach (array_slice($rows, 1) as $index) {
                $before = $this->week->assignments[$run[count($run) - 1]];
                if (SoftConstraintScorer::touching($before->endMin, $this->week->assignments[$index]->startMin)) {
                    $run[] = $index;

                    continue;
                }
                $runs += $this->longRun($teacherId, $day, $run);
                $run = [$index];
            }
            $runs += $this->longRun($teacherId, $day, $run);
        }

        return [
            'score' => $units > 0 ? 100 * (1 - min(1, $touching / $units)) : 100.0,
            'units' => $units,
            'missed' => $touching,
            'figures' => ['touching' => $touching, 'runs' => $runs],
        ];
    }

    /** Names a run long enough to be a conflict; how many it named (0 or 1). */
    private function longRun(string $teacherId, string $day, array $run): int
    {
        $sections = array_unique(array_map(fn (int $index) => $this->week->events[$index]->courseSectionId, $run));
        if (count($run) < self::LONG_RUN || count($sections) < 2) {
            return 0;
        }
        $first = $this->week->assignments[$run[0]];
        $last = $this->week->assignments[$run[count($run) - 1]];
        $this->find('consecutive_hours_exceeded', $run, [
            'teacher_id' => $teacherId,
            'day' => $day,
            'count' => count($run),
            'from' => $first->startMin,
            'to' => $last->endMin,
        ]);

        return 1;
    }

    /**
     * How early the lectures start in their day: the first start of the day
     * counts in full, the last not at all.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function morning(): array
    {
        $starts = [];
        foreach ($this->week->gridCells as $cell) {
            $starts[$cell->day][$cell->startMin] = true;
        }
        $ranks = [];
        $last = [];
        foreach ($starts as $day => $set) {
            $list = array_keys($set);
            sort($list);
            foreach ($list as $rank => $start) {
                $ranks[$day.'|'.$start] = $rank;
            }
            $last[$day] = max(0, count($list) - 1);
        }

        $units = 0;
        $credit = 0.0;
        $beforeNoon = 0;
        $startSum = 0;
        foreach ($this->week->assignments as $placement) {
            $units++;
            $rank = $ranks[$placement->day.'|'.$placement->startMin] ?? 0;
            $max = $last[$placement->day] ?? 0;
            $credit += $max > 0 ? 1 - $rank / $max : 1;
            $startSum += $placement->startMin;
            if ($placement->startMin < 12 * 60) {
                $beforeNoon++;
            }
        }

        return [
            'score' => $units > 0 ? 100 * $credit / $units : 100.0,
            'units' => $units,
            'missed' => 0,
            'figures' => [
                'before_noon' => $beforeNoon,
                'average_start' => $units > 0 ? (int) round($startSum / $units) : 0,
            ],
        ];
    }

    /**
     * The lectures spread over the hours of the week: how crowded its hours
     * are against the least crowded week the same lectures could make.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function spread(): array
    {
        $step = max(5, $this->week->settings->stepMinutes());
        $hours = [];
        foreach ($this->week->gridCells as $cell) {
            $hours[$cell->day.'|'.intdiv($cell->startMin, $step)] = true;
        }
        $counts = [];
        foreach ($this->week->assignments as $placement) {
            $from = intdiv($placement->startMin, $step);
            $to = intdiv(max($placement->startMin + 1, $placement->endMin) - 1, $step);
            for ($bucket = $from; $bucket <= $to; $bucket++) {
                $key = $placement->day.'|'.$bucket;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        $buckets = max(1, count($hours));
        $lectureSteps = array_sum($counts);
        if ($lectureSteps === 0) {
            return ['score' => 100.0, 'units' => 0, 'missed' => 0, 'figures' => []];
        }
        $actual = 0;
        foreach ($counts as $count) {
            $actual += $count * ($count - 1);
        }
        $even = intdiv($lectureSteps, $buckets);
        $extra = $lectureSteps % $buckets;
        $ideal = $extra * ($even + 1) * $even + ($buckets - $extra) * $even * ($even - 1);
        arsort($counts);
        $busiest = (string) array_key_first($counts);
        [$day, $bucket] = explode('|', $busiest);

        return [
            // Smoothed by the lectures themselves, so a small week with one pair
            // together is not marked as badly as a wall at 08:00.
            'score' => 100 * min(1.0, ($ideal + $lectureSteps) / ($actual + $lectureSteps)),
            'units' => $lectureSteps,
            'missed' => 0,
            'figures' => [
                'busiest' => ['day' => $day, 'start' => (int) $bucket * $step, 'count' => $counts[$busiest]],
                'average' => round($lectureSteps / $buckets, 1),
            ],
        ];
    }

    /**
     * A teacher with lectures of two departments in a day, never going
     * straight from one to the other.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function proximity(): array
    {
        $units = 0;
        $tight = 0;
        foreach ($this->teacherDays() as [, , $indexes]) {
            $count = count($indexes);
            for ($a = 0; $a < $count; $a++) {
                $one = $this->week->events[$indexes[$a]];
                if ($one->departmentId === null) {
                    continue;
                }
                for ($b = $a + 1; $b < $count; $b++) {
                    $two = $this->week->events[$indexes[$b]];
                    if ($two->departmentId === null || $two->departmentId === $one->departmentId) {
                        continue;
                    }
                    $units++;
                    $p = $this->week->assignments[$indexes[$a]];
                    $q = $this->week->assignments[$indexes[$b]];
                    [$earlier, $later] = $p->startMin <= $q->startMin ? [$p, $q] : [$q, $p];
                    if (SoftConstraintScorer::touching($earlier->endMin, $later->startMin)) {
                        $tight++;
                    }
                }
            }
        }

        return [
            'score' => $units > 0 ? 100 * (1 - $tight / $units) : 100.0,
            'units' => $units,
            'missed' => $tight,
            'figures' => ['tight' => $tight],
        ];
    }

    /**
     * A teacher's days within the day's limit of lectures.
     *
     * @return array{score: float, units: int, missed: int, figures: array<string, mixed>}
     */
    private function dailyLimit(): array
    {
        $limit = max(1, $this->week->settings->maxDailyLectures());
        $isWall = $this->week->settings->isMaxDailyLecturesHardEnabled();
        $units = 0;
        $over = 0;
        foreach ($this->teacherDays() as [$teacherId, $day, $indexes]) {
            $units++;
            $count = count($indexes);
            if ($count <= $limit) {
                continue;
            }
            $over++;
            // A wall already names it among the hard conflicts.
            if (! $isWall) {
                $this->find('daily_hours_exceeded', $this->ordered($indexes), [
                    'teacher_id' => $teacherId, 'day' => $day, 'count' => $count, 'limit' => $limit,
                ]);
            }
        }

        return [
            'score' => $units > 0 ? 100 * ($units - $over) / $units : 100.0,
            'units' => $units,
            'missed' => $over,
            'figures' => ['over' => $over, 'limit' => $limit],
        ];
    }

    /* ---- Wishes outside the eight ---------------------------------------------------------- */

    /** A room fuller than the fill threshold, where the threshold is a wish. */
    private function fillThreshold(): void
    {
        $settings = $this->week->settings;
        if ($settings->isCapacityThresholdHard()) {
            return;
        }
        $threshold = $settings->capacityThreshold();
        foreach ($this->week->assignments as $index => $placement) {
            $event = $this->week->events[$index] ?? null;
            $room = $this->week->roomById[$placement->roomId] ?? null;
            if ($event === null || $room === null || $room->capacity < 1) {
                continue;
            }
            if ($event->enrollment / $room->capacity > $threshold && $event->enrollment <= $room->capacity) {
                $this->find('room_too_full', [$index], [
                    'room_id' => $room->id, 'enrollment' => $event->enrollment, 'capacity' => $room->capacity,
                    'threshold' => $threshold,
                ]);
            }
        }
    }

    /** A scoped rule that is a wish, not met. */
    private function wishes(): void
    {
        foreach ($this->week->ctx->scoped()->breaches($this->week->assignments, $this->week->events) as $breach) {
            if (! $breach['hard']) {
                $this->find('rule_wish_broken', $breach['indexes'], [
                    'rule' => $breach['rule'], 'count' => $breach['count'], 'message' => $breach['message'],
                ]);
            }
        }
    }

    /* ---- Helpers --------------------------------------------------------------------------- */

    /**
     * Each teacher's lectures by day, as the engine's rules read them (by the
     * teacher carrying each section).
     *
     * @return list<array{0: string, 1: string, 2: list<int>}>
     */
    private function teacherDays(): array
    {
        if ($this->teacherDays !== null) {
            return $this->teacherDays;
        }
        $byDay = [];
        foreach ($this->week->assignments as $index => $placement) {
            $event = $this->week->events[$index] ?? null;
            if ($event !== null) {
                $byDay[$event->instructorId][$placement->day][] = (int) $index;
            }
        }
        $out = [];
        foreach ($byDay as $teacherId => $days) {
            foreach ($days as $day => $indexes) {
                $out[] = [(string) $teacherId, (string) $day, $indexes];
            }
        }

        return $this->teacherDays = $out;
    }

    /**
     * @param  list<int>  $indexes
     * @return list<int> in start order
     */
    private function ordered(array $indexes): array
    {
        usort($indexes, fn (int $a, int $b) => [$this->week->assignments[$a]->startMin, $a] <=> [$this->week->assignments[$b]->startMin, $b]);

        return $indexes;
    }

    /** @param  list<int>  $indexes */
    private function find(string $type, array $indexes, array $meta): void
    {
        $this->findings[] = ['type' => $type, 'indexes' => array_values(array_map('intval', $indexes)), 'meta' => $meta];
    }

    /** @param  list<array{day:string,startMin:int,endMin:int}>  $windows */
    private static function insideAny(Placement $placement, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($window['day'] === $placement->day && $window['startMin'] <= $placement->startMin && $window['endMin'] >= $placement->endMin) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array{day:string,startMin:int,endMin:int}>  $windows */
    private static function overlapsAny(Placement $placement, array $windows): bool
    {
        foreach ($windows as $window) {
            if ($placement->meets($window)) {
                return true;
            }
        }

        return false;
    }
}

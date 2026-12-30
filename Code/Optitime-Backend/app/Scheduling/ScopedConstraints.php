<?php

namespace App\Scheduling;

/**
 * The scoped rules, as the solver reads them.
 *
 * Each rule is about one thing — a teacher, a room, a course, a department, a
 * college, or the whole university — and each is either a wall or a wish. The
 * two are checked the same way and only told apart at the end: the validator
 * takes the walls, the scorer weighs the wishes. That way a rule cannot mean
 * one thing when it is hard and another when it is soft.
 */
final class ScopedConstraints
{
    /** The rules each lecture keeps or breaks on its own: a closed window, the days wished for. */
    private const ABOUT_ONE_LECTURE = ['no_classes_window', 'preferred_days'];

    /** The rules about hours, each day reckoned by itself. */
    private const ABOUT_ONE_DAY = ['max_daily_hours', 'max_consecutive_hours'];

    /** @param list<ScopedRule> $rules */
    private function __construct(private readonly array $rules) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param  iterable<array{scope_type:string,scope_id:?string,rule_key:string,value:array<string,mixed>,is_hard:bool,weight:int}>  $rows
     */
    public static function fromRows(iterable $rows): self
    {
        $rules = [];
        foreach ($rows as $row) {
            $key = (string) ($row['rule_key'] ?? '');
            if (! ScopedRuleCatalogue::isKnown($key)) {
                continue;
            }
            $value = ScopedRuleCatalogue::normalize($key, (array) ($row['value'] ?? []));
            if ($value === null) {
                continue;
            }
            $rules[] = new ScopedRule(
                scopeType: (string) ($row['scope_type'] ?? ScopedRuleCatalogue::GLOBAL_SCOPE),
                scopeId: ($row['scope_id'] ?? null) === null ? null : (string) $row['scope_id'],
                key: $key,
                value: $value,
                hard: (bool) ($row['is_hard'] ?? false),
                weight: max(1, (int) ($row['weight'] ?? 1)),
            );
        }

        return new self($rules);
    }

    public function isEmpty(): bool
    {
        return $this->rules === [];
    }

    /** @return list<ScopedRule> */
    public function rules(): array
    {
        return $this->rules;
    }

    /**
     * Everywhere a week breaks one of these rules.
     *
     * @param  array<int, Placement>  $assignments
     * @param  array<int, PlacementEvent>  $events
     * @return list<array{rule:string,hard:bool,weight:int,count:int,indexes:list<int>,message:string}>
     */
    public function breaches(array $assignments, array $events): array
    {
        if ($this->rules === []) {
            return [];
        }

        $breaches = [];
        foreach ($this->rules as $rule) {
            $mine = [];
            foreach ($assignments as $index => $placement) {
                $event = $events[$index] ?? null;
                if ($event !== null && $rule->covers($event, $placement)) {
                    $mine[(int) $index] = $placement;
                }
            }
            if ($mine === []) {
                continue;
            }

            foreach ($this->breachesOf($rule, $mine) as $breach) {
                $breaches[] = $breach + ['rule' => $rule->key, 'hard' => $rule->hard, 'weight' => $rule->weight];
            }
        }

        return $breaches;
    }

    /**
     * Whether putting this lecture here would break one of the walls.
     *
     * The search needs an answer for one candidate at a time, before it has a
     * whole week to look at, and it must be the same answer the validator
     * would give at the end — otherwise the search builds a week that is then
     * rejected, which is what used to happen: the solver placed a lecture in a
     * closed window and only the final check noticed.
     *
     * Only the walls are asked about. A wish never stops a placement; it makes
     * it cost more, which is the scorer's business.
     *
     * A breach the lecture here takes no part in is not its doing: a lecture
     * already in a closed window, or another day already over its hours, does
     * not close every other place too. So a window or a day is asked about the
     * lecture alone, an hours rule about the lecture's day, and only a breach
     * the lecture is in counts. That also keeps the question cheap when the
     * rule is about many lectures (a college, the whole university): it used
     * to look at the whole week for every place tried.
     *
     * @param  array<int, Placement>  $assignments  what is placed so far
     * @param  array<int, PlacementEvent>  $events
     */
    public function forbidsCandidate(
        PlacementEvent $event,
        Placement $candidate,
        array $assignments,
        array $events,
    ): bool {
        if ($this->rules === []) {
            return false;
        }

        foreach ($this->rules as $rule) {
            // A rule that has nothing to say about this lecture here cannot be
            // broken by putting it here.
            if (! $rule->hard || ! $rule->covers($event, $candidate)) {
                continue;
            }

            if (in_array($rule->key, self::ABOUT_ONE_LECTURE, true)) {
                if ($this->breachesOf($rule, [$event->index => $candidate]) !== []) {
                    return true;
                }

                continue;
            }

            $sameDay = in_array($rule->key, self::ABOUT_ONE_DAY, true);
            $mine = [];
            foreach ($assignments as $index => $placement) {
                if ((int) $index === $event->index || ($sameDay && $placement->day !== $candidate->day)) {
                    continue;
                }
                $other = $events[$index] ?? null;
                if ($other !== null && $rule->covers($other, $placement)) {
                    $mine[(int) $index] = $placement;
                }
            }
            $mine[$event->index] = $candidate;

            foreach ($this->breachesOf($rule, $mine) as $breach) {
                if (in_array($event->index, $breach['indexes'], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * How many times one rule is broken by the lectures it is about: what its
     * breaches count, as `breaches()` reports them. The engines weigh a move
     * against the rules about the moved lecture alone with it.
     *
     * @param  array<int, Placement>  $mine  the placements the rule is about
     */
    public function costOf(ScopedRule $rule, array $mine): int
    {
        $count = 0;
        foreach ($this->breachesOf($rule, $mine) as $breach) {
            $count += $breach['count'];
        }

        return $count;
    }

    /**
     * @param  array<int, Placement>  $mine  the placements this rule is about
     * @return list<array{count:int,indexes:list<int>,message:string}>
     */
    private function breachesOf(ScopedRule $rule, array $mine): array
    {
        return match ($rule->key) {
            'max_daily_hours' => $this->overDailyMinutes($rule, $mine),
            'max_consecutive_hours' => $this->overConsecutiveMinutes($rule, $mine),
            'max_weekly_days' => $this->overWeeklyDays($rule, $mine),
            'no_classes_window' => $this->insideClosedWindow($rule, $mine),
            'preferred_days' => $this->offPreferredDays($rule, $mine),
            default => [],
        };
    }

    /** @param  array<int, Placement>  $mine */
    private function overDailyMinutes(ScopedRule $rule, array $mine): array
    {
        $limit = (int) ($rule->value['minutes'] ?? 0);
        if ($limit <= 0) {
            return [];
        }

        $minutes = [];
        $indexes = [];
        foreach ($mine as $index => $placement) {
            $minutes[$placement->day] = ($minutes[$placement->day] ?? 0) + max(0, $placement->endMin - $placement->startMin);
            $indexes[$placement->day][] = $index;
        }

        $out = [];
        foreach ($minutes as $day => $total) {
            if ($total <= $limit) {
                continue;
            }
            $out[] = [
                // How far over, in whole hours, so one badly overloaded day
                // weighs more than one that is ten minutes long.
                'count' => max(1, (int) ceil(($total - $limit) / 60)),
                'indexes' => $indexes[$day],
                'message' => $rule->describe()." exceeded on {$day}: {$total} minutes against {$limit}",
            ];
        }

        return $out;
    }

    /** @param  array<int, Placement>  $mine */
    private function overConsecutiveMinutes(ScopedRule $rule, array $mine): array
    {
        $limit = (int) ($rule->value['minutes'] ?? 0);
        if ($limit <= 0) {
            return [];
        }

        $byDay = [];
        foreach ($mine as $index => $placement) {
            $byDay[$placement->day][] = ['index' => $index, 'placement' => $placement];
        }

        $out = [];
        foreach ($byDay as $day => $rows) {
            usort($rows, static fn (array $a, array $b): int => $a['placement']->startMin <=> $b['placement']->startMin);

            $runStart = null;
            $runEnd = null;
            $runIndexes = [];
            $close = function () use (&$runStart, &$runEnd, &$runIndexes, $limit, $rule, $day, &$out) {
                if ($runStart !== null && ($runEnd - $runStart) > $limit) {
                    $out[] = [
                        'count' => max(1, (int) ceil((($runEnd - $runStart) - $limit) / 60)),
                        'indexes' => $runIndexes,
                        'message' => $rule->describe()." exceeded on {$day}: ".($runEnd - $runStart)." minutes together against {$limit}",
                    ];
                }
                $runStart = null;
                $runEnd = null;
                $runIndexes = [];
            };

            foreach ($rows as $row) {
                $placement = $row['placement'];
                if ($runEnd !== null && ($placement->startMin - $runEnd) > ScopedRuleCatalogue::CONSECUTIVE_GAP_MINUTES) {
                    $close();
                }
                $runStart ??= $placement->startMin;
                $runEnd = max($runEnd ?? 0, $placement->endMin);
                $runIndexes[] = $row['index'];
            }
            $close();
        }

        return $out;
    }

    /** @param  array<int, Placement>  $mine */
    private function overWeeklyDays(ScopedRule $rule, array $mine): array
    {
        $limit = (int) ($rule->value['days_count'] ?? 0);
        if ($limit <= 0) {
            return [];
        }

        $days = [];
        foreach ($mine as $placement) {
            $days[$placement->day] = true;
        }
        $used = count($days);
        if ($used <= $limit) {
            return [];
        }

        return [[
            'count' => $used - $limit,
            'indexes' => array_map('intval', array_keys($mine)),
            'message' => $rule->describe().": {$used} days against {$limit}",
        ]];
    }

    /** @param  array<int, Placement>  $mine */
    private function insideClosedWindow(ScopedRule $rule, array $mine): array
    {
        $day = (string) ($rule->value['day'] ?? '');
        $start = TimeUtil::toMinutes((string) ($rule->value['start'] ?? '00:00'));
        $end = TimeUtil::toMinutes((string) ($rule->value['end'] ?? '00:00'));
        if ($end <= $start) {
            return [];
        }

        $out = [];
        foreach ($mine as $index => $placement) {
            // No day named means every day of the week.
            if ($day !== '' && $placement->day !== $day) {
                continue;
            }
            if (! TimeUtil::intervalsOverlap($placement->startMin, $placement->endMin, $start, $end)) {
                continue;
            }
            $out[] = [
                'count' => 1,
                'indexes' => [$index],
                'message' => $rule->describe().': event index '.$index.' falls inside a closed window',
            ];
        }

        return $out;
    }

    /** @param  array<int, Placement>  $mine */
    private function offPreferredDays(ScopedRule $rule, array $mine): array
    {
        $days = array_map('strval', (array) ($rule->value['days'] ?? []));
        if ($days === []) {
            return [];
        }

        $out = [];
        foreach ($mine as $index => $placement) {
            if (in_array($placement->day, $days, true)) {
                continue;
            }
            $out[] = [
                'count' => 1,
                'indexes' => [$index],
                'message' => $rule->describe().": event index {$index} is on {$placement->day}",
            ];
        }

        return $out;
    }
}

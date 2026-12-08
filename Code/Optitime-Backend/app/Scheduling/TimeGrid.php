<?php

namespace App\Scheduling;

/**
 * When a lecture may start, and where it may sit.
 *
 * The week is not a row of fixed blocks any more. It is a set of start times,
 * one every `step` minutes from the start of the day, and a lecture takes
 * exactly as long as it needs: a two-hour lecture at 08:00 ends at 10:00 and
 * the next one may start at 10:00, whatever the default lecture length is.
 *
 * A window is legal when it starts on a step, ends before the day does, and
 * does not run into a break.
 */
final class TimeGrid
{
    /** @var array<int, array<int, GridCell>> windows per duration in minutes */
    private array $byDuration = [];

    /** @var array<int, GridCell>|null the step grid itself (one cell per start) */
    private ?array $steps = null;

    public function __construct(private readonly ScheduleSettings $settings) {}

    public static function for(ScheduleSettings $settings): self
    {
        return new self($settings);
    }

    public function stepMinutes(): int
    {
        return $this->settings->stepMinutes();
    }

    /**
     * Every place a lecture of this length could go, in reading order.
     *
     * @return array<int, GridCell>
     */
    public function cellsFor(int $durationMinutes): array
    {
        // The length is the lecture's own; only the start follows the grid.
        $duration = max(5, $durationMinutes);
        if (isset($this->byDuration[$duration])) {
            return $this->byDuration[$duration];
        }

        $step = $this->stepMinutes();
        $dayStart = TimeUtil::toMinutes($this->settings->dayStart());
        $dayEnd = TimeUtil::toMinutes($this->settings->dayEnd());
        $breaks = $this->settings->breakTimes();

        $cells = [];
        foreach ($this->settings->enabledStudyDayKeys() as $day) {
            for ($start = $dayStart; $start + $duration <= $dayEnd; $start += $step) {
                if ($this->hitsBreak($day, $start, $start + $duration, $breaks)) {
                    continue;
                }
                // A day may be shaped — open in the morning and again in the
                // evening, say — and then the whole lecture has to sit inside
                // one stretch rather than straddle the gap between two.
                if (! $this->insideOpenWindow($day, $start, $start + $duration)) {
                    continue;
                }
                $cells[] = new GridCell($day, $start, $start + $duration);
            }
        }

        return $this->byDuration[$duration] = $cells;
    }

    /**
     * The step grid: one cell per possible start, a step long. The scorer reads
     * it to know how early or late in the day a lecture sits, and the manual
     * board draws its rows from it.
     *
     * @return array<int, GridCell>
     */
    public function steps(): array
    {
        return $this->steps ??= $this->cellsFor($this->stepMinutes());
    }

    /** Whether a lecture may sit exactly here. */
    public function isLegal(string $day, int $startMin, int $endMin): bool
    {
        if ($endMin <= $startMin) {
            return false;
        }
        if (! in_array($day, $this->settings->enabledStudyDayKeys(), true)) {
            return false;
        }
        $dayStart = TimeUtil::toMinutes($this->settings->dayStart());
        $dayEnd = TimeUtil::toMinutes($this->settings->dayEnd());
        if ($startMin < $dayStart || $endMin > $dayEnd) {
            return false;
        }
        if (($startMin - $dayStart) % $this->stepMinutes() !== 0) {
            return false;
        }

        if ($this->hitsBreak($day, $startMin, $endMin, $this->settings->breakTimes())) {
            return false;
        }

        return $this->insideOpenWindow($day, $startMin, $endMin);
    }

    /**
     * Whether this stretch sits inside one of the day's open windows.
     *
     * A day nobody has shaped is open throughout: shaping Thursday must not
     * quietly close Sunday.
     */
    public function insideOpenWindow(string $day, int $startMin, int $endMin): bool
    {
        $windows = $this->settings->dayWindows($day);
        if ($windows === []) {
            return true;
        }

        foreach ($windows as $window) {
            if ($startMin >= $window['start'] && $endMin <= $window['end']) {
                return true;
            }
        }

        return false;
    }

    /** Whether the week has any room at all for a lecture of this length. */
    public function hasRoomFor(int $durationMinutes): bool
    {
        return $this->cellsFor($durationMinutes) !== [];
    }

    /**
     * The longest lecture the day can hold: the widest stretch between the
     * start of a legal start time and the next break or the end of the day.
     */
    public function longestFit(): int
    {
        $step = $this->stepMinutes();
        $dayStart = TimeUtil::toMinutes($this->settings->dayStart());
        $dayEnd = TimeUtil::toMinutes($this->settings->dayEnd());
        $breaks = $this->settings->breakTimes();

        $best = 0;
        foreach ($this->settings->enabledStudyDayKeys() as $day) {
            $windows = $this->settings->dayWindows($day);
            for ($start = $dayStart; $start < $dayEnd; $start += $step) {
                $end = $dayEnd;
                // A shaped day ends where the stretch this start belongs to
                // ends; a start in no stretch holds nothing at all.
                if ($windows !== []) {
                    $end = null;
                    foreach ($windows as $window) {
                        if ($start >= $window['start'] && $start < $window['end']) {
                            $end = $window['end'];
                            break;
                        }
                    }
                    if ($end === null) {
                        continue;
                    }
                }
                $inBreak = false;
                foreach ($breaks as $break) {
                    if (($break['day'] ?? '') !== $day) {
                        continue;
                    }
                    $breakStart = TimeUtil::toMinutes($break['start']);
                    // A start inside a break is not a start at all. Without
                    // this, half past twelve looked like the head of a stretch
                    // running to the end of the day, and the longest lecture
                    // the week could hold came out longer than any lecture it
                    // could actually place.
                    if ($start >= $breakStart && $start < TimeUtil::toMinutes($break['end'])) {
                        $inBreak = true;
                        break;
                    }
                    if ($breakStart >= $start && $breakStart < $end) {
                        $end = $breakStart;
                    }
                }
                if ($inBreak) {
                    continue;
                }
                $best = max($best, $end - $start);
            }
        }

        return $best;
    }

    /** A length the grid can hold: at least five minutes, a whole number of them. */
    public function round(int $minutes): int
    {
        return max(5, (int) (round(max(1, $minutes) / 5) * 5));
    }

    /** @param  array<int, array{day:string,start:string,end:string}>  $breaks */
    private function hitsBreak(string $day, int $start, int $end, array $breaks): bool
    {
        foreach ($breaks as $break) {
            if (($break['day'] ?? '') !== $day) {
                continue;
            }
            if (TimeUtil::intervalsOverlap($start, $end, TimeUtil::toMinutes($break['start']), TimeUtil::toMinutes($break['end']))) {
                return true;
            }
        }

        return false;
    }
}

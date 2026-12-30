<?php

namespace App\Scheduling;

use App\Support\Scheduling\WeekPattern;

final class Placement
{
    public function __construct(
        public readonly string $day,
        public readonly int $startMin,
        public readonly int $endMin,
        public readonly string $roomId,
        /**
         * Which weeks it is held in (Phase 6, step 6): every week, or the odd
         * or even ones. The engines place every-week lectures; a lecture kept
         * from a timetable may alternate.
         */
        public readonly string $weeks = 'every',
    ) {}

    public static function fromGridCell(GridCell $cell, string $roomId): self
    {
        return new self($cell->day, $cell->startMin, $cell->endMin, $roomId);
    }

    /**
     * Whether it falls in a busy window: on its day, overlapping it, in a week
     * both are held (a window says nothing of its weeks when it holds every week).
     *
     * @param  array{day: string, startMin: int, endMin: int, weeks?: string}  $window
     */
    public function meets(array $window): bool
    {
        return $window['day'] === $this->day
            && TimeUtil::intervalsOverlap($this->startMin, $this->endMin, $window['startMin'], $window['endMin'])
            && WeekPattern::overlaps($window['weeks'] ?? WeekPattern::EVERY, $this->weeks);
    }
}

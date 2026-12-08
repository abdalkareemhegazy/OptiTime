<?php

namespace App\Scheduling;

/**
 * The step grid: one cell per possible start time, a step long.
 *
 * It used to cut the day into blocks of the configured lecture length, which
 * meant a two-hour lecture held a three-hour block and the hour after it was
 * wasted. Lengths now belong to the lecture (App\Scheduling\TimeGrid), and
 * this is only the ruler the day is measured with.
 */
final class GridBuilder
{
    /** @return array<int, GridCell> */
    public function build(ScheduleSettings $settings): array
    {
        return TimeGrid::for($settings)->steps();
    }
}

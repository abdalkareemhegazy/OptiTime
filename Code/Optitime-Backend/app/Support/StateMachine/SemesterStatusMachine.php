<?php

namespace App\Support\StateMachine;

use App\Enums\SemesterStatus;

/**
 * How a semester moves between its phases.
 *
 * One phase at a time: forward to the next, or back to the one before when
 * something has to be done again — the timetable reopened after registration
 * began, marks reopened after the term was closed. Skipping a phase is not a
 * move: each one has its own conditions (App\Services\Calendar\SemesterTransitionGuard),
 * and jumping over it would jump over them.
 */
final class SemesterStatusMachine extends StateMachine
{
    public function __construct()
    {
        foreach (SemesterStatus::cases() as $status) {
            $this->transitions[$status->value] = array_values(array_filter([
                $status->next()?->value,
                $status->previous()?->value,
            ]));
        }
    }
}

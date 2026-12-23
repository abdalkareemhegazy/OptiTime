<?php

namespace App\Enums;

/**
 * The phases a semester passes through (proposal: planning, scheduling,
 * registration, study, exams, grading, closing).
 *
 * They run in this order. A semester moves one phase at a time, forward when
 * the conditions of the next one are met, or back one when something has to
 * be done again, which takes a reason (App\Support\StateMachine\SemesterStatusMachine).
 */
enum SemesterStatus: string
{
    case Planning = 'planning';
    case Scheduling = 'scheduling';
    case Registration = 'registration';
    case InProgress = 'in_progress';
    case Exams = 'exams';
    case Grading = 'grading';
    case Closed = 'closed';

    /** Where the phase stands in the year's run, from 0. */
    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function next(): ?self
    {
        return self::cases()[$this->position() + 1] ?? null;
    }

    public function previous(): ?self
    {
        return $this->position() > 0 ? self::cases()[$this->position() - 1] : null;
    }

    /** Whether moving from this phase to `$to` goes forward. */
    public function isForwardTo(self $to): bool
    {
        return $to->position() > $this->position();
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}

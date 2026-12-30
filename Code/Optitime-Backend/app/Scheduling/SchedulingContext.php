<?php

namespace App\Scheduling;

final class SchedulingContext
{
    public function __construct(
        public readonly array $legalCellKeys,
        public readonly array $instructorPreferredAvailabilityByInstructorId,
        public readonly array $instructorUnavailableAvailabilityByInstructorId,
        public readonly array $sectionPairsWithSharedStudents,
        public readonly array $instructorWeeklyLoadLimitsByInstructorId,
        /** Where a lecture of a given length may start; built from the settings. */
        public readonly ?TimeGrid $timeGrid = null,
        /** Rules about one teacher, room, course, department or college. */
        public readonly ?ScopedConstraints $scopedConstraints = null,
        /**
         * When a room is already taken by another faculty's timetable in force
         * (Phase 6, step 5): a faculty's week is placed around it.
         *
         * @var array<string, list<array{day: string, startMin: int, endMin: int, weeks?: string}>>
         */
        public readonly array $roomBusyWindowsByRoomId = [],
        /**
         * The hard rule this run lets bend, and what each bend costs (Phase 6,
         * step 7): the scorers add it to the week's penalty, so every engine
         * bends it only where nothing else will do.
         */
        public readonly ?Relaxation $relaxation = null,
    ) {}

    /** The same context, with one hard rule let bend for the run, or none. */
    public function withRelaxation(?Relaxation $relaxation): self
    {
        return new self(
            $this->legalCellKeys,
            $this->instructorPreferredAvailabilityByInstructorId,
            $this->instructorUnavailableAvailabilityByInstructorId,
            $this->sectionPairsWithSharedStudents,
            $this->instructorWeeklyLoadLimitsByInstructorId,
            $this->timeGrid,
            $this->scopedConstraints,
            $this->roomBusyWindowsByRoomId,
            $relaxation,
        );
    }

    /** Whether a room is taken elsewhere at a placement's time. */
    public function roomTakenElsewhere(Placement $placement): bool
    {
        foreach ($this->roomBusyWindowsByRoomId[$placement->roomId] ?? [] as $window) {
            if ($placement->meets($window)) {
                return true;
            }
        }

        return false;
    }

    public static function empty(): self
    {
        return new self([], [], [], [], []);
    }

    /** The scoped rules, or an empty set when none were loaded. */
    public function scoped(): ScopedConstraints
    {
        return $this->scopedConstraints ?? ScopedConstraints::none();
    }
}

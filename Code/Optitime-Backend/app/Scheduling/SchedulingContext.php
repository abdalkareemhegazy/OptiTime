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
    ) {}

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

<?php

namespace App\Scheduling;

final class PlacementEvent
{
    public function __construct(
        public readonly int $index,
        public readonly ?string $rowId,
        public readonly string $courseId,
        public readonly string $courseSectionId,
        public readonly string $instructorId,
        public readonly string $courseOfferingId,
        public readonly string $sectionInstructorId,
        public readonly int $enrollment,
        public readonly bool $requiresLab,
        public readonly ?string $courseCode,
        public readonly ?string $courseName,
        public readonly ?Placement $fixed = null,
        public readonly ?string $departmentId = null,
        /**
         * How long this meeting lasts. Zero means "whatever the settings call
         * a lecture", which is what an older caller that knew only of equal
         * slots would have meant.
         */
        public readonly int $durationMinutes = 0,
        /** The college the course belongs to, for rules written per college. */
        public readonly ?string $facultyId = null,
    ) {}

    public function isFixed(): bool
    {
        return $this->fixed !== null;
    }

    /** The length to place, falling back to the default lecture length. */
    public function duration(ScheduleSettings $settings): int
    {
        if ($this->durationMinutes > 0) {
            return $this->durationMinutes;
        }
        if ($this->fixed !== null) {
            return max(1, $this->fixed->endMin - $this->fixed->startMin);
        }

        // Nothing said how long it is — which should not happen, since the
        // planner gives every meeting a length — so it takes one step of the
        // grid rather than a length nobody chose.
        return $settings->stepMinutes();
    }
}

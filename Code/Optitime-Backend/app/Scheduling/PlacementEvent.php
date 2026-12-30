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
        /**
         * The section's other teachers (co-instructors and assistants): on the
         * same meeting, so they must be free for it too (Phase 6, step 4).
         *
         * @var list<string>
         */
        public readonly array $coInstructorIds = [],
        /**
         * How much of this meeting counts towards each teacher's load, by
         * instructor id; a teacher not listed counts it in full.
         *
         * @var array<string, float>
         */
        public readonly array $loadShares = [],
        /**
         * The streams of students its section belongs to: the students the
         * plans send together, who take the year's courses section by section
         * in step (ScheduleGenerateService::withStreams). Two lectures of one
         * stream at once leave somebody unable to attend one of them.
         *
         * @var list<string>
         */
        public readonly array $streams = [],
    ) {}

    /** The same lecture under another number (the engines read events by their index). */
    public function withIndex(int $index): self
    {
        return $this->copy($index, $this->streams);
    }

    /** @param  list<string>  $streams */
    public function withStreams(array $streams): self
    {
        return $this->copy($this->index, $streams);
    }

    /** @param  list<string>  $streams */
    private function copy(int $index, array $streams): self
    {
        return new self(
            $index,
            $this->rowId,
            $this->courseId,
            $this->courseSectionId,
            $this->instructorId,
            $this->courseOfferingId,
            $this->sectionInstructorId,
            $this->enrollment,
            $this->requiresLab,
            $this->courseCode,
            $this->courseName,
            $this->fixed,
            $this->departmentId,
            $this->durationMinutes,
            $this->facultyId,
            $this->coInstructorIds,
            $this->loadShares,
            $streams,
        );
    }

    public function isFixed(): bool
    {
        return $this->fixed !== null;
    }

    /**
     * Everyone teaching this meeting: the section's primary teacher, then the
     * others on it.
     *
     * @return list<string>
     */
    public function teacherIds(): array
    {
        return array_values(array_unique([$this->instructorId, ...$this->coInstructorIds]));
    }

    /** How much of this meeting counts towards a teacher's load. */
    public function shareOf(string $instructorId): float
    {
        return (float) ($this->loadShares[$instructorId] ?? 1.0);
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

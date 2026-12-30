<?php

namespace App\Scheduling;

/**
 * One scheduling rule and the thing it is about.
 *
 * `global` is about everything; every other scope names one teacher, room,
 * course, department or college by id.
 */
final class ScopedRule
{
    /** @param array<string, mixed> $value */
    public function __construct(
        public readonly string $scopeType,
        public readonly ?string $scopeId,
        public readonly string $key,
        public readonly array $value,
        public readonly bool $hard,
        public readonly int $weight,
    ) {}

    /** Whether this rule has anything to say about this lecture, here. */
    public function covers(PlacementEvent $event, Placement $placement): bool
    {
        if ($this->scopeType === ScopedRuleCatalogue::GLOBAL_SCOPE) {
            return true;
        }
        if ($this->scopeId === null || $this->scopeId === '') {
            // A rule about "a teacher" that never says which one is about
            // nobody; treating it as global would quietly widen it.
            return false;
        }

        return match ($this->scopeType) {
            'instructor' => in_array($this->scopeId, $event->teacherIds(), true),
            'room' => $placement->roomId === $this->scopeId,
            'course' => $event->courseId === $this->scopeId,
            'department' => $event->departmentId === $this->scopeId,
            'faculty' => $event->facultyId === $this->scopeId,
            default => false,
        };
    }

    /** What the rule is, in the words the violation list uses. */
    public function describe(): string
    {
        $about = $this->scopeType === ScopedRuleCatalogue::GLOBAL_SCOPE
            ? 'everyone'
            : $this->scopeType.' '.$this->scopeId;

        return "{$this->key} for {$about}";
    }
}

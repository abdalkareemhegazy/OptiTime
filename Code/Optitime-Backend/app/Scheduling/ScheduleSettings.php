<?php

namespace App\Scheduling;




final class ScheduleSettings
{
    
    public function __construct(
        private array $data
    ) {}

    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public static function fromJsonFile(string $path): self
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Cannot read settings file: {$path}");
        }
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return new self($decoded);
    }

    
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * The length a lecture is given when nothing else says otherwise. It is a
     * default, not a mould: a section with its own meeting length keeps it,
     * and the next lecture starts when the one before it ends.
     */
    /**
     * How close two lectures must be to count as one stretch of teaching.
     *
     * A ten-minute breather between lectures is not a rest, so the rules about
     * back-to-back teaching treat them as touching.
     */
    public const TOUCHING_GAP_MINUTES = 15;

    /** Kept for callers that still say "slot"; the same default length. */
    /**
     * How finely the day is divided: a lecture may start every this many
     * minutes, and its length is a whole number of them. 30 lets an hour and
     * a half sit between two whole hours.
     */
    public function stepMinutes(): int
    {
        $step = (int) ($this->data['step_minutes'] ?? 30);

        return $step > 0 ? $step : 30;
    }

    /**
     * Minutes a room needs between two lectures (cleaning, moving between
     * buildings). Zero — the usual — lets one lecture begin the minute the
     * one before it ends.
     */
    public function roomTurnaroundMinutes(): int
    {
        return max(0, (int) ($this->data['gap_minutes'] ?? 0));
    }

    /** Kept for callers that still say "gap". */
    public function gapMinutes(): int
    {
        return $this->roomTurnaroundMinutes();
    }

    public function dayStart(): string
    {
        return (string) ($this->data['day_start'] ?? '08:00');
    }

    public function dayEnd(): string
    {
        return (string) ($this->data['day_end'] ?? '18:00');
    }

    
    /**
     * The open stretches of one day, in order.
     *
     * A day with none is open from the first hour to the last, which is what
     * every installation meant before days could be shaped at all.
     *
     * @return list<array{start:int,end:int,kind:string}>
     */
    public function dayWindows(string $day): array
    {
        $all = $this->data['day_windows'] ?? [];
        if (! is_array($all)) {
            return [];
        }

        $out = [];
        foreach ($all as $row) {
            if (! is_array($row) || DayMapping::toLong((string) ($row['day'] ?? '')) !== $day) {
                continue;
            }
            $start = TimeUtil::toMinutes((string) ($row['start'] ?? ''));
            $end = TimeUtil::toMinutes((string) ($row['end'] ?? ''));
            if ($end > $start) {
                $out[] = [
                    'start' => $start,
                    'end' => $end,
                    'kind' => (string) ($row['kind'] ?? 'standard'),
                ];
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        return $out;
    }

    public function enabledStudyDayKeys(): array
    {
        $study = $this->data['study_days'] ?? [];
        if (! is_array($study)) {
            return [];
        }
        $out = [];
        foreach ($study as $day => $enabled) {
            if ($enabled) {
                $out[] = strtolower((string) $day);
            }
        }
        // Calendar order, not the order the settings happened to list them in:
        // the first day given is the one ties are broken in favour of.
        usort($out, static fn (string $a, string $b): int => DayMapping::position($a) <=> DayMapping::position($b));

        return $out;
    }

    
    public function breakTimes(): array
    {
        $bt = $this->data['break_times'] ?? [];
        if (! is_array($bt)) {
            return [];
        }
        $out = [];
        foreach ($bt as $row) {
            if (! is_array($row)) {
                continue;
            }
            $out[] = [
                'day' => strtolower((string) ($row['day'] ?? '')),
                'start' => (string) ($row['start'] ?? '00:00'),
                'end' => (string) ($row['end'] ?? '00:00'),
            ];
        }

        return $out;
    }

    /**
     * A rule with no stored row falls back to the catalogue. Returning false
     * for anything missing meant a settings row that predates a rule quietly
     * stopped enforcing it: adding "no room overlap" to the code would have
     * left every existing install placing two lectures in one room.
     */
    public function isHardEnabled(string $key): bool
    {
        $hc = $this->data['hard_constraints'] ?? [];
        if (! is_array($hc) || ! isset($hc[$key]) || ! is_array($hc[$key])) {
            return ConstraintCatalogue::hardDefault($key);
        }

        return ! empty($hc[$key]['enabled']);
    }

    public function hasHardConstraint(string $key): bool
    {
        $hc = $this->data['hard_constraints'] ?? [];

        return is_array($hc) && isset($hc[$key]) && is_array($hc[$key]);
    }

    
    public function getSoft(string $key): array
    {
        $sc = $this->data['soft_constraints'] ?? [];
        if (! is_array($sc) || ! isset($sc[$key]) || ! is_array($sc[$key])) {
            return ['enabled' => false, 'weight' => 0.0];
        }
        $row = $sc[$key];

        return [
            'enabled' => ! empty($row['enabled']),
            'weight' => (float) ($row['weight'] ?? 0),
        ];
    }

    public function maxDailyLectures(): int
    {
        return (int) ($this->data['max_daily_lectures'] ?? 5);
    }

    public function isMaxDailyLecturesHardEnabled(): bool
    {
        if ($this->hasHardConstraint('max_daily_lectures')) {
            return $this->isHardEnabled('max_daily_lectures');
        }

        // Backward compatibility: older settings stored this as soft-only,
        // but business expects the configured daily cap to be respected.
        $soft = $this->getSoft('max_daily_lectures');

        return $soft['enabled'];
    }

    public function capacityThreshold(): float
    {
        return (float) ($this->data['capacity_threshold'] ?? 0.9);
    }

    
    public function isCapacityThresholdHard(): bool
    {
        return $this->isHardEnabled('capacity_threshold');
    }

    


    public function isRoomAllowedForCourse(string $courseId, string $roomId): bool
    {
        $rc = $this->data['room_constraints'] ?? [];
        if (! is_array($rc) || $rc === []) {
            return true;
        }
        $by = $rc['by_course_id'] ?? [];
        if (is_array($by) && $by !== []) {
            $allowed = $by[$courseId] ?? null;
            if (is_array($allowed)) {
                return in_array($roomId, $allowed, true);
            }
        }
        $global = $rc['allowed_room_ids'] ?? null;
        if (is_array($global) && $global !== []) {
            return in_array($roomId, $global, true);
        }

        // Legacy boolean flag lists do not encode room IDs, so they cannot restrict placement.
        return true;
    }

    
    public function loadSettings(): array
    {
        $ls = $this->data['load_settings'] ?? [];

        return is_array($ls) ? $ls : [];
    }
}

<?php

namespace App\Scheduling;

/**
 * A week's conflicts, each on its own (Phase 6, step 8; the plan's
 * `schedule_conflicts`): a type, hard or soft, the lectures it is about, and
 * what a message about it needs to say. Hard ones are the validator's
 * violations; soft ones what the quality report found.
 *
 * Each has a key that stays the same while the conflict lasts, made of its
 * type and what it is about (its lectures, or a teacher's day), so a soft one
 * set aside stays set aside and one mended goes away.
 */
final class ConflictList
{
    /** The validator's rules, as the conflicts' types; a scoped wall is `rule_breached`. */
    public const HARD_TYPES = [
        'no_room_overlap' => 'room_double_booked',
        'room_taken_elsewhere' => 'room_taken_elsewhere',
        'no_instructor_overlap' => 'instructor_double_booked',
        'no_section_overlap' => 'section_double_booked',
        'instructor_availability' => 'instructor_unavailable',
        'room_capacity' => 'room_capacity_exceeded',
        'capacity_threshold' => 'room_too_full',
        'lab_for_lab' => 'room_type_mismatch',
        'room_status_available' => 'room_out_of_service',
        'working_hours' => 'outside_hours',
        'room_turnaround' => 'turnaround_too_short',
        'max_daily_lectures' => 'daily_hours_exceeded',
        'instructor_max_weekly_load' => 'instructor_overload',
        'room_exists' => 'missing_room',
    ];

    /** What moving a lecture cannot mend: a teacher's week is too long whatever its times. */
    public const NOT_MOVABLE = ['instructor_overload', 'missing_room'];

    /** Conflicts about a teacher's day, keyed by the teacher and the day rather than its lectures. */
    private const BY_TEACHER_DAY = ['daily_hours_exceeded', 'consecutive_hours_exceeded'];

    /**
     * @param  array<string, mixed>  $hard  the validator's evaluation, with `instances`
     * @return list<array<string, mixed>>
     */
    public static function build(WeekUnderCheck $week, array $hard, QualityReport $quality): array
    {
        $byKey = [];
        foreach ($hard['instances'] ?? [] as $instance) {
            $rule = (string) $instance['rule'];
            $type = str_starts_with($rule, 'scoped.') ? 'rule_breached' : (self::HARD_TYPES[$rule] ?? $rule);
            $conflict = self::conflict($week, $type, 'hard', $rule, $instance['indexes'], $instance['meta']);
            $byKey[$conflict['key']] ??= $conflict;
        }
        foreach ($quality->findings() as $finding) {
            $conflict = self::conflict($week, $finding['type'], 'soft', null, $finding['indexes'], $finding['meta']);
            $byKey[$conflict['key']] ??= $conflict;
        }

        return array_values($byKey);
    }

    /**
     * The key of a conflict: its type and what it is about.
     *
     * @param  list<string>  $lectures
     */
    public static function keyOf(string $type, array $lectures, string $about = ''): string
    {
        sort($lectures);

        return substr(sha1($type.'|'.implode(',', $lectures).'|'.$about), 0, 32);
    }

    /**
     * @param  list<int>  $indexes
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private static function conflict(WeekUnderCheck $week, string $type, string $severity, ?string $rule, array $indexes, array $meta): array
    {
        $lectures = [];
        $placements = [];
        foreach ($indexes as $index) {
            $placement = $week->assignments[$index] ?? null;
            $rowId = $week->rowIdOf($index);
            if ($placement === null || $rowId === null || $rowId === '') {
                continue;
            }
            $lectures[] = $rowId;
            $placements[] = $placement;
        }

        $details = self::details($meta, $placements);
        $about = match (true) {
            in_array($type, self::BY_TEACHER_DAY, true) => ($meta['teacher_id'] ?? '').'@'.($meta['day'] ?? ''),
            $type === 'instructor_overload' => (string) ($meta['teacher_id'] ?? ''),
            in_array($type, ['rule_breached', 'rule_wish_broken'], true) => (string) ($meta['rule'] ?? ''),
            $type === 'preference_violated' => (string) ($meta['reason'] ?? ''),
            default => '',
        };
        $keyLectures = in_array($type, self::BY_TEACHER_DAY, true) || $type === 'instructor_overload' ? [] : $lectures;

        return [
            'key' => self::keyOf($type, $keyLectures, $about),
            'type' => $type,
            'severity' => $severity,
            'rule' => $rule,
            'lectures' => $lectures,
            'details' => $details,
            'movable' => ! in_array($type, self::NOT_MOVABLE, true) && $lectures !== [],
        ];
    }

    /**
     * What a message about the conflict needs: the ids it names, its numbers,
     * and when — the day in the board's spelling, and the hours as the clock
     * reads them (the stretch two clashing lectures share, a lecture's own,
     * or a run's).
     *
     * @param  array<string, mixed>  $meta
     * @param  list<Placement>  $placements
     * @return array<string, mixed>
     */
    private static function details(array $meta, array $placements): array
    {
        $details = $meta;
        unset($details['from'], $details['to'], $details['message']);
        $day = $meta['day'] ?? ($placements[0]->day ?? null);
        if ($day !== null) {
            $details['day'] = DayMapping::toShort((string) $day);
        }
        if (isset($meta['from'], $meta['to'])) {
            $details['start'] = TimeUtil::toHhmm((int) $meta['from']);
            $details['end'] = TimeUtil::toHhmm((int) $meta['to']);
        } elseif (count($placements) === 2 && $placements[0]->day === $placements[1]->day) {
            $from = max($placements[0]->startMin, $placements[1]->startMin);
            $to = min($placements[0]->endMin, $placements[1]->endMin);
            // Two lectures that overlap share a stretch; two apart, the gap between them.
            [$from, $to] = $from < $to ? [$from, $to] : [min($placements[0]->endMin, $placements[1]->endMin), max($placements[0]->startMin, $placements[1]->startMin)];
            $details['start'] = TimeUtil::toHhmm($from);
            $details['end'] = TimeUtil::toHhmm($to);
        } elseif (count($placements) === 1) {
            $details['start'] = TimeUtil::toHhmm($placements[0]->startMin);
            $details['end'] = TimeUtil::toHhmm($placements[0]->endMin);
        }
        if (isset($meta['message']) && is_string($meta['message'])) {
            $details['note'] = $meta['message'];
        }

        return $details;
    }
}

<?php

namespace App\Services\Scheduling;

use App\Exceptions\BusinessRuleException;
use App\Models\ScheduleConflict;
use App\Models\SemesterSchedulePlan;
use App\Models\User;
use App\Scheduling\ConflictList;
use App\Scheduling\HardConstraintValidator;
use App\Scheduling\QualityReport;
use App\Scheduling\SoftConstraintScorer;
use App\Scheduling\SuggestionFinder;
use App\Services\ScheduleGenerateService;
use App\Support\Scheduling\WeekPattern;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A timetable version's conflicts and quality (Phase 6, step 8; the plan's
 * `ConflictDetector`, `QualityScorer` and `/schedule-versions/{id}/conflicts`,
 * `/validate`, `/quality`, `/conflicts/{id}/ignore`).
 *
 * The same reading serves the week on the board, unsaved, and a version's
 * saved one: the validator's violations and the quality report's findings as
 * typed conflicts, the eight soft rules as a score out of 100, and the ways
 * to mend a conflict. A version's list is kept (`schedule_conflicts`) with
 * what became of each conflict: a soft one may be set aside with a reason,
 * and stays set aside while it lasts, on the board too; one that a check no
 * longer finds is resolved.
 *
 * A whole university's week has thousands of soft conflicts, so they are read
 * and kept as plain rows, all at once, and sent without what nearly all of
 * them share (`sent`).
 *
 * Applying a suggestion is a move on the board, undone like any other and
 * saved with the week, rather than a call here: the board works on a week
 * not yet saved, and the suggestions are found against that week.
 */
final class ScheduleConflicts
{
    public function __construct(private readonly ScheduleGenerateService $generator) {}

    /* ---- Reading a week ---------------------------------------------------------------------- */

    /**
     * A week read whole: its hard rules, its conflicts and its quality.
     *
     * @param  list<array<string, mixed>>  $sessions  the lectures, each with its `id`
     * @return array<string, mixed> `week` null with `failure` when it cannot be read
     */
    public function analyse(string $semesterId, array $sessions, ?array $contextScope): array
    {
        $read = $this->generator->weekUnderCheck($semesterId, $sessions, contextScope: $contextScope, perLecture: true);
        if ($read['week'] === null) {
            return ['week' => null, 'failure' => $read['failure']];
        }
        $week = $read['week'];
        $hard = (new HardConstraintValidator)->evaluate($week->assignments, $week->events, $week->settings, $week->roomById, $week->ctx, true, true);
        $quality = QualityReport::measure($week);

        return [
            'week' => $week,
            'failure' => null,
            'hard' => $hard,
            'quality' => $quality,
            'conflicts' => ConflictList::build($week, $hard, $quality),
            'soft_penalty' => round((new SoftConstraintScorer)->penalty($week->assignments, $week->events, $week->settings, $week->roomById, $week->gridCells, $week->ctx), 2),
        ];
    }

    /**
     * The board's check of its unsaved week (Phase 6, steps 6 and 8): which
     * rules each lecture breaks, the conflicts with the ones set aside marked,
     * and the quality. Nothing is written.
     *
     * @param  list<array<string, mixed>>  $sessions
     * @return array<string, mixed>
     */
    public function checkBoard(SemesterSchedulePlan $plan, array $sessions): array
    {
        $analysis = $this->analyse((string) $plan->semester_id, $sessions, self::scopeOf($plan));
        if ($analysis['week'] === null) {
            $failure = $analysis['failure'];

            return [
                'ok' => false,
                'hard_count' => (int) $failure['hard_count'],
                'breakdown' => $failure['hard_breakdown'],
                'lectures' => $failure['lectures'] ?? [],
                'soft_penalty' => null,
                'conflicts' => [],
                'quality' => null,
            ];
        }

        return [
            'ok' => $analysis['hard']['count'] === 0,
            'hard_count' => $analysis['hard']['count'],
            'breakdown' => $analysis['hard']['by_constraint'],
            'lectures' => ScheduleGenerateService::rulesByLecture($analysis['hard']['event_indexes'], $analysis['week']->events),
            'soft_penalty' => $analysis['soft_penalty'],
            'conflicts' => array_map(self::sent(...), $this->marked($plan, $analysis['conflicts'])),
            'quality' => $analysis['quality']->toArray() + ['minimum' => self::qualityMinimum()],
        ];
    }

    /**
     * The ways to mend one conflict of the board's unsaved week.
     *
     * @param  list<array<string, mixed>>  $sessions
     * @param  list<string>  $locked  lectures not to be moved
     * @return array{conflict: ?array<string, mixed>, suggestions: list<array<string, mixed>>}
     */
    public function suggest(SemesterSchedulePlan $plan, array $sessions, string $key, array $locked): array
    {
        $analysis = $this->analyse((string) $plan->semester_id, $sessions, self::scopeOf($plan));
        if ($analysis['week'] === null) {
            throw BusinessRuleException::of('SCH_WEEK_UNREADABLE', 422, details: ['errors' => array_slice($analysis['failure']['errors'] ?? [], 0, 5)]);
        }
        $conflict = null;
        foreach ($analysis['conflicts'] as $candidate) {
            if ($candidate['key'] === $key) {
                $conflict = $candidate;
                break;
            }
        }
        if ($conflict === null) {
            // Mended already, by a move made since it was listed.
            return ['conflict' => null, 'suggestions' => []];
        }
        $finder = new SuggestionFinder($analysis['week'], $locked, $analysis['conflicts'], $analysis['quality']->score());

        return ['conflict' => $conflict, 'suggestions' => $finder->forConflict($conflict)];
    }

    /* ---- A version's list --------------------------------------------------------------------- */

    /**
     * A version's conflicts and quality, made again from its saved lectures
     * when the version has changed since they were last made (or when asked).
     * The lectures are named by their ids: whoever shows the list reads them
     * with the version's week.
     *
     * @return array<string, mixed>
     */
    public function forVersion(SemesterSchedulePlan $plan, bool $again = false): array
    {
        if ($again || $this->stale($plan)) {
            $this->refresh($plan);
            $plan->refresh();
        }
        $conflicts = DB::table('schedule_conflicts as conflict')
            ->leftJoin('users as person', 'person.id', '=', 'conflict.ignored_by')
            ->where('conflict.schedule_plan_id', $plan->id)
            ->whereNull('conflict.resolved_at')
            ->orderByRaw("case when conflict.severity = 'hard' then 0 else 1 end")
            ->orderByRaw("case when conflict.status = 'open' then 0 else 1 end")
            ->orderBy('conflict.type')
            ->orderBy('conflict.id')
            ->get(['conflict.*', 'person.full_name', 'person.name_en'])
            ->map(self::presentRow(...))
            ->all();

        return [
            'checked_at' => $plan->conflicts_checked_at?->toIso8601String(),
            'quality' => self::withoutLock($plan->quality_breakdown),
            'conflicts' => array_map(self::sent(...), $conflicts),
            'counts' => self::counts($conflicts),
        ];
    }

    /**
     * Makes a version's list again from its saved lectures and keeps it: a
     * conflict found again keeps what was decided about it, a new one is
     * open, one no longer found is resolved (or, set aside, stays set aside
     * for when it comes back).
     *
     * @return array{quality: ?array<string, mixed>, conflicts: list<array<string, mixed>>}
     */
    public function refresh(SemesterSchedulePlan $plan): array
    {
        $made = $this->make($plan);
        $now = now();
        DB::transaction(function () use ($plan, $made, $now) {
            $this->keep($plan, $made['conflicts'], (string) $now);
            // The hard count stays the checklist's (step 5), which counts more than conflicts.
            $plan->timestamps = false;
            $plan->forceFill([
                'quality_score' => $made['quality']['score'] ?? null,
                'quality_breakdown' => $made['quality'] === null ? null : $made['quality'] + ['lock_version' => (int) $plan->lock_version],
                'soft_conflicts_count' => ScheduleConflict::query()->where('schedule_plan_id', $plan->id)->whereNull('resolved_at')
                    ->where('status', ScheduleConflict::OPEN)->where('severity', 'soft')->count(),
                'conflicts_checked_at' => $now,
            ])->save();
            $plan->timestamps = true;
        });

        return $made;
    }

    /**
     * The list as a check found it, written over the one before: only what is
     * new or has changed, a thousand rows at a time.
     *
     * @param  list<array<string, mixed>>  $found
     */
    private function keep(SemesterSchedulePlan $plan, array $found, string $now): void
    {
        $table = fn () => DB::table('schedule_conflicts');
        $before = $table()->where('schedule_plan_id', $plan->id)
            ->get(['id', 'conflict_key', 'type', 'severity', 'rule', 'session_ids', 'details', 'status', 'resolved_at'])
            ->keyBy('conflict_key');

        $new = [];
        $changed = [];
        foreach ($found as $conflict) {
            $row = $before->pull($conflict['key']);
            $set = [
                'type' => $conflict['type'],
                'severity' => $conflict['severity'],
                'rule' => $conflict['rule'],
                'session_ids' => $conflict['lectures'],
                'details' => $conflict['details'] + ['movable' => $conflict['movable']],
                // One set aside stays aside while it is a soft one.
                'status' => $row?->status === ScheduleConflict::IGNORED && $conflict['severity'] === 'soft' ? ScheduleConflict::IGNORED : ScheduleConflict::OPEN,
            ];
            $as = fn (array $set) => ['session_ids' => json_encode($set['session_ids']), 'details' => json_encode($set['details'])] + $set
                + ['schedule_plan_id' => (string) $plan->id, 'conflict_key' => $conflict['key'], 'resolved_at' => null, 'created_at' => $now, 'updated_at' => $now];
            if ($row === null) {
                $new[] = ['id' => (string) Str::uuid7()] + $as($set);
            } elseif ($row->resolved_at !== null || $set != ['session_ids' => json_decode($row->session_ids, true), 'details' => json_decode($row->details, true)] + array_intersect_key((array) $row, $set)) {
                $changed[] = ['id' => $row->id] + $as($set);
            }
        }
        foreach (array_chunk($new, 1000) as $rows) {
            $table()->insert($rows);
        }
        foreach (array_chunk($changed, 1000) as $rows) {
            $table()->upsert($rows, ['id'], ['type', 'severity', 'rule', 'session_ids', 'details', 'status', 'resolved_at', 'updated_at']);
        }

        // What is left was not found again: resolved, or, set aside, kept aside for when it comes back.
        foreach ($before->whereNull('resolved_at')->groupBy('status') as $status => $rows) {
            foreach ($rows->pluck('id')->chunk(1000) as $ids) {
                $table()->whereIn('id', $ids)->update([
                    'status' => $status === ScheduleConflict::IGNORED ? ScheduleConflict::IGNORED : ScheduleConflict::RESOLVED,
                    'resolved_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Sets a soft conflict aside, with the reason (the plan: "ignore a soft
     * conflict with a reason"); it stays aside while it lasts.
     *
     * @param  array<string, mixed>  $conflict  key, type, lectures and details, as a check listed it
     */
    public function ignore(SemesterSchedulePlan $plan, array $conflict, string $reason, User $by): ScheduleConflict
    {
        if (($conflict['severity'] ?? 'soft') !== 'soft' || ! in_array($conflict['type'] ?? '', self::SOFT_TYPES, true)) {
            throw BusinessRuleException::of('SCH_CONFLICT_NOT_IGNORABLE', 422, details: ['type' => $conflict['type'] ?? null]);
        }
        $row = ScheduleConflict::query()->firstOrNew(['schedule_plan_id' => $plan->id, 'conflict_key' => (string) $conflict['key']]);
        $row->fill([
            'type' => (string) $conflict['type'],
            'severity' => 'soft',
            'rule' => null,
            'session_ids' => $row->exists ? $row->session_ids : array_values(array_map('strval', $conflict['lectures'] ?? [])),
            'details' => $row->exists ? $row->details : (array) ($conflict['details'] ?? []),
            'status' => ScheduleConflict::IGNORED,
            'note' => $reason,
            'ignored_by' => $by->id,
            'ignored_at' => now(),
        ])->save();
        $this->recount($plan);

        return $row;
    }

    /** Takes a conflict set aside back into the open list. */
    public function restore(SemesterSchedulePlan $plan, string $key): void
    {
        $row = ScheduleConflict::query()->where('schedule_plan_id', $plan->id)->where('conflict_key', $key)->first();
        if ($row === null || $row->status !== ScheduleConflict::IGNORED) {
            throw BusinessRuleException::of('SCH_CONFLICT_NOT_IGNORED', 404);
        }
        // One no longer found is resolved; one still there is open again.
        $row->forceFill([
            'status' => $row->resolved_at !== null ? ScheduleConflict::RESOLVED : ScheduleConflict::OPEN,
            'note' => null,
            'ignored_by' => null,
            'ignored_at' => null,
        ])->save();
        $this->recount($plan);
    }

    /** The soft conflicts' types: the only ones that can be set aside. */
    public const SOFT_TYPES = [
        'preference_violated', 'cohort_clash', 'gap_too_long', 'consecutive_hours_exceeded',
        'daily_hours_exceeded', 'room_too_full', 'rule_wish_broken',
    ];

    /** The lowest quality score a version may be submitted with; null when none is set. */
    public static function qualityMinimum(): ?int
    {
        $value = DB::table('schedule_settings')->orderBy('created_at')->value('quality_minimum');

        return $value === null ? null : max(0, min(100, (int) $value));
    }

    /* ---- Inner workings ----------------------------------------------------------------------- */

    /**
     * The conflicts and quality of a version's saved lectures, not kept.
     *
     * @return array{quality: ?array<string, mixed>, conflicts: list<array<string, mixed>>}
     */
    private function make(SemesterSchedulePlan $plan): array
    {
        $sessions = self::savedWeek($plan);
        if ($sessions === []) {
            return ['quality' => null, 'conflicts' => []];
        }
        $analysis = $this->analyse((string) $plan->semester_id, $sessions, self::scopeOf($plan));
        if ($analysis['week'] === null) {
            return ['quality' => null, 'conflicts' => []];
        }

        return [
            'quality' => $analysis['quality']->toArray() + ['minimum' => self::qualityMinimum()],
            'conflicts' => array_map(fn (array $c) => $c + ['status' => ScheduleConflict::OPEN], $analysis['conflicts']),
        ];
    }

    /**
     * A version's saved lectures, as the check reads them.
     *
     * @return list<array<string, mixed>>
     */
    public static function savedWeek(SemesterSchedulePlan $plan): array
    {
        return DB::table('schedule_sessions')
            ->where('schedule_plan_id', $plan->id)
            ->orderBy('id')
            ->get(['id', 'room_id', 'section_instructor_id', 'course_offering_id', 'day_value', 'start_time', 'end_time', 'week_pattern'])
            ->map(fn (object $lecture) => [
                'id' => (string) $lecture->id,
                'room_id' => (string) $lecture->room_id,
                'section_instructor_id' => (string) $lecture->section_instructor_id,
                'course_offering_id' => (string) $lecture->course_offering_id,
                'day' => (string) $lecture->day_value,
                'start' => substr((string) $lecture->start_time, 0, 5),
                'end' => substr((string) $lecture->end_time, 0, 5),
                'week_pattern' => WeekPattern::normalize($lecture->week_pattern),
            ])->all();
    }

    /** A faculty's week is held against the other faculties' versions in force too. */
    private static function scopeOf(SemesterSchedulePlan $plan): ?array
    {
        return $plan->faculty_id !== null ? ['faculty_id' => (string) $plan->faculty_id] : null;
    }

    /**
     * Whether the version's lectures have changed since its list was made:
     * every save of the board moves its lock version on (step 5).
     */
    private function stale(SemesterSchedulePlan $plan): bool
    {
        return $plan->conflicts_checked_at === null
            || (int) (($plan->quality_breakdown ?? [])['lock_version'] ?? -1) !== (int) $plan->lock_version;
    }

    /**
     * The board's conflicts with what was decided about them.
     *
     * @param  list<array<string, mixed>>  $conflicts
     * @return list<array<string, mixed>>
     */
    private function marked(SemesterSchedulePlan $plan, array $conflicts): array
    {
        $aside = [];
        if ($conflicts !== []) {
            $aside = ScheduleConflict::query()
                ->where('schedule_plan_id', $plan->id)
                ->where('status', ScheduleConflict::IGNORED)
                ->with('ignoredBy:id,full_name,name_en')
                ->get()
                ->keyBy('conflict_key');
        }

        return array_map(function (array $conflict) use ($aside) {
            $row = $aside[$conflict['key']] ?? null;
            if ($row === null || $conflict['severity'] !== 'soft') {
                return $conflict + ['status' => ScheduleConflict::OPEN];
            }

            return $conflict + [
                'status' => ScheduleConflict::IGNORED,
                'note' => $row->note,
                'ignored_by' => ['id' => (string) $row->ignored_by, 'name' => $row->ignoredBy?->full_name, 'name_en' => $row->ignoredBy?->name_en],
                'ignored_at' => $row->ignored_at?->toIso8601String(),
            ];
        }, $conflicts);
    }

    private function recount(SemesterSchedulePlan $plan): void
    {
        $plan->timestamps = false;
        $plan->forceFill([
            'soft_conflicts_count' => ScheduleConflict::query()->where('schedule_plan_id', $plan->id)->whereNull('resolved_at')
                ->where('status', ScheduleConflict::OPEN)->where('severity', 'soft')->count(),
        ])->save();
        $plan->timestamps = true;
    }

    /** The kept quality without the lock version it was measured at. */
    private static function withoutLock(?array $quality): ?array
    {
        if ($quality === null) {
            return null;
        }
        unset($quality['lock_version']);

        return $quality;
    }

    /** @return array<string, mixed> */
    private static function presentRow(object $row): array
    {
        $details = (array) json_decode($row->details, true);
        $movable = (bool) ($details['movable'] ?? false);
        unset($details['movable']);

        return [
            'key' => $row->conflict_key,
            'type' => $row->type,
            'severity' => $row->severity,
            'rule' => $row->rule,
            'lectures' => array_values((array) json_decode($row->session_ids, true)),
            'details' => $details,
            'movable' => $movable,
            'status' => $row->status,
            'note' => $row->note,
            'ignored_by' => $row->ignored_by === null ? null : ['id' => $row->ignored_by, 'name' => $row->full_name, 'name_en' => $row->name_en],
            'ignored_at' => $row->ignored_at === null ? null : Carbon::parse($row->ignored_at)->toIso8601String(),
        ];
    }

    /**
     * A conflict as it is sent. Nearly all of a week's thousands are soft, open
     * and mended by a move, with no rule of their own: only what differs from
     * that is said, and the interface fills in the rest (`conflictsOf`).
     *
     * @param  array<string, mixed>  $conflict
     * @return array<string, mixed>
     */
    private static function sent(array $conflict): array
    {
        // Their lectures say which sections clash.
        unset($conflict['details']['sections']);

        return ['key' => $conflict['key'], 'type' => $conflict['type'], 'lectures' => $conflict['lectures'], 'details' => (object) $conflict['details']]
            + ($conflict['severity'] === 'soft' ? [] : ['severity' => $conflict['severity']])
            + ($conflict['movable'] ? [] : ['movable' => false])
            + ($conflict['rule'] === null ? [] : ['rule' => $conflict['rule']])
            + ($conflict['status'] === ScheduleConflict::OPEN ? [] : array_intersect_key($conflict, array_flip(['status', 'note', 'ignored_by', 'ignored_at'])));
    }

    /**
     * @param  list<array<string, mixed>>  $conflicts
     * @return array{hard: int, soft: int, ignored: int}
     */
    private static function counts(array $conflicts): array
    {
        $counts = ['hard' => 0, 'soft' => 0, 'ignored' => 0];
        foreach ($conflicts as $conflict) {
            if (($conflict['status'] ?? 'open') === ScheduleConflict::IGNORED) {
                $counts['ignored']++;
            } else {
                $counts[$conflict['severity'] === 'hard' ? 'hard' : 'soft']++;
            }
        }

        return $counts;
    }
}

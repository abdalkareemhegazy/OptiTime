<?php

namespace App\Services\Scheduling;

use App\Models\ScheduleComment;
use App\Models\ScheduleSession;
use App\Models\SemesterSchedulePlan;
use App\Scheduling\DayMapping;
use App\Services\ScheduleGenerateService;
use App\Services\ScheduleSessionStudentAssignmentService;
use App\Support\Scheduling\TimetableInForce;
use App\Support\Scheduling\WeekPattern;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a timetable version is checked on before it is submitted, approved
 * and published (Phase 6, step 5; proposal: "a checklist before sending:
 * zero hard conflicts, a room and a teacher for every section, the teachers'
 * loads within their limits, the quality score above the minimum").
 *
 * - lectures: it has lectures at all;
 * - hard_rules: no hard rule broken within it (rooms, teachers, their
 *   availability, the study hours, the kind of room, the scoped rules);
 * - complete: every live section of its scope has its week;
 * - in_scope: a faculty's version holds its faculty's courses only;
 * - other_versions: nothing clashes with the versions of other faculties in
 *   force (a room, or anybody teaching, in two places at once);
 * - loads: no teacher over their weekly maximum;
 * - seating: its students seated without a clash, over a room's seats or
 *   without the courses they need;
 * - comments: every review comment answered (on submitting);
 * - quality: the quality score out of 100 from the eight soft rules (step 8),
 *   at or above the minimum the scheduling rules set, when they set one.
 *   Checking keeps the version's conflicts and quality as well.
 */
final class VersionChecklist
{
    /** How many clashes with other versions are listed by name. */
    private const MAX_DETAILS = 20;

    public function __construct(
        private readonly ScheduleGenerateService $generator,
        private readonly ScheduleSessionStudentAssignmentService $seating,
        private readonly ScheduleConflicts $conflicts,
    ) {}

    /**
     * @param  bool  $forSubmission  whether unanswered review comments stop it
     * @return array{ok: bool, items: list<array<string, mixed>>, hard_conflicts: int, soft_penalty: ?float}
     */
    public function run(SemesterSchedulePlan $version, bool $forSubmission = true): array
    {
        $sessions = ScheduleSession::query()
            ->where('schedule_plan_id', $version->id)
            ->with(['courseOffering.course.department:id,faculty_id', 'sectionInstructor.section'])
            ->get();
        $items = [];

        $items[] = $this->item('lectures', $sessions->isNotEmpty(), $sessions->count());
        if ($sessions->isEmpty()) {
            return $this->result($items, null);
        }

        $payload = $sessions->map(fn (ScheduleSession $s) => [
            'room_id' => (string) $s->room_id,
            'section_instructor_id' => (string) $s->section_instructor_id,
            'course_offering_id' => (string) $s->course_offering_id,
            'day' => (string) $s->day_value,
            'start' => substr((string) $s->start_time, 0, 5),
            'end' => substr((string) $s->end_time, 0, 5),
            'week_pattern' => $s->weeks(),
        ])->values()->all();
        // A version for one faculty is complete when that faculty's sections are
        // placed; one for the whole institution, when the departments it holds
        // are (a week is put together department by department).
        $scope = $version->faculty_id
            ? ['faculty_id' => (string) $version->faculty_id]
            : ['department_ids' => $sessions->map(fn ($s) => $s->courseOffering?->course?->department_id)->filter()->map(fn ($id) => (string) $id)->unique()->values()->all()];
        $check = $this->generator->validateSessionsBeforePublish((string) $version->semester_id, $payload, null, null, null, true, $scope);
        $breakdown = $check['hard_breakdown'] ?? [];
        $missing = (int) ($breakdown['required_sessions'] ?? 0);
        $overloaded = (int) ($breakdown['instructor_max_weekly_load'] ?? 0);
        unset($breakdown['required_sessions'], $breakdown['instructor_max_weekly_load']);
        $broken = array_sum($breakdown);

        $items[] = $this->item('hard_rules', $broken === 0, $broken, ['breakdown' => $breakdown]);
        $items[] = $this->item('complete', $missing === 0, $missing);

        $outside = $version->faculty_id
            ? $sessions->filter(fn (ScheduleSession $s) => (string) ($s->courseOffering?->course?->department?->faculty_id ?? '') !== (string) $version->faculty_id)
            : collect();
        $items[] = $this->item('in_scope', $outside->isEmpty(), $outside->count(), [
            'details' => $outside->take(self::MAX_DETAILS)->map(fn (ScheduleSession $s) => $this->lecture($s))->values()->all(),
        ]);

        $clashes = $this->clashesWithOtherVersions($version, $sessions);
        $items[] = $this->item('other_versions', $clashes['count'] === 0, $clashes['count'], ['details' => $clashes['details']]);

        $loads = $this->seating->detectInstructorWeeklyLoadErrorsForPlan((string) $version->id, false);
        $overloaded = max($overloaded, count($loads));
        $items[] = $this->item('loads', $overloaded === 0, $overloaded);

        $seating = [
            'student_schedule' => count($this->seating->detectStudentOverlapErrorsForPlan((string) $version->id)),
            'room_capacity' => count($this->seating->detectRoomCapacityErrorsForPlan((string) $version->id)),
            'student_eligibility' => count($this->seating->detectStudentEligibilityErrorsForPlan((string) $version->id)),
        ];
        $items[] = $this->item('seating', array_sum($seating) === 0, array_sum($seating), ['breakdown' => array_filter($seating)]);

        if ($forSubmission) {
            $open = ScheduleComment::query()->where('schedule_plan_id', $version->id)->where('is_resolved', false)->count();
            $items[] = $this->item('comments', $open === 0, $open);
        }

        $soft = isset($check['soft_penalty']) ? (float) $check['soft_penalty'] : null;
        // The conflicts and quality kept on the version, made again now.
        $made = $this->conflicts->refresh($version);
        $score = $made['quality']['score'] ?? null;
        $minimum = ScheduleConflicts::qualityMinimum();
        $below = $minimum !== null && $score !== null && $score < $minimum;
        $items[] = $this->item('quality', ! $below, 0, [
            'blocking' => $minimum !== null,
            'soft_penalty' => $soft,
            'score' => $score,
            'minimum' => $minimum,
            'rules' => array_values(array_map(
                fn (array $rule) => ['key' => $rule['key'], 'score' => $rule['score'], 'weight' => $rule['weight'], 'counts' => $rule['counts']],
                $made['quality']['rules'] ?? [],
            )),
            'soft_conflicts' => (int) $version->fresh()?->soft_conflicts_count,
        ]);

        return $this->result($items, $soft);
    }

    /**
     * The versions of other scopes in force with which this one would be read:
     * those of the other faculties, for a faculty's version. A version for
     * the whole institution replaces every version of its term.
     *
     * @return list<string>
     */
    public static function otherScopesInForce(SemesterSchedulePlan $version): array
    {
        if ($version->faculty_id === null) {
            return [];
        }

        return SemesterSchedulePlan::query()
            ->whereIn('id', TimetableInForce::planIds((string) $version->semester_id))
            ->whereNotNull('faculty_id')
            ->where('faculty_id', '!=', $version->faculty_id)
            ->where('id', '!=', $version->id)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /**
     * A room, or anybody teaching, in two places at once: this version's
     * lectures against those of the other faculties' versions in force.
     *
     * @param  Collection<int, ScheduleSession>  $mine
     * @return array{count: int, details: list<array<string, mixed>>}
     */
    private function clashesWithOtherVersions(SemesterSchedulePlan $version, Collection $mine): array
    {
        $others = self::otherScopesInForce($version);
        if ($others === []) {
            return ['count' => 0, 'details' => []];
        }
        $theirs = ScheduleSession::query()
            ->whereIn('schedule_plan_id', $others)
            ->with(['courseOffering.course', 'sectionInstructor.section', 'plan:id,name,version_no,faculty_id'])
            ->get()
            ->groupBy(fn (ScheduleSession $s) => DayMapping::toShort((string) $s->day_value));
        if ($theirs->isEmpty()) {
            return ['count' => 0, 'details' => []];
        }

        $sectionIds = $mine->concat($theirs->flatten())->map(fn ($s) => (string) $s->sectionInstructor?->section_id)->filter()->unique()->values()->all();
        $teams = DB::table('course_section_instructors')->whereIn('section_id', $sectionIds)->get(['section_id', 'instructor_id'])
            ->groupBy('section_id')->map(fn ($rows) => $rows->pluck('instructor_id')->map(fn ($id) => (string) $id)->all());
        $teamOf = fn (ScheduleSession $s): array => $teams[(string) $s->sectionInstructor?->section_id]
            ?? array_filter([(string) $s->sectionInstructor?->instructor_id]);

        $count = 0;
        $details = [];
        foreach ($mine as $lecture) {
            $day = DayMapping::toShort((string) $lecture->day_value);
            foreach ($theirs[$day] ?? [] as $other) {
                // At the same time, in a week both are held (Phase 6, step 6).
                if (! ((string) $lecture->start_time < (string) $other->end_time && (string) $other->start_time < (string) $lecture->end_time)
                    || ! WeekPattern::overlaps($lecture->weeks(), $other->weeks())) {
                    continue;
                }
                $kind = (string) $lecture->room_id === (string) $other->room_id
                    ? 'room'
                    : (array_intersect($teamOf($lecture), $teamOf($other)) !== [] ? 'teacher' : null);
                if ($kind === null) {
                    continue;
                }
                $count++;
                if (count($details) < self::MAX_DETAILS) {
                    $details[] = $this->lecture($lecture) + [
                        'kind' => $kind,
                        'other' => $this->lecture($other) + [
                            'version' => [
                                'id' => (string) $other->schedule_plan_id,
                                'name' => $other->plan?->name,
                                'version_no' => (int) ($other->plan?->version_no ?? 0),
                                'faculty_id' => $other->plan?->faculty_id ? (string) $other->plan->faculty_id : null,
                            ],
                        ],
                    ];
                }
            }
        }

        return ['count' => $count, 'details' => $details];
    }

    /** @return array<string, mixed> */
    private function lecture(ScheduleSession $s): array
    {
        return [
            'id' => (string) $s->id,
            'course_code' => $s->courseOffering?->course?->code,
            'section_name' => $s->sectionInstructor?->section?->section_name,
            'section_number' => $s->sectionInstructor?->section?->section_number,
            'day' => DayMapping::toShort((string) $s->day_value),
            'start' => substr((string) $s->start_time, 0, 5),
            'end' => substr((string) $s->end_time, 0, 5),
            'weeks' => $s->weeks(),
        ];
    }

    /** @return array<string, mixed> */
    private function item(string $key, bool $ok, int $count, array $extra = []): array
    {
        return ['key' => $key, 'ok' => $ok, 'blocking' => $extra['blocking'] ?? true, 'count' => $count] + $extra;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{ok: bool, items: list<array<string, mixed>>, hard_conflicts: int, soft_penalty: ?float}
     */
    private function result(array $items, ?float $soft): array
    {
        $blocking = array_filter($items, fn ($item) => $item['blocking'] && ! $item['ok']);
        $hard = 0;
        foreach ($items as $item) {
            if (in_array($item['key'], ['hard_rules', 'complete', 'in_scope', 'other_versions', 'loads', 'seating'], true)) {
                $hard += $item['count'];
            }
        }

        return ['ok' => $blocking === [], 'items' => array_values($items), 'hard_conflicts' => $hard, 'soft_penalty' => $soft];
    }
}

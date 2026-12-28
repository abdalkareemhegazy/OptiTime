<?php

namespace App\Services\Scheduling;

use App\Enums\SemesterStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Semester;
use App\Models\User;
use App\Services\NotificationDispatchService;
use App\Support\Access\Reach;
use App\Support\Identity\PermissionHolders;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A term's offerings, from the coordinator's estimate to academic affairs'
 * confirmation (Phase 6, step 3; the proposal's matrix: the coordinator
 * responsible, academic affairs accountable).
 *
 * - The estimate (OfferingDemand) is shown first, course by course, with what
 *   applying it would do: add an offering, update a draft's figures, or keep
 *   figures that are confirmed or were adjusted by hand. An offering never
 *   estimated gets its first estimate whatever its status.
 * - A draft's figures can be adjusted, which marks them so a new estimate
 *   leaves them alone; confirmed figures are locked until reopened.
 * - Cancelling takes a course out of the term (and out of the generator);
 *   restoring brings it back as a draft.
 *
 * Everyone works inside their reach: a coordinator of a faculty plans its
 * courses, a dean and a head read theirs. A closed term changes no more.
 */
final class TermOfferings
{
    public const MAX_NOTES = 1000;

    public const MAX_STUDENTS = 10000;

    public const MAX_SECTIONS = 99;

    /** The order the estimate's actions are listed in. */
    private const ACTIONS = ['add', 'update', 'keep', 'same', 'cancelled'];

    public function __construct(
        private readonly OfferingDemand $demand,
        private readonly NotificationDispatchService $dispatch,
    ) {}

    /** The terms a screen offers: every term not closed, by its start. */
    public static function terms(): Collection
    {
        return Semester::query()
            ->where('status', '!=', SemesterStatus::Closed->value)
            ->orderBy('start_date')
            ->get();
    }

    /** The term the page opens on: the first being planned or scheduled, else the current one, else the first open. */
    public static function target(): ?Semester
    {
        $terms = self::terms();

        return $terms->first(fn (Semester $term) => in_array($term->status, ['planning', 'scheduling'], true) && ! $term->is_active)
            ?? $terms->firstWhere('is_active', true)
            ?? $terms->first()
            ?? Semester::query()->orderByDesc('start_date')->first();
    }

    /** @return array<string, mixed> */
    public function overview(Semester $term, User $viewer): array
    {
        $base = [
            'term' => $term->heading(),
            'terms' => self::terms()->map(fn (Semester $open) => $open->heading())->all(),
            'can' => [
                'manage' => $term->isOpen() && $viewer->canPermission('offerings.manage'),
                'confirm' => $term->isOpen() && $viewer->canPermission('offerings.confirm'),
            ],
        ];

        $offerings = $this->inReach(
            CourseOffering::query()
                ->where('semester_id', $term->id)
                ->with(['course:id,code,name_ar,name_en,category,level,credit_hours,is_active,department_id', 'course.department:id,code,name_ar,name_en', 'confirmer:id,full_name,name_en'])
                ->get(),
            $viewer,
            'offerings.view',
        );
        $made = $this->made($offerings);

        $rows = $offerings
            ->map(fn (CourseOffering $offering) => $this->row($offering, $made[$offering->id]))
            ->sortBy(fn (array $row) => [$row['status'] === CourseOffering::CANCELLED ? 1 : 0, $row['course']['code'] ?? ''])
            ->values()
            ->all();
        $live = array_filter($rows, fn (array $row) => $row['status'] !== CourseOffering::CANCELLED);

        return $base + [
            'offerings' => $rows,
            'counts' => [
                'offerings' => count($live),
                'draft' => count(array_filter($rows, fn ($r) => $r['status'] === CourseOffering::DRAFT)),
                'confirmed' => count(array_filter($rows, fn ($r) => $r['status'] === CourseOffering::CONFIRMED)),
                'cancelled' => count($rows) - count($live),
                'not_estimated' => count(array_filter($live, fn ($r) => in_array('not_estimated', $r['flags'], true))),
                'gap' => count(array_filter($live, fn ($r) => in_array('gap', $r['flags'], true))),
            ],
            'totals' => [
                'students' => array_sum(array_column($live, 'expected_students')),
                'theory' => array_sum(array_map(fn ($r) => $r['planned']['theory'], $live)),
                'lab' => array_sum(array_map(fn ($r) => $r['planned']['lab'], $live)),
            ],
            'defaults' => OfferingDemand::defaults(),
        ];
    }

    /**
     * The estimate, with what applying it would do to each course; applied,
     * what it adds and updates is written.
     *
     * @param  array{repeat_percent?: int|null, theory_capacity?: int|null, lab_capacity?: int|null}  $options
     * @param  list<string>  $skip  courses left as they are
     * @return array<string, mixed>
     */
    public function forecast(Semester $term, array $options, bool $apply, User $by, array $skip = []): array
    {
        $this->assertOpen($term);
        $reach = Reach::departmentIds($by, 'offerings.manage');
        $estimates = $this->demand->estimate($term, $options);
        $existing = CourseOffering::query()->where('semester_id', $term->id)->get()->keyBy(fn ($o) => (string) $o->course_id);
        $courses = Course::query()
            ->whereIn('id', array_keys($estimates))
            ->with('department:id,code,name_ar,name_en')
            ->get()
            ->keyBy(fn (Course $c) => (string) $c->id);
        $skip = array_flip($skip);

        $proposals = [];
        foreach ($estimates as $courseId => $estimate) {
            $course = $courses[$courseId] ?? null;
            if (! $course || ($reach !== null && ! in_array(self::departmentOf($course), $reach, true))) {
                continue;
            }
            $offering = $existing[$courseId] ?? null;
            $action = match (true) {
                $offering === null => $estimate['expected'] > 0 && $course->is_active !== false ? 'add' : null,
                $offering->status === CourseOffering::CANCELLED => 'cancelled',
                $offering->adjusted => 'keep',
                $offering->demand === null => 'update',
                $offering->status === CourseOffering::CONFIRMED => 'keep',
                default => $this->differs($offering, $estimate) ? 'update' : 'same',
            };
            if ($action === null) {
                continue;
            }
            $proposals[] = [
                'course' => $this->presentCourse($course),
                'action' => $action,
                'skipped' => isset($skip[$courseId]),
                'offering_id' => $offering?->id,
                'status' => $offering?->status,
                'current' => $offering ? $this->figures($offering) : null,
                // Its first estimate: written even when the figures come out the same.
                'first_estimate' => $offering !== null && $offering->demand === null,
                'estimate' => $this->summary($estimate),
            ];
        }
        usort($proposals, fn ($a, $b) => [array_search($a['action'], self::ACTIONS, true), $a['course']['code']]
            <=> [array_search($b['action'], self::ACTIONS, true), $b['course']['code']]);

        $summary = array_fill_keys(self::ACTIONS, 0);
        foreach ($proposals as $proposal) {
            $summary[$proposal['action']]++;
        }

        $written = ['added' => 0, 'updated' => 0];
        if ($apply) {
            DB::transaction(function () use ($proposals, $estimates, $existing, $term, &$written) {
                foreach ($proposals as $proposal) {
                    if ($proposal['skipped'] || ! in_array($proposal['action'], ['add', 'update'], true)) {
                        continue;
                    }
                    $courseId = $proposal['course']['id'];
                    $estimate = $estimates[$courseId];
                    if ($proposal['action'] === 'add') {
                        CourseOffering::query()->create([
                            'course_id' => $courseId,
                            'semester_id' => $term->id,
                            'is_active' => true,
                            'status' => CourseOffering::DRAFT,
                            ...$this->fromEstimate($estimate),
                        ]);
                        $written['added']++;
                    } else {
                        $offering = $existing[$courseId];
                        // Offered by hand (and estimated then), it stays so while nobody comes of the plans.
                        $offering->fill($this->fromEstimate($estimate, $offering->demand !== null ? $offering->source : null))->save();
                        $written['updated']++;
                    }
                }
            });
            if ($written['added'] + $written['updated'] > 0) {
                $this->tellAwaiting($term, $by);
            }
        }

        $first = $estimates !== [] ? reset($estimates) : null;

        return [
            'term' => $term->heading(),
            'options' => ['repeat_percent' => $first ? $first['repeat_percent'] : (int) ($options['repeat_percent'] ?? OfferingDemand::defaults()['repeat_percent'])],
            // Fall, spring or summer, and how many academic years ahead: what the estimate assumed.
            'position' => $first ? $first['term'] : null,
            'proposals' => $proposals,
            'summary' => $summary,
            'applied' => $apply,
            'written' => $written,
        ];
    }

    /** A course offered by hand (or a cancelled one restored), estimated at once. */
    public function add(Semester $term, string $courseId, User $by): CourseOffering
    {
        $this->assertOpen($term);
        $course = Course::query()->findOrFail($courseId);
        Reach::assertCovers($by, 'offerings.manage', self::departmentOf($course));
        if ($course->is_active === false) {
            throw BusinessRuleException::of('CUR_COURSE_ARCHIVED', 409);
        }
        $offering = CourseOffering::query()->where('semester_id', $term->id)->where('course_id', $courseId)->first();
        if ($offering && $offering->status !== CourseOffering::CANCELLED) {
            throw BusinessRuleException::of('OFR_ALREADY_OFFERED', 409);
        }
        $estimate = $this->demand->estimate($term, [], [$courseId])[$courseId] ?? null;

        $offering ??= new CourseOffering(['course_id' => $courseId, 'semester_id' => $term->id]);
        $offering->fill([
            'is_active' => true,
            'status' => CourseOffering::DRAFT,
            'adjusted' => false,
            ...($estimate ? $this->fromEstimate($estimate, 'manual') : []),
        ]);
        $offering->forceFill(['confirmed_at' => null, 'confirmed_by' => null])->save();

        return $offering;
    }

    /**
     * A draft's figures changed by hand: marked as adjusted while they differ
     * from the estimate, so a new estimate leaves them alone.
     *
     * @param  array{expected_students?: int, planned_theory_sections?: int, planned_lab_sections?: int, notes?: ?string}  $data
     */
    public function adjust(CourseOffering $offering, array $data, User $by): CourseOffering
    {
        $this->editable($offering, $by, 'offerings.manage');
        if ($offering->status !== CourseOffering::DRAFT) {
            throw BusinessRuleException::of($offering->status === CourseOffering::CONFIRMED ? 'OFR_CONFIRMED' : 'OFR_CANCELLED', 409);
        }
        $offering->fill(array_intersect_key($data, array_flip(['expected_students', 'planned_theory_sections', 'planned_lab_sections', 'notes'])));
        $estimate = $offering->demand;
        $offering->adjusted = is_array($estimate)
            ? ($offering->expected_students !== (int) ($estimate['expected'] ?? 0)
                || $offering->planned_theory_sections !== (int) ($estimate['sections']['theory'] ?? 0)
                || $offering->planned_lab_sections !== (int) ($estimate['sections']['lab'] ?? 0))
            : ($offering->adjusted || array_intersect_key($data, array_flip(['expected_students', 'planned_theory_sections', 'planned_lab_sections'])) !== []);
        $offering->save();

        return $offering;
    }

    /** A confirmed course stays until academic affairs reopens it. */
    public function cancel(CourseOffering $offering, User $by): CourseOffering
    {
        $this->editable($offering, $by, 'offerings.manage');
        if ($offering->status === CourseOffering::CONFIRMED) {
            throw BusinessRuleException::of('OFR_CONFIRMED', 409);
        }
        $offering->forceFill([
            'status' => CourseOffering::CANCELLED,
            'is_active' => false,
            'confirmed_at' => null,
            'confirmed_by' => null,
        ])->save();

        return $offering;
    }

    public function restore(CourseOffering $offering, User $by): CourseOffering
    {
        $this->editable($offering, $by, 'offerings.manage');
        if ($offering->course?->is_active === false) {
            throw BusinessRuleException::of('CUR_COURSE_ARCHIVED', 409);
        }
        $offering->forceFill(['status' => CourseOffering::DRAFT, 'is_active' => true])->save();

        return $offering;
    }

    /**
     * Academic affairs confirms drafts: those named, or every draft in reach.
     *
     * @param  list<string>|null  $ids
     * @return int how many were confirmed
     */
    public function confirm(Semester $term, ?array $ids, User $by): int
    {
        $this->assertOpen($term);
        $drafts = $this->inReach(
            CourseOffering::query()
                ->where('semester_id', $term->id)
                ->where('status', CourseOffering::DRAFT)
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
                ->with('course:id,department_id')
                ->get(),
            $by,
            'offerings.confirm',
        );
        if ($drafts->isEmpty()) {
            return 0;
        }
        CourseOffering::query()->whereIn('id', $drafts->pluck('id'))->update([
            'status' => CourseOffering::CONFIRMED,
            'confirmed_at' => now(),
            'confirmed_by' => $by->id,
        ]);
        $this->tellConfirmed($term, $by, $drafts);

        return $drafts->count();
    }

    public function reopen(CourseOffering $offering, User $by): CourseOffering
    {
        $this->editable($offering, $by, 'offerings.confirm');
        if ($offering->status !== CourseOffering::CONFIRMED) {
            throw BusinessRuleException::of('OFR_NOT_CONFIRMED', 409);
        }
        $offering->forceFill(['status' => CourseOffering::DRAFT, 'confirmed_at' => null, 'confirmed_by' => null])->save();

        return $offering;
    }

    /**
     * The courses that can be added: active, in reach, not offered yet (or
     * cancelled), matching what was typed.
     *
     * @return list<array<string, mixed>>
     */
    public function courseOptions(Semester $term, User $by, string $query): array
    {
        $reach = Reach::departmentIds($by, 'offerings.manage');
        $taken = CourseOffering::query()->where('semester_id', $term->id)->where('status', '!=', CourseOffering::CANCELLED)->pluck('course_id');
        $query = trim($query);

        return Course::query()
            ->where('is_active', true)
            ->whereNotIn('id', $taken)
            ->when($reach !== null, fn ($q) => $q->whereIn('department_id', $reach))
            ->when($query !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('code', 'like', '%'.$query.'%')
                ->orWhere('name_ar', 'like', '%'.$query.'%')
                ->orWhere('name_en', 'like', '%'.$query.'%')))
            ->with('department:id,code,name_ar,name_en')
            ->orderBy('code')
            ->limit(30)
            ->get()
            ->map(fn (Course $course) => $this->presentCourse($course))
            ->all();
    }

    /** @return array<string, mixed> one offering, with the estimate's cohorts and the course's last runs */
    public function present(CourseOffering $offering): array
    {
        return ['estimate' => $offering->demand] + $this->row($offering, $this->made(collect([$offering]))[$offering->id]);
    }

    /**
     * What the term already has of some offerings: the course's sections in it,
     * those cancelled left out, and the lectures placed for them.
     *
     * @param  Collection<int, CourseOffering>  $offerings  of one term
     * @return array<string, array{theory: int, lab: int, lectures: int}> by offering
     */
    private function made(Collection $offerings): array
    {
        $sections = DB::table('course_sections')
            ->where('semester_id', $offerings->first()?->semester_id)->whereIn('course_id', $offerings->pluck('course_id'))->where('status', '!=', 'cancelled')
            ->groupBy('course_id', 'section_type')->selectRaw('course_id, section_type, count(*) as sections')
            ->get()->groupBy('course_id')->map(fn (Collection $own) => $own->pluck('sections', 'section_type'));
        $lectures = DB::table('schedule_sessions')->whereIn('course_offering_id', $offerings->pluck('id'))
            ->groupBy('course_offering_id')->selectRaw('course_offering_id, count(*) as lectures')->pluck('lectures', 'course_offering_id');

        return $offerings->mapWithKeys(fn (CourseOffering $offering) => [$offering->id => [
            'theory' => (int) ($sections[$offering->course_id]['room'] ?? 0),
            'lab' => (int) ($sections[$offering->course_id]['lab'] ?? 0),
            'lectures' => (int) ($lectures[$offering->id] ?? 0),
        ]])->all();
    }

    /**
     * One offering's line. It leaves out the estimate's cohorts and history,
     * which the offering's own panel reads whole.
     *
     * @param  array{theory: int, lab: int, lectures: int}  $made
     * @return array<string, mixed>
     */
    private function row(CourseOffering $offering, array $made): array
    {
        $course = $offering->course;
        ['lectures' => $lectures] = $made;
        $existing = Arr::only($made, ['theory', 'lab']);
        $planned = ['theory' => (int) $offering->planned_theory_sections, 'lab' => (int) $offering->planned_lab_sections];
        $estimate = is_array($offering->demand) ? $offering->demand : null;
        $live = $offering->status !== CourseOffering::CANCELLED;

        $flags = [];
        if ($live && $estimate === null) {
            $flags[] = 'not_estimated';
        }
        if ($live && ($planned['theory'] > $existing['theory'] || $planned['lab'] > $existing['lab'])) {
            $flags[] = 'gap';
        }
        if ($estimate && ($estimate['source'] ?? '') === 'catalogue') {
            $flags[] = 'catalogue';
        }
        if ($estimate && ($estimate['repeaters'] ?? 0) > 0) {
            $flags[] = 'repeaters';
        }
        if ($offering->adjusted) {
            $flags[] = 'adjusted';
        }
        if ($live && $estimate !== null && (int) $offering->expected_students === 0) {
            $flags[] = 'no_students';
        }

        return [
            'id' => (string) $offering->id,
            'course' => $course ? $this->presentCourse($course) : null,
            'status' => $offering->status,
            'source' => $offering->source,
            'adjusted' => (bool) $offering->adjusted,
            'expected_students' => (int) $offering->expected_students,
            'forecast_demand' => $offering->forecast_demand,
            'planned' => $planned,
            'existing' => $existing,
            'estimate' => $estimate === null ? null : Arr::except($estimate, ['cohorts', 'history']),
            'cohorts' => $estimate ? count($estimate['cohorts'] ?? []) : 0,
            'notes' => $offering->notes,
            'estimated_at' => $offering->estimated_at?->toIso8601String(),
            'confirmed_at' => $offering->confirmed_at?->toIso8601String(),
            'confirmed_by' => $offering->confirmer ? [
                'name' => $offering->confirmer->full_name,
                'name_en' => $offering->confirmer->name_en,
            ] : null,
            'lectures' => $lectures,
            'flags' => $flags,
        ];
    }

    /* ---- Inner workings ------------------------------------------------------------------ */

    /** Every change waits for the migration, and none is made to a closed term. */
    private function assertOpen(Semester $term): void
    {
        if (! $term->isOpen()) {
            throw BusinessRuleException::of('OFR_TERM_CLOSED', 409);
        }
    }

    /** The offering's term is open and its course within the person's reach. */
    private function editable(CourseOffering $offering, User $by, string $code): void
    {
        $offering->loadMissing(['semester', 'course']);
        $this->assertOpen($offering->semester);
        Reach::assertCovers($by, $code, self::departmentOf($offering->course));
    }

    /**
     * @param  Collection<int, CourseOffering>  $offerings
     * @return Collection<int, CourseOffering>
     */
    private function inReach(Collection $offerings, User $viewer, string $code): Collection
    {
        $reach = Reach::departmentIds($viewer, $code);
        if ($reach === null) {
            return $offerings;
        }

        return $offerings->filter(fn (CourseOffering $o) => in_array(self::departmentOf($o->course), $reach, true))->values();
    }

    private static function departmentOf(?Course $course): ?string
    {
        return $course?->department_id ? (string) $course->department_id : null;
    }

    /** @param  array<string, mixed>  $estimate */
    private function differs(CourseOffering $offering, array $estimate): bool
    {
        $stored = is_array($offering->demand) ? $offering->demand : [];

        return (int) $offering->expected_students !== (int) $estimate['expected']
            || (int) $offering->planned_theory_sections !== (int) $estimate['sections']['theory']
            || (int) $offering->planned_lab_sections !== (int) $estimate['sections']['lab']
            // The same figures reached another way: what explains them is kept true.
            || (int) ($stored['plan_students'] ?? -1) !== (int) $estimate['plan_students']
            || (int) ($stored['repeaters_expected'] ?? -1) !== (int) $estimate['repeaters_expected']
            || ($stored['source'] ?? null) !== $estimate['source'];
    }

    /**
     * An offering's figures from an estimate.
     *
     * @param  array<string, mixed>  $estimate
     * @return array<string, mixed>
     */
    private function fromEstimate(array $estimate, ?string $keepSource = null): array
    {
        return [
            'expected_students' => (int) $estimate['expected'],
            'planned_theory_sections' => min(self::MAX_SECTIONS, (int) $estimate['sections']['theory']),
            'planned_lab_sections' => min(self::MAX_SECTIONS, (int) $estimate['sections']['lab']),
            'source' => $estimate['source'] === 'none' && $keepSource === 'manual' ? 'manual' : $estimate['source'],
            'demand' => $estimate,
            'adjusted' => false,
            'estimated_at' => now(),
        ];
    }

    /** @return array<string, int> */
    private function figures(CourseOffering $offering): array
    {
        return [
            'expected' => (int) $offering->expected_students,
            'theory' => (int) $offering->planned_theory_sections,
            'lab' => (int) $offering->planned_lab_sections,
        ];
    }

    /**
     * @param  array<string, mixed>  $estimate
     * @return array<string, mixed>
     */
    private function summary(array $estimate): array
    {
        return [
            'source' => $estimate['source'],
            'expected' => $estimate['expected'],
            'plan_students' => $estimate['plan_students'],
            'repeaters' => $estimate['repeaters'],
            'repeaters_expected' => $estimate['repeaters_expected'],
            'theory' => $estimate['sections']['theory'],
            'lab' => $estimate['sections']['lab'],
            'cohorts' => array_map(fn ($c) => ['program_code' => $c['program_code'], 'level' => $c['level'], 'students' => $c['students'], 'catalogue' => $c['catalogue']], $estimate['cohorts']),
            'last' => $estimate['history'][0] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentCourse(Course $course): array
    {
        return [
            'id' => (string) $course->id,
            'code' => (string) $course->code,
            'name_ar' => $course->name_ar,
            'name_en' => $course->name_en,
            'category' => $course->category,
            'level' => $course->level,
            'credit_hours' => $course->credit_hours,
            'is_active' => $course->is_active !== false,
            'department' => $course->department ? [
                'id' => (string) $course->department->id,
                'code' => $course->department->code,
                'name_ar' => $course->department->name_ar,
                'name_en' => $course->department->name_en,
            ] : null,
        ];
    }

    /** Academic affairs is told the term's offerings are prepared, with how many drafts await them. */
    private function tellAwaiting(Semester $term, User $by): void
    {
        $recipients = PermissionHolders::ids('offerings.confirm', (string) $by->id);
        $count = CourseOffering::query()->where('semester_id', $term->id)->where('status', CourseOffering::DRAFT)->count();
        if ($recipients === [] || $count === 0) {
            return;
        }
        $this->dispatch->notifyUsers(
            $recipients,
            'Offerings await confirmation',
            'The offerings of '.($term->name_en ?: $term->code).' are ready to confirm: '.$count.($count === 1 ? ' course.' : ' courses.'),
            'offerings_awaiting',
            'medium',
            [
                'count' => $count,
                'semester_id' => (string) $term->id,
                'semester_name' => (string) ($term->name_en ?: $term->code),
                'semester_name_ar' => (string) ($term->name_ar ?: $term->code),
                'route' => '/coordinator/offerings?semester='.$term->id,
            ],
            'offerings-awaiting:'.$term->id,
            60,
        );
    }

    /**
     * Whoever prepares offerings in the confirmed courses' departments is told.
     *
     * @param  Collection<int, CourseOffering>  $confirmed
     */
    private function tellConfirmed(Semester $term, User $by, Collection $confirmed): void
    {
        $departments = $confirmed->map(fn (CourseOffering $o) => self::departmentOf($o->course))->filter()->unique()->values();
        $recipients = array_values(array_filter(
            PermissionHolders::ids('offerings.manage', (string) $by->id),
            fn (string $id) => ($user = User::query()->find($id)) !== null
                && $departments->contains(fn (string $department) => Reach::covers($user, 'offerings.manage', $department)),
        ));
        if ($recipients === []) {
            return;
        }
        $this->dispatch->notifyUsers(
            $recipients,
            'Offerings confirmed',
            'Academic affairs confirmed the offerings of '.($term->name_en ?: $term->code).': '.$confirmed->count().($confirmed->count() === 1 ? ' course.' : ' courses.'),
            'offerings_confirmed',
            'medium',
            [
                'count' => $confirmed->count(),
                'semester_id' => (string) $term->id,
                'semester_name' => (string) ($term->name_en ?: $term->code),
                'semester_name_ar' => (string) ($term->name_ar ?: $term->code),
                'route' => '/coordinator/offerings?semester='.$term->id,
            ],
            'offerings-confirmed:'.$term->id,
            30,
        );
    }
}

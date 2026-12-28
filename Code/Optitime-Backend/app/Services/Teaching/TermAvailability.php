<?php

namespace App\Services\Teaching;

use App\Models\Instructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Models\InstructorAvailabilityReminder;
use App\Models\ScheduleSetting;
use App\Models\Semester;
use App\Models\User;
use App\Services\NotificationDispatchService;
use App\Services\ScheduleSettingAdminSerializer;
use App\Support\Access\Reach;
use App\Support\Teaching\AvailabilityTerms;
use App\Support\Teaching\AvailabilityWeek;
use App\Support\Teaching\TeachingLoads;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's availability for a term (Phase 6, step 2): their week for the
 * term being planned, saved as a draft and submitted; and, for whoever builds
 * the timetable or oversees the teachers, who has given it, who has a draft,
 * who has not started, when the teachers are free between them, and a
 * reminder to those who have not handed theirs in.
 *
 * A week says, step by step, preferred or closed (with a reason when given);
 * every other step is open. The engines keep a lecture out of a closed step
 * and lean towards the preferred ones.
 *
 * Before the migration that gives each week its term, a teacher keeps the one
 * week they had: read and saved as it was, with nothing to submit.
 */
final class TermAvailability
{
    public const MAX_NOTES = 500;

    /** Hours between two reminders a person sends one teacher, and between automatic ones. */
    public const MANUAL_GAP_HOURS = 12;

    public const AUTOMATIC_GAP_HOURS = 48;

    public function __construct(private readonly NotificationDispatchService $dispatch) {}

    /* ---- One teacher's week ------------------------------------------------------------ */

    /**
     * A teacher's week for a term, with what their screen needs around it.
     *
     * @return array<string, mixed>
     */
    public function mine(Instructor $instructor, ?Semester $term): array
    {
        $rules = AvailabilityWeek::rules();
        $profile = $term ? $this->profileFor($instructor, $term) : null;
        $cells = $this->cellsIn($profile);
        $entry = $term ? AvailabilityTerms::entry($term) : ['open' => false];

        return [
            'term' => $term ? AvailabilityTerms::present($term) : null,
            'terms' => $this->termsOf($instructor),
            'history' => $this->historyOf($instructor, $term),
            ...$this->stateOf($profile),
            'notes' => $profile?->notes,
            'cells' => $cells,
            'week' => $this->measure($cells, AvailabilityWeek::weekMinutes($rules)),
            'load' => $this->loadOf($instructor, $term),
            'grid' => $this->gridContext(),
            'reasons' => InstructorAvailabilityCell::REASONS,
            'can' => [
                'edit' => $term !== null && $entry['open'],
                'submit' => $term !== null && $entry['open'],
            ],
        ];
    }

    /**
     * Where a teacher's week for a term stands, for their home screen: whether
     * it is in, and what it leaves open.
     *
     * @return array<string, mixed>
     */
    public function glance(Instructor $instructor, ?Semester $term): array
    {
        $profile = $term ? $this->profileFor($instructor, $term) : null;

        return [
            'status' => $this->stateOf($profile)['status'],
            'term' => $term ? ['id' => (string) $term->id, 'name_ar' => (string) $term->name_ar, 'name_en' => (string) $term->name_en] : null,
            'week' => $this->measure($this->cellsIn($profile), AvailabilityWeek::weekMinutes(AvailabilityWeek::rules())),
        ];
    }

    /**
     * Saves a teacher's week for a term as a whole, and submits it when asked.
     *
     * A change after submitting makes it a draft again until it is submitted
     * once more; saving what is already there changes nothing.
     *
     * @param  list<array<string, mixed>>  $cells  shaped by the request's rules
     * @return array{changed: bool, submitted: bool, view: array<string, mixed>}
     */
    public function save(Instructor $instructor, Semester $term, array $cells, ?string $notes, bool $submit, User $by): array
    {
        AvailabilityTerms::assertOpen($term);
        $checked = AvailabilityWeek::check($cells);
        if ($checked['errors'] !== []) {
            throw ValidationException::withMessages($checked['errors']);
        }
        $notes = $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, self::MAX_NOTES) : null;

        $outcome = DB::transaction(function () use ($instructor, $term, $checked, $notes, $submit, $by) {
            $profile = $this->profileFor($instructor, $term);
            if ($profile === null) {
                $profile = new InstructorAvailabilityProfile(['instructor_id' => $instructor->id]);
                $profile->forceFill(['semester_id' => $term->id, 'status' => InstructorAvailabilityProfile::DRAFT]);
                $profile->save();
            }
            $before = $this->fingerprint($this->cellsIn($profile), $profile->notes);

            $profile->cells()->delete();
            $now = now();
            $rows = array_map(function (array $cell) use ($profile, $now) {
                $row = [
                    'id' => (string) Str::uuid7(),
                    'availability_profile_id' => $profile->id,
                    'day_value' => $cell['day_value'],
                    'start_time' => $cell['start_time'],
                    'end_time' => $cell['end_time'],
                    'status' => $cell['status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $row['reason_code'] = $cell['reason_code'];
                $row['reason'] = $cell['reason'];

                return $row;
            }, $checked['cells']);
            foreach (array_chunk($rows, 200) as $chunk) {
                InstructorAvailabilityCell::query()->insert($chunk);
            }

            $after = $this->fingerprint($this->cellsIn($profile), $notes);
            $changed = $after !== $before;
            $profile->notes = $notes;
            $submitted = false;
            if ($submit) {
                $profile->forceFill([
                    'status' => InstructorAvailabilityProfile::SUBMITTED,
                    'submitted_at' => $now,
                    'submitted_by' => $by->id,
                ]);
                $submitted = true;
            } elseif ($changed) {
                // Changed since it was handed in: a draft until it is handed in again.
                $profile->status = InstructorAvailabilityProfile::DRAFT;
            }
            if ($changed || $submitted || $profile->isDirty()) {
                $profile->updated_at = $now;
            }
            $profile->save();

            return ['changed' => $changed, 'submitted' => $submitted];
        });

        if ($outcome['submitted']) {
            $this->tellSubmitted($instructor, $term);
        }

        return $outcome + ['view' => $this->mine($instructor->fresh(), $term)];
    }

    /* ---- Everyone's, for whoever follows them ---------------------------------------- */

    /**
     * One teacher's week, for whoever follows them: as the teacher sees it,
     * with the reminders sent.
     *
     * @return array<string, mixed>
     */
    public function weekOf(Instructor $instructor, Semester $term, User $viewer): array
    {
        Reach::assertCovers($viewer, 'instructor_availability.overview', $this->departmentOf($instructor));
        $view = $this->mine($instructor, $term);
        $sent = InstructorAvailabilityReminder::query()->with('sender')->where('semester_id', $term->id)->where('instructor_id', $instructor->id)->orderByDesc('created_at')->get();
        $user = $instructor->user;

        return [
            'instructor' => [
                'id' => (string) $instructor->id,
                'name' => (string) ($user?->full_name ?? ''),
                'name_en' => (string) ($user?->name_en ?? ''),
                'email' => (string) ($user?->email ?? ''),
                'employee_number' => $user?->employee_number,
                'avatar_url' => $user?->avatar_url,
                'department' => $user?->department ? [
                    'id' => (string) $user->department->id,
                    'name_ar' => (string) $user->department->name_ar,
                    'name_en' => (string) $user->department->name_en,
                ] : null,
            ],
            'term' => $view['term'],
            'status' => $view['status'],
            'submitted_at' => $view['submitted_at'],
            'updated_at' => $view['updated_at'],
            'notes' => $view['notes'],
            'cells' => $view['cells'],
            'week' => $view['week'],
            'load' => $view['load'],
            'grid' => $view['grid'],
            'reminders' => $sent->map(fn (InstructorAvailabilityReminder $r) => [
                'at' => $r->created_at?->toIso8601String(),
                'automatic' => (bool) $r->automatic,
                'by' => $r->sender ? ['name' => (string) $r->sender->full_name, 'name_en' => (string) ($r->sender->name_en ?? '')] : null,
            ])->values()->all(),
            'can' => [
                'remind' => $viewer->canPermission('instructor_availability.remind')
                    && Reach::covers($viewer, 'instructor_availability.remind', $this->departmentOf($instructor))
                    && $view['status'] !== 'submitted',
            ],
        ];
    }

    /**
     * Reminds the teachers who have not handed in their week for a term: the
     * ones asked for, or every one the sender follows. A teacher who has
     * submitted, or was reminded a short while ago, is left out and said so.
     *
     * @param  list<string>|null  $instructorIds
     * @return array{reminded: list<string>, skipped: list<array{id: string, reason: string}>}
     */
    public function remind(Semester $term, ?array $instructorIds, ?User $by, bool $automatic = false): array
    {
        $followed = $by ? $this->followedBy($by, 'instructor_availability.remind') : $this->followedBy(null, '');
        $reach = $followed->keyBy(fn (Instructor $i) => (string) $i->id);
        $asked = $instructorIds !== null ? array_values(array_unique(array_map('strval', $instructorIds))) : $reach->keys()->all();

        $profiles = $this->profilesOf($asked, $term);
        $gap = $automatic ? self::AUTOMATIC_GAP_HOURS : self::MANUAL_GAP_HOURS;
        $recent = InstructorAvailabilityReminder::query()
            ->where('semester_id', $term->id)
            ->whereIn('instructor_id', $asked)
            ->where('created_at', '>', now()->subHours($gap))
            ->pluck('instructor_id')
            ->map(fn ($id) => (string) $id)
            ->flip();

        $reminded = [];
        $skipped = [];
        foreach ($asked as $id) {
            $instructor = $reach[$id] ?? null;
            if ($instructor === null) {
                $skipped[] = ['id' => $id, 'reason' => 'out_of_reach'];

                continue;
            }
            if (($profiles[$id] ?? null)?->isSubmitted()) {
                $skipped[] = ['id' => $id, 'reason' => 'submitted'];

                continue;
            }
            if (isset($recent[$id])) {
                $skipped[] = ['id' => $id, 'reason' => 'recent'];

                continue;
            }
            $reminded[] = $id;
        }

        if ($reminded !== []) {
            $now = now();
            InstructorAvailabilityReminder::query()->insert(array_map(fn (string $id) => [
                'id' => (string) Str::uuid7(),
                'semester_id' => $term->id,
                'instructor_id' => $id,
                'sent_by' => $by?->id,
                'automatic' => $automatic,
                'created_at' => $now,
            ], $reminded));
            $this->tellReminded($reminded, $term, $by, $automatic);
        }

        return ['reminded' => $reminded, 'skipped' => $skipped];
    }

    /* ---- Inside --------------------------------------------------------------------------- */

    private function profileFor(Instructor $instructor, Semester $term): ?InstructorAvailabilityProfile
    {
        return InstructorAvailabilityProfile::query()
            ->where('instructor_id', $instructor->id)->where('semester_id', $term->id)
            ->first();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, InstructorAvailabilityProfile> by instructor id
     */
    private function profilesOf(array $ids, Semester $term): array
    {
        if ($ids === []) {
            return [];
        }

        return InstructorAvailabilityProfile::query()
            ->whereIn('instructor_id', $ids)
            ->where('semester_id', $term->id)
            ->with('submitter:id,full_name,name_en')
            ->get()
            ->keyBy(fn (InstructorAvailabilityProfile $p) => (string) $p->instructor_id)
            ->all();
    }

    /**
     * What some weeks say, in the order of the week: plain rows, as a term
     * holds tens of thousands of cells.
     *
     * @param  array<string>  $profileIds
     * @return array<string, list<array{day: string, start: string, end: string, status: string, reason_code: ?string, reason: ?string}>> by profile id
     */
    private function cellsOf(array $profileIds): array
    {
        $day = array_flip(AvailabilityWeek::DAYS);

        return DB::table('instructor_availability_cells')
            ->whereIn('availability_profile_id', array_values($profileIds))
            ->orderBy('start_time')
            ->get()
            ->sortBy(fn (object $cell) => $day[(string) $cell->day_value] ?? -1)
            ->groupBy('availability_profile_id')
            ->map(fn (Collection $cells) => $cells->map(fn (object $cell) => [
                'day' => (string) $cell->day_value,
                'start' => substr((string) $cell->start_time, 0, 5),
                'end' => substr((string) $cell->end_time, 0, 5),
                'status' => (string) $cell->status,
                'reason_code' => $cell->reason_code,
                'reason' => $cell->reason,
            ])->values()->all())
            ->all();
    }

    /** @return list<array{day: string, start: string, end: string, status: string, reason_code: ?string, reason: ?string}> */
    private function cellsIn(?InstructorAvailabilityProfile $profile): array
    {
        return $profile === null ? [] : $this->cellsOf([(string) $profile->id])[(string) $profile->id] ?? [];
    }

    /** @return array{status: string, submitted_at: ?string, updated_at: ?string, submitted_by: ?array<string, string>} */
    private function stateOf(?InstructorAvailabilityProfile $profile): array
    {
        if ($profile === null) {
            return ['status' => 'none', 'submitted_at' => null, 'updated_at' => null, 'submitted_by' => null];
        }
        // Before the migration a saved week was what the timetable followed: as good as handed in.
        $by = $profile->submitter;

        return [
            'status' => (string) $profile->status,
            'submitted_at' => $profile->submitted_at?->toIso8601String(),
            'updated_at' => $profile->updated_at?->toIso8601String(),
            'submitted_by' => $by ? ['name' => (string) $by->full_name, 'name_en' => (string) ($by->name_en ?? '')] : null,
        ];
    }

    /**
     * How a week adds up: the minutes a lecture can be placed in, those
     * preferred and those closed, inside the teaching week.
     *
     * @param  list<array<string, mixed>>  $cells
     * @return array{minutes: int, open_minutes: int, preferred_minutes: int, closed_minutes: int, unexplained_minutes: int}
     */
    private function measure(array $cells, int $week): array
    {
        $preferred = 0;
        $closed = 0;
        $unexplained = 0;
        foreach ($cells as $cell) {
            $minutes = max(0, (int) AvailabilityWeek::minutes($cell['end']) - (int) AvailabilityWeek::minutes($cell['start']));
            if ($cell['status'] === 'unavailable') {
                $closed += $minutes;
                if (($cell['reason_code'] ?? null) === null && trim((string) ($cell['reason'] ?? '')) === '') {
                    $unexplained += $minutes;
                }
            } else {
                $preferred += $minutes;
            }
        }

        return [
            'minutes' => $week,
            'open_minutes' => max(0, $week - $closed),
            'preferred_minutes' => $preferred,
            'closed_minutes' => $closed,
            'unexplained_minutes' => $unexplained,
        ];
    }

    /** @return array{sections: int, hours: int, min_hours: int, max_hours: int} */
    private function loadOf(Instructor $instructor, ?Semester $term): array
    {
        $load = $term ? (TeachingLoads::of((string) $instructor->id, (string) $term->id)[(string) $instructor->id] ?? null) : null;

        return [
            'sections' => (int) ($load['planned_sections'] ?? 0),
            'hours' => (int) ($load['hours'] ?? 0),
            'min_hours' => (int) $instructor->min_work_hours_per_week,
            'max_hours' => (int) $instructor->max_work_hours_per_week,
        ];
    }

    /**
     * The active teachers a permission reaches: everyone for a global grant,
     * a dean's faculty, a head's department; everyone for the scheduler.
     *
     * @return Collection<int, Instructor>
     */
    private function followedBy(?User $user, string $code): Collection
    {
        $reach = $user ? Reach::departmentIds($user, $code) : null;

        return Instructor::query()
            ->with(['user.department'])
            ->whereHas('user', fn ($q) => $q->where('is_active', true)
                ->when($reach !== null, fn ($u) => $u->whereIn('department_id', $reach)))
            ->get()
            ->sortBy(fn (Instructor $i) => (string) ($i->user?->full_name ?? ''))
            ->values();
    }

    private function departmentOf(Instructor $instructor): ?string
    {
        $id = $instructor->user?->department_id;

        return $id !== null ? (string) $id : null;
    }

    /**
     * The terms a teacher can give their week for, with where theirs stands.
     *
     * @return list<array<string, mixed>>
     */
    private function termsOf(Instructor $instructor): array
    {
        $terms = AvailabilityTerms::open();
        $profiles = InstructorAvailabilityProfile::query()->where('instructor_id', $instructor->id)->withCount('cells')->get()->keyBy(fn ($p) => (string) $p->semester_id);

        return $terms->map(function (Semester $term) use ($profiles) {
            $profile = $profiles[(string) $term->id] ?? null;

            return AvailabilityTerms::present($term) + [
                'mine' => [
                    'status' => $profile ? (string) $profile->status : 'none',
                    'cells' => (int) ($profile->cells_count ?? 0),
                ],
            ];
        })->values()->all();
    }

    /**
     * The other terms a teacher gave a week for, latest first: a week to start from.
     *
     * @return list<array<string, mixed>>
     */
    private function historyOf(Instructor $instructor, ?Semester $current): array
    {
        return InstructorAvailabilityProfile::query()
            ->with('semester')
            ->withCount('cells')
            ->where('instructor_id', $instructor->id)
            ->when($current !== null, fn ($q) => $q->where('semester_id', '!=', $current->id))
            ->whereNotNull('semester_id')
            ->get()
            ->filter(fn (InstructorAvailabilityProfile $p) => $p->semester !== null && $p->cells_count > 0)
            ->sortByDesc(fn (InstructorAvailabilityProfile $p) => $p->semester->start_date?->timestamp ?? 0)
            ->take(6)
            ->map(fn (InstructorAvailabilityProfile $p) => [
                'id' => (string) $p->semester->id,
                'code' => (string) $p->semester->code,
                'name_ar' => (string) $p->semester->name_ar,
                'name_en' => (string) $p->semester->name_en,
                'status' => (string) $p->status,
                'cells' => (int) $p->cells_count,
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> the grid the screens draw the week on */
    private function gridContext(): array
    {
        $settings = ScheduleSetting::query()->orderBy('created_at')->first();

        return $settings ? ScheduleSettingAdminSerializer::toInstructorAvailabilityGridContext($settings) : [];
    }

    /** @param  list<array<string, mixed>>  $cells */
    private function fingerprint(array $cells, ?string $notes): string
    {
        $parts = array_map(fn (array $c) => implode('|', [$c['day'], $c['start'], $c['end'], $c['status'], $c['reason_code'] ?? '', $c['reason'] ?? '']), $cells);
        sort($parts);

        return md5(implode("\n", $parts).'#'.trim((string) $notes));
    }

    /** Whoever builds the timetable is told a teacher handed in their week. */
    private function tellSubmitted(Instructor $instructor, Semester $term): void
    {
        $user = $instructor->user;
        $coordinators = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        if ($coordinators === []) {
            return;
        }
        $name = (string) ($user?->full_name ?? '');
        $nameEn = (string) ($user?->name_en ?? '');
        $this->dispatch->notifyUsers(
            $coordinators,
            'Availability submitted',
            ($nameEn !== '' ? $nameEn : ($name !== '' ? $name : 'An instructor')).' submitted their availability for '.($term->name_en ?: $term->code).'.',
            'availability_submitted',
            'low',
            [
                'instructor_id' => (string) $instructor->id,
                'instructor_name' => $nameEn !== '' ? $nameEn : $name,
                'instructor_name_ar' => $name,
                'semester_id' => (string) $term->id,
                'semester_name' => (string) ($term->name_en ?: $term->code),
                'semester_name_ar' => (string) ($term->name_ar ?: $term->code),
                'route' => '/coordinator/availability?semester='.$term->id.'&instructor='.$instructor->id,
            ],
            // A teacher who hands it in again soon after is one piece of news.
            'availability-submitted:'.$instructor->id.':'.$term->id,
            30,
        );
    }

    /** @param  list<string>  $instructorIds */
    private function tellReminded(array $instructorIds, Semester $term, ?User $by, bool $automatic): void
    {
        $userIds = Instructor::query()->whereIn('id', $instructorIds)->pluck('user_id')->map(fn ($id) => (string) $id)->all();
        if ($userIds === []) {
            return;
        }
        $entry = AvailabilityTerms::entry($term);
        $closesAt = $entry['window']['current']['ends_at'] ?? null;
        $this->dispatch->notifyUsers(
            $userIds,
            'Give your availability',
            'Please give your availability for '.($term->name_en ?: $term->code).($closesAt ? ' before '.substr((string) $closesAt, 0, 10) : '').'.',
            'availability_reminder',
            'medium',
            [
                'semester_id' => (string) $term->id,
                'semester_name' => (string) ($term->name_en ?: $term->code),
                'semester_name_ar' => (string) ($term->name_ar ?: $term->code),
                'closes_at' => $closesAt,
                'automatic' => $automatic,
                'by' => $by ? (string) $by->full_name : null,
                'by_en' => $by ? (string) ($by->name_en ?? '') : null,
                'route' => '/instructor/availability?semester='.$term->id,
            ],
        );
    }
}

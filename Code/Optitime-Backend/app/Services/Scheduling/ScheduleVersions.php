<?php

namespace App\Services\Scheduling;

use App\Enums\SemesterStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Faculty;
use App\Models\ScheduleComment;
use App\Models\ScheduleSession;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Models\StatusTransition;
use App\Models\User;
use App\Scheduling\DayMapping;
use App\Services\NotificationDispatchService;
use App\Services\ScheduleSessionStudentAssignmentService;
use App\Support\Access\Reach;
use App\Support\Identity\PermissionHolders;
use App\Support\Scheduling\Seats;
use App\Support\Scheduling\TimetableInForce;
use App\Support\Scheduling\WeekLectures;
use Illuminate\Support\Facades\DB;

/**
 * A term's timetable versions and their workflow (Phase 6, step 5).
 *
 * The coordinator drafts a version, for the whole institution or one
 * faculty: empty, generated into, or cloned from another. Its checklist runs
 * before it is submitted. Academic affairs returns it with comments pinned to
 * its lectures, or approves it, and publishes it: the version of the same
 * scope published before it is archived, its students are seated, and the
 * marks, mark sheets, requests and room reports of the version it replaces
 * follow into it. A version for one faculty is read together with the other
 * faculties' versions in force; one for the whole institution replaces every
 * version of the term.
 *
 * The proposal's matrix: approving and publishing the timetable is academic
 * affairs' (responsible and accountable), the coordinator consulted.
 */
final class ScheduleVersions
{
    public function __construct(
        private readonly VersionChecklist $checklist,
        private readonly VersionCarryOver $carryOver,
        private readonly ScheduleSessionStudentAssignmentService $seating,
        private readonly NotificationDispatchService $dispatch,
    ) {}

    /**
     * The term the versions open on: the current one, whose timetable the
     * board builds and whose version is in force; else the one being planned.
     */
    public static function defaultTerm(): ?Semester
    {
        return Semester::query()
            ->where('is_active', true)
            ->where('status', '!=', SemesterStatus::Closed->value)
            ->first()
            ?? TermOfferings::target();
    }

    /* ---- Reading ------------------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    public function overview(Semester $term, User $viewer): array
    {
        $versions = $this->visible(SemesterSchedulePlan::query()->where('semester_id', $term->id), $viewer)
            ->withCount(['sessions', 'comments as open_comments_count' => fn ($q) => $q->where('is_resolved', false)])
            ->with(['semester', 'faculty:id,code,name_ar,name_en', 'clonedFrom:id,name,version_no', 'creator:id,full_name,name_en', 'submitter:id,full_name,name_en', 'reviewer:id,full_name,name_en', 'approver:id,full_name,name_en', 'publisher:id,full_name,name_en'])
            ->orderByRaw('faculty_id is null desc')
            ->orderBy('faculty_id')
            ->orderByDesc('version_no')
            ->get();
        $inForce = TimetableInForce::planIds((string) $term->id);

        return [
            'term' => $term->heading(),
            'terms' => TermOfferings::terms()->map(fn (Semester $open) => $open->heading())->all(),
            'faculties' => $this->facultiesFor($viewer),
            'can' => [
                'create' => $term->isOpen() && $viewer->canPermission('schedules.create'),
                'review' => $viewer->canPermission('schedules.review'),
            ],
            'in_force' => $inForce,
            'versions' => $versions->map(fn (SemesterSchedulePlan $v) => $this->present($v, $viewer, $inForce))->values()->all(),
        ];
    }

    /** The versions waiting on academic affairs, and the ones it decided lately. */
    public function approvals(User $viewer): array
    {
        $rows = $this->visible(SemesterSchedulePlan::query(), $viewer)
            ->where(fn ($q) => $q
                ->whereIn('status', [SemesterSchedulePlan::SUBMITTED, SemesterSchedulePlan::APPROVED])
                ->orWhere(fn ($recent) => $recent
                    ->whereIn('status', [SemesterSchedulePlan::RETURNED, SemesterSchedulePlan::PUBLISHED])
                    ->where('updated_at', '>=', now()->subDays(30))))
            ->withCount(['sessions', 'comments as open_comments_count' => fn ($q) => $q->where('is_resolved', false)])
            ->with(['semester', 'faculty:id,code,name_ar,name_en', 'clonedFrom:id,name,version_no', 'creator:id,full_name,name_en', 'submitter:id,full_name,name_en', 'reviewer:id,full_name,name_en', 'approver:id,full_name,name_en', 'publisher:id,full_name,name_en'])
            ->orderByRaw("case status when 'submitted' then 0 when 'approved' then 1 else 2 end")
            ->orderByDesc('submitted_at')
            ->orderByDesc('updated_at')
            ->get();

        return [
            'versions' => $rows->map(fn (SemesterSchedulePlan $v) => $this->present($v, $viewer) + ['term' => $v->semester?->heading()])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(SemesterSchedulePlan $version, User $viewer): array
    {
        $version->loadCount(['sessions', 'comments as open_comments_count' => fn ($q) => $q->where('is_resolved', false)])
            ->loadMissing(['semester', 'faculty:id,code,name_ar,name_en', 'clonedFrom:id,name,version_no', 'creator:id,full_name,name_en', 'submitter:id,full_name,name_en', 'reviewer:id,full_name,name_en', 'approver:id,full_name,name_en', 'publisher:id,full_name,name_en']);

        return $this->present($version, $viewer) + [
            'term' => $version->semester?->heading(),
            'checklist' => $version->checklist,
            'stale' => $version->checklist !== null && (int) ($version->checklist['lock_version'] ?? -1) !== (int) $version->lock_version,
            'replaces' => $this->replacedBy($version)['versions'],
            'scope_clash' => $this->replacedBy($version)['clash'],
        ];
    }

    /**
     * Its week as the weekly screens read one (WeekLectures), with the comments
     * pinned to its lectures. Someone who only looks, a dean or a head, gets
     * their own courses'.
     *
     * @return array<string, mixed>
     */
    public function lectures(SemesterSchedulePlan $version, User $viewer): array
    {
        $comments = ScheduleComment::query()->where('schedule_plan_id', $version->id)->whereNotNull('schedule_session_id')
            ->selectRaw('schedule_session_id, COUNT(*) as total, SUM(CASE WHEN is_resolved THEN 0 ELSE 1 END) as open')
            ->groupBy('schedule_session_id')->toBase()->get()
            ->mapWithKeys(fn (object $pinned) => [(string) $pinned->schedule_session_id => ['total' => (int) $pinned->total, 'open' => (int) $pinned->open]]);

        return WeekLectures::of([(string) $version->id], $this->departmentsLookedAt($viewer)) + ['comments' => (object) $comments->all()];
    }

    /**
     * Who sits in one of its lectures, by name.
     *
     * @return list<array<string, mixed>>
     */
    public function studentsOf(SemesterSchedulePlan $version, string $lectureId, User $viewer): array
    {
        $departments = $this->departmentsLookedAt($viewer);
        DB::table('schedule_sessions as lecture')
            ->join('course_offerings as offering', 'offering.id', '=', 'lecture.course_offering_id')
            ->join('courses as course', 'course.id', '=', 'offering.course_id')
            ->where('lecture.schedule_plan_id', $version->id)
            ->where('lecture.id', $lectureId)
            ->when($departments !== null, fn ($q) => $q->whereIn('course.department_id', $departments))
            ->existsOr(fn () => abort(404));

        return DB::table('students as student')
            ->join('users as person', 'person.id', '=', 'student.user_id')
            ->whereIn('student.user_id', Seats::studentsIn($lectureId))
            ->orderBy('person.full_name')
            ->get(['person.id', 'person.full_name as name', 'person.name_en', 'student.university_number', 'student.year_level', 'student.study_status'])
            ->all();
    }

    /**
     * The departments whose lectures someone reads of a version: every one for
     * whoever builds or reviews timetables or looks at the whole institution
     * (null), else those their view reaches.
     *
     * @return list<string>|null
     */
    private function departmentsLookedAt(User $viewer): ?array
    {
        return $viewer->canPermission('schedules.update') || $viewer->canPermission('schedules.review')
            ? null
            : Reach::departmentIds($viewer, 'schedules.view');
    }

    /** @return list<array<string, mixed>> */
    public function history(SemesterSchedulePlan $version): array
    {
        return StatusTransition::query()
            ->where('subject_type', $version->getMorphClass())
            ->where('subject_id', $version->id)
            ->with('actor:id,full_name,name_en')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (StatusTransition $t) => [
                'id' => (string) $t->id,
                'action' => $t->action,
                'from' => $t->from_status,
                'to' => $t->to_status,
                'note' => $t->comment,
                'meta' => $t->meta,
                'at' => $t->created_at?->toIso8601String(),
                'actor' => $this->person($t->actor),
            ])->values()->all();
    }

    /* ---- Making and changing ------------------------------------------------------------------------ */

    /** A new draft: empty, or a copy of another version's lectures. */
    public function create(Semester $term, ?string $facultyId, ?string $name, User $by, ?SemesterSchedulePlan $from = null): SemesterSchedulePlan
    {
        $this->assertOpen($term);
        if ($from !== null) {
            $facultyId = $from->faculty_id ? (string) $from->faculty_id : null;
        }
        $this->assertReaches($by, 'schedules.create', $facultyId);

        $version = DB::transaction(function () use ($term, $facultyId, $name, $by, $from) {
            $version = SemesterSchedulePlan::query()->create([
                'semester_id' => $term->id,
                'faculty_id' => $facultyId,
                'name' => $this->cleanName($name),
                'version_no' => $this->nextNumber((string) $term->id, $facultyId),
                'source' => $from !== null ? 'cloned' : 'manual',
                'cloned_from_id' => $from?->id,
                'status' => SemesterSchedulePlan::DRAFT,
                'notes' => $from?->notes,
                'selected_algorithm' => $from?->selected_algorithm,
                'generated_at' => $from?->generated_at,
                'created_by' => $by->id,
            ]);
            if ($from !== null) {
                foreach ($from->sessions()->get() as $lecture) {
                    ScheduleSession::query()->create([
                        'schedule_plan_id' => $version->id,
                        'room_id' => $lecture->room_id,
                        'section_instructor_id' => $lecture->section_instructor_id,
                        'course_offering_id' => $lecture->course_offering_id,
                        'day_value' => $lecture->day_value,
                        'start_time' => $lecture->start_time,
                        'end_time' => $lecture->end_time,
                    ] + ([
                        'week_pattern' => $lecture->weeks(),
                        'is_locked' => (bool) $lecture->is_locked,
                        'locked_by' => $lecture->locked_by,
                        'locked_at' => $lecture->locked_at,
                    ]));
                }
            }
            $this->transition($version, $from !== null ? 'cloned' : 'created', null, SemesterSchedulePlan::DRAFT, $by, null,
                $from !== null ? ['from' => ['id' => (string) $from->id, 'name' => $from->name, 'version_no' => (int) $from->version_no]] : null);

            return $version;
        });
        if ($from !== null) {
            // Its students are seated as its own, as a draft's are.
            $this->seating->syncForPlan((string) $version->id);
        }

        return $version->refresh();
    }

    /** Its name and note, any time before it is archived; its scope while it is drafted. */
    public function update(SemesterSchedulePlan $version, array $data, User $by): SemesterSchedulePlan
    {
        $this->assertReaches($by, 'schedules.update', $version->faculty_id);
        $this->assertFresh($version, $data);
        if ($version->status === SemesterSchedulePlan::ARCHIVED) {
            throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $version->status]);
        }
        $fields = [];
        if (array_key_exists('name', $data)) {
            $fields['name'] = $this->cleanName($data['name']);
        }
        if (array_key_exists('notes', $data)) {
            $fields['notes'] = trim((string) $data['notes']) ?: null;
        }
        if (array_key_exists('faculty_id', $data) && (string) ($data['faculty_id'] ?? '') !== (string) ($version->faculty_id ?? '')) {
            if (! $version->isEditable()) {
                throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $version->status]);
            }
            $this->assertReaches($by, 'schedules.update', $data['faculty_id'] ?? null);
            $fields['faculty_id'] = $data['faculty_id'] ?: null;
            $fields['version_no'] = $this->nextNumber((string) $version->semester_id, $fields['faculty_id']);
        }
        $version->forceFill($fields + ['lock_version' => $version->lock_version + 1])->save();

        return $version;
    }

    public function delete(SemesterSchedulePlan $version, User $by): void
    {
        $this->assertReaches($by, 'schedules.delete', $version->faculty_id);
        if (! $version->isEditable()) {
            throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $version->status]);
        }
        $version->delete();
    }

    /**
     * Runs the checklist and keeps its result on the version.
     *
     * @return array<string, mixed>
     */
    public function check(SemesterSchedulePlan $version, bool $forSubmission = true): array
    {
        $result = $this->checklist->run($version, $forSubmission);
        $now = now();
        $version->forceFill([
            'checklist' => $result + ['lock_version' => (int) $version->lock_version, 'checked_at' => $now->toIso8601String(), 'for_submission' => $forSubmission],
            'checked_at' => $now,
            'hard_conflicts_count' => (int) $result['hard_conflicts'],
        ])->save();

        return $version->checklist;
    }

    /* ---- The workflow ---------------------------------------------------------------------------------- */

    public function submit(SemesterSchedulePlan $version, User $by, ?string $note = null): SemesterSchedulePlan
    {
        $this->assertOpen($version->semester);
        $this->assertReaches($by, 'schedules.submit', $version->faculty_id);
        $this->assertStatus($version, SemesterSchedulePlan::EDITABLE);
        $checklist = $this->check($version, true);
        if (! $checklist['ok']) {
            throw BusinessRuleException::of('SCH_CHECKLIST_FAILED', 422, details: ['checklist' => $checklist]);
        }
        $from = $version->status;
        DB::transaction(function () use ($version, $by, $note, $from) {
            $version->forceFill(['status' => SemesterSchedulePlan::SUBMITTED, 'submitted_by' => $by->id, 'submitted_at' => now()])->save();
            $this->transition($version, 'submitted', $from, SemesterSchedulePlan::SUBMITTED, $by, $note);
        });
        $this->notify(
            $this->holders('schedules.review', $version, (string) $by->id),
            'A timetable awaits your review',
            $this->label($version).' was submitted for approval.',
            'schedule_version_submitted',
            $version,
            '/schedule/approvals?version='.$version->id,
        );

        return $version;
    }

    /** Taken back before it is reviewed. */
    public function withdraw(SemesterSchedulePlan $version, User $by): SemesterSchedulePlan
    {
        $this->assertReaches($by, 'schedules.submit', $version->faculty_id);
        $this->assertStatus($version, [SemesterSchedulePlan::SUBMITTED]);
        DB::transaction(function () use ($version, $by) {
            $version->forceFill(['status' => SemesterSchedulePlan::DRAFT])->save();
            $this->transition($version, 'withdrawn', SemesterSchedulePlan::SUBMITTED, SemesterSchedulePlan::DRAFT, $by, null);
        });

        return $version;
    }

    /** Back to the coordinator with a note, kept as a comment on the whole version. */
    public function returnToCoordinator(SemesterSchedulePlan $version, User $by, string $note): SemesterSchedulePlan
    {
        $this->assertReaches($by, 'schedules.review', $version->faculty_id);
        $this->assertStatus($version, [SemesterSchedulePlan::SUBMITTED, SemesterSchedulePlan::APPROVED]);
        $note = trim($note);
        if ($note === '') {
            throw BusinessRuleException::of('SCH_RETURN_NEEDS_NOTE', 422);
        }
        $from = $version->status;
        DB::transaction(function () use ($version, $by, $note, $from) {
            $version->forceFill([
                'status' => SemesterSchedulePlan::RETURNED,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'approved_by' => null,
                'approved_at' => null,
            ])->save();
            ScheduleComment::query()->create(['schedule_plan_id' => $version->id, 'author_id' => $by->id, 'body' => $note]);
            $this->transition($version, 'returned', $from, SemesterSchedulePlan::RETURNED, $by, $note);
        });
        $this->notify(
            array_values(array_unique(array_filter([(string) $version->submitted_by, (string) $version->created_by]))),
            'Your timetable was returned',
            $this->label($version).' was returned with comments.',
            'schedule_version_returned',
            $version,
            '/coordinator/weekly-schedule?version='.$version->id,
        );

        return $version;
    }

    public function approve(SemesterSchedulePlan $version, User $by, ?string $note = null): SemesterSchedulePlan
    {
        $this->assertOpen($version->semester);
        $this->assertReaches($by, 'schedules.approve', $version->faculty_id);
        $this->assertStatus($version, [SemesterSchedulePlan::SUBMITTED]);
        // Nothing with a hard rule broken is approved (proposal).
        $checklist = $this->check($version, false);
        if (! $checklist['ok']) {
            throw BusinessRuleException::of('SCH_HARD_CONFLICTS_REMAIN', 422, details: ['checklist' => $checklist]);
        }
        DB::transaction(function () use ($version, $by, $note) {
            $version->forceFill([
                'status' => SemesterSchedulePlan::APPROVED,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'approved_by' => $by->id,
                'approved_at' => now(),
            ])->save();
            $this->transition($version, 'approved', SemesterSchedulePlan::SUBMITTED, SemesterSchedulePlan::APPROVED, $by, $note);
        });
        $this->notify(
            array_values(array_unique(array_filter([(string) $version->submitted_by, (string) $version->created_by]))),
            'Your timetable was approved',
            $this->label($version).' was approved, and waits to be published.',
            'schedule_version_approved',
            $version,
            '/schedule/versions?semester='.$version->semester_id,
        );

        return $version;
    }

    /**
     * Published: the version of the same scope in force is archived, its
     * students seated, and what the replaced lectures held handed over.
     *
     * @return array{version: SemesterSchedulePlan, archived: list<string>, carried: array{records: int}}
     */
    public function publish(SemesterSchedulePlan $version, User $by, ?string $note = null): array
    {
        $this->assertOpen($version->semester);
        $this->assertReaches($by, 'schedules.publish', $version->faculty_id);
        $this->assertStatus($version, [SemesterSchedulePlan::APPROVED]);
        $replaced = $this->replacedBy($version);
        if ($replaced['clash']) {
            throw BusinessRuleException::of('SCH_SCOPE_CLASH', 409);
        }
        $checklist = $this->check($version, false);
        if (! $checklist['ok']) {
            throw BusinessRuleException::of('SCH_HARD_CONFLICTS_REMAIN', 422, details: ['checklist' => $checklist]);
        }
        $replacedIds = array_column($replaced['versions'], 'id');

        $carried = DB::transaction(function () use ($version, $by, $note, $replacedIds) {
            foreach (SemesterSchedulePlan::query()->whereIn('id', $replacedIds)->get() as $old) {
                $old->forceFill(['status' => SemesterSchedulePlan::ARCHIVED, 'archived_by' => $by->id, 'archived_at' => now()])->save();
                $this->transition($old, 'archived', SemesterSchedulePlan::PUBLISHED, SemesterSchedulePlan::ARCHIVED, $by, null,
                    ['replaced_by' => ['id' => (string) $version->id, 'name' => $version->name, 'version_no' => (int) $version->version_no]]);
            }
            $version->forceFill(['status' => SemesterSchedulePlan::PUBLISHED, 'published_by' => $by->id, 'published_at' => now()])->save();

            $this->seating->syncForPlan((string) $version->id);
            $problems = array_filter([
                'student_schedule' => count($this->seating->detectStudentOverlapErrorsForPlan((string) $version->id)),
                'room_capacity' => count($this->seating->detectRoomCapacityErrorsForPlan((string) $version->id)),
                'student_eligibility' => count($this->seating->detectStudentEligibilityErrorsForPlan((string) $version->id)),
                'instructor_workload' => count($this->seating->detectInstructorWeeklyLoadErrorsForPlan((string) $version->id, false)),
            ]);
            if ($problems !== []) {
                throw BusinessRuleException::of('SCH_SEATING_PROBLEMS', 422, details: ['problems' => $problems]);
            }

            $carried = $this->carryOver->carry($replacedIds, $version);
            $this->transition($version, 'published', SemesterSchedulePlan::APPROVED, SemesterSchedulePlan::PUBLISHED, $by, $note,
                ['replaced' => $replacedIds, 'carried' => $carried]);

            return $carried;
        });

        $this->notifyWeek($version);
        $this->notify(
            array_values(array_unique(array_filter([(string) $version->submitted_by, (string) $version->created_by]))),
            'Your timetable was published',
            $this->label($version).' was published.',
            'schedule_version_published',
            $version,
            '/schedule/versions?semester='.$version->semester_id,
        );

        return ['version' => $version, 'archived' => $replacedIds, 'carried' => $carried];
    }

    /**
     * The published versions this one would archive: the one of its faculty,
     * or, for the whole institution, every version of the term. A faculty's
     * version is not published over one for the whole institution: the term
     * is published as a whole or faculty by faculty.
     *
     * @return array{clash: bool, versions: list<array<string, mixed>>}
     */
    public function replacedBy(SemesterSchedulePlan $version): array
    {
        $inForce = SemesterSchedulePlan::query()
            ->whereIn('id', TimetableInForce::planIds((string) $version->semester_id))
            ->where('id', '!=', $version->id)
            ->with('faculty:id,code,name_ar,name_en')
            ->get();
        if ($version->faculty_id !== null && $inForce->contains(fn ($v) => $v->faculty_id === null)) {
            return ['clash' => true, 'versions' => []];
        }
        $replaced = $version->faculty_id === null
            ? $inForce
            : $inForce->where('faculty_id', $version->faculty_id);

        return ['clash' => false, 'versions' => $replaced->map(fn (SemesterSchedulePlan $v) => [
            'id' => (string) $v->id,
            'name' => $v->name,
            'version_no' => (int) $v->version_no,
            'faculty' => $v->faculty ? ['id' => (string) $v->faculty->id, 'code' => $v->faculty->code, 'name_ar' => $v->faculty->name_ar, 'name_en' => $v->faculty->name_en] : null,
        ])->values()->all()];
    }

    /* ---- Comments --------------------------------------------------------------------------------- */

    /** @return list<array<string, mixed>> */
    public function comments(SemesterSchedulePlan $version): array
    {
        return ScheduleComment::query()
            ->where('schedule_plan_id', $version->id)
            ->with(['author:id,full_name,name_en', 'resolver:id,full_name,name_en', 'session.courseOffering.course:id,code,name_ar,name_en', 'session.sectionInstructor.section:id,section_name,section_number'])
            ->orderBy('is_resolved')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ScheduleComment $c) => $this->presentComment($c))
            ->values()->all();
    }

    public function comment(SemesterSchedulePlan $version, User $by, string $body, ?string $sessionId): ScheduleComment
    {
        $this->assertReaches($by, $by->canPermission('schedules.review') ? 'schedules.review' : 'schedules.update', $version->faculty_id);
        if ($version->status === SemesterSchedulePlan::ARCHIVED) {
            throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $version->status]);
        }
        if ($sessionId !== null && ! ScheduleSession::query()->whereKey($sessionId)->where('schedule_plan_id', $version->id)->exists()) {
            throw BusinessRuleException::of('GEN_VALIDATION_FAILED', 422, details: ['schedule_session_id' => 'not_in_version']);
        }

        return ScheduleComment::query()->create([
            'schedule_plan_id' => $version->id,
            'schedule_session_id' => $sessionId,
            'author_id' => $by->id,
            'body' => trim($body),
        ]);
    }

    public function resolveComment(ScheduleComment $comment, User $by, bool $resolved): ScheduleComment
    {
        $version = $comment->version;
        $this->assertReaches($by, $by->canPermission('schedules.review') ? 'schedules.review' : 'schedules.update', $version?->faculty_id);
        $comment->forceFill([
            'is_resolved' => $resolved,
            'resolved_by' => $resolved ? $by->id : null,
            'resolved_at' => $resolved ? now() : null,
        ])->save();

        return $comment;
    }

    public function deleteComment(ScheduleComment $comment, User $by): void
    {
        if ((string) $comment->author_id !== (string) $by->id) {
            throw BusinessRuleException::of('SCH_COMMENT_NOT_YOURS', 403);
        }
        $comment->delete();
    }

    /** @return array<string, mixed> */
    public function presentComment(ScheduleComment $comment): array
    {
        $comment->loadMissing(['author:id,full_name,name_en', 'resolver:id,full_name,name_en', 'session.courseOffering.course:id,code,name_ar,name_en', 'session.sectionInstructor.section:id,section_name,section_number']);
        $lecture = $comment->session;

        return [
            'id' => (string) $comment->id,
            'body' => $comment->body,
            'author' => $this->person($comment->author),
            'author_id' => $comment->author_id ? (string) $comment->author_id : null,
            'created_at' => $comment->created_at?->toIso8601String(),
            'resolved' => (bool) $comment->is_resolved,
            'resolved_by' => $this->person($comment->resolver),
            'resolved_at' => $comment->resolved_at?->toIso8601String(),
            'lecture' => $lecture ? [
                'id' => (string) $lecture->id,
                'course_code' => $lecture->courseOffering?->course?->code,
                'course_name_ar' => $lecture->courseOffering?->course?->name_ar,
                'course_name_en' => $lecture->courseOffering?->course?->name_en,
                'section_name' => $lecture->sectionInstructor?->section?->section_name,
                'day' => DayMapping::toShort((string) $lecture->day_value),
                'start' => substr((string) $lecture->start_time, 0, 5),
                'end' => substr((string) $lecture->end_time, 0, 5),
            ] : null,
        ];
    }

    /* ---- Presenting ----------------------------------------------------------------------------------- */

    /**
     * @param  list<string>|null  $inForce
     * @return array<string, mixed>
     */
    public function present(SemesterSchedulePlan $v, User $viewer, ?array $inForce = null): array
    {
        $inForce ??= TimetableInForce::planIds((string) $v->semester_id);
        $reaches = fn (string $code) => $this->reaches($viewer, $code, $v->faculty_id);
        $open = (bool) $v->semester?->isOpen();
        $editable = $v->isEditable();

        return [
            'id' => (string) $v->id,
            'semester_id' => (string) $v->semester_id,
            'faculty' => $v->faculty ? ['id' => (string) $v->faculty->id, 'code' => $v->faculty->code, 'name_ar' => $v->faculty->name_ar, 'name_en' => $v->faculty->name_en] : null,
            'name' => $v->name,
            'version_no' => (int) $v->version_no,
            'source' => (string) $v->source,
            'cloned_from' => $v->clonedFrom ? ['id' => (string) $v->clonedFrom->id, 'name' => $v->clonedFrom->name, 'version_no' => (int) $v->clonedFrom->version_no] : null,
            'status' => (string) $v->status,
            'notes' => $v->notes,
            'lectures_count' => (int) ($v->sessions_count ?? $v->sessions()->count()),
            'open_comments' => (int) ($v->open_comments_count ?? 0),
            'quality_score' => $v->quality_score,
            'hard_conflicts_count' => (int) $v->hard_conflicts_count,
            'soft_conflicts_count' => (int) $v->soft_conflicts_count,
            'checked_at' => $v->checked_at?->toIso8601String(),
            'check_ok' => is_array($v->checklist) ? (bool) ($v->checklist['ok'] ?? false) : null,
            'lock_version' => (int) $v->lock_version,
            'selected_algorithm' => $v->selected_algorithm,
            'generated_at' => $v->generated_at?->toIso8601String(),
            'created_at' => $v->created_at?->toIso8601String(),
            'updated_at' => $v->updated_at?->toIso8601String(),
            'created_by' => $this->person($v->creator),
            'submitted_by' => $this->person($v->submitter),
            'submitted_at' => $v->submitted_at?->toIso8601String(),
            'reviewed_by' => $this->person($v->reviewer),
            'reviewed_at' => $v->reviewed_at?->toIso8601String(),
            'approved_by' => $this->person($v->approver),
            'approved_at' => $v->approved_at?->toIso8601String(),
            'published_by' => $this->person($v->publisher),
            'published_at' => $v->published_at?->toIso8601String(),
            'archived_at' => $v->archived_at?->toIso8601String(),
            'in_force' => in_array((string) $v->id, $inForce, true),
            'editable' => $editable,
            'can' => [
                'update' => $open && $editable && $reaches('schedules.update'),
                'rename' => $v->status !== SemesterSchedulePlan::ARCHIVED && $reaches('schedules.update'),
                'delete' => $editable && $reaches('schedules.delete'),
                'clone' => $open && $reaches('schedules.create'),
                'submit' => $open && $editable && $reaches('schedules.submit'),
                'withdraw' => $v->status === SemesterSchedulePlan::SUBMITTED && $reaches('schedules.submit'),
                'return' => in_array($v->status, [SemesterSchedulePlan::SUBMITTED, SemesterSchedulePlan::APPROVED], true) && $reaches('schedules.review'),
                'approve' => $open && $v->status === SemesterSchedulePlan::SUBMITTED && $reaches('schedules.approve'),
                'publish' => $open && $v->status === SemesterSchedulePlan::APPROVED && $reaches('schedules.publish'),
                'comment' => $v->status !== SemesterSchedulePlan::ARCHIVED && ($reaches('schedules.review') || $reaches('schedules.update')),
            ],
        ];
    }

    /** Refuses a version outside what the person reads; and everything before the migration. */
    /**
     * Whether someone may decide on a version's conflicts (Phase 6, step 8):
     * a reach to change it, and the version still a draft or returned.
     */
    public function assertEditableBy(SemesterSchedulePlan $version, User $user): void
    {
        $this->assertReaches($user, 'schedules.update', $version->faculty_id);
        if (! $version->isEditable()) {
            throw BusinessRuleException::of('SCH_VERSION_NOT_EDITABLE', 409, details: ['status' => $version->status]);
        }
    }

    public function assertVisible(SemesterSchedulePlan $version, User $viewer): void
    {
        if (! $this->visible(SemesterSchedulePlan::query()->whereKey($version->id), $viewer)->exists()) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => 'schedules.view']);
        }
    }

    /* ---- Inner workings ----------------------------------------------------------------------------- */

    /**
     * The versions a viewer reads: every one for whoever builds or reviews
     * timetables, within their reach; the published ones (in force or
     * archived) for someone who only looks, a dean or a head.
     */
    private function visible($query, User $viewer)
    {
        $builds = $viewer->canPermission('schedules.update') || $viewer->canPermission('schedules.review');
        $code = $viewer->canPermission('schedules.review') ? 'schedules.review' : ($builds ? 'schedules.update' : 'schedules.view');
        $faculties = Reach::facultyIds($viewer, $code);

        return $query
            ->when(! $builds, fn ($q) => $q->wasPublished())
            ->when($faculties !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('faculty_id', $faculties)
                ->when(! $builds, fn ($or) => $or->orWhereNull('faculty_id'))));
    }

    /** @return list<array<string, mixed>> */
    private function facultiesFor(User $viewer): array
    {
        $reach = Reach::facultyIds($viewer, 'schedules.create');

        return Faculty::query()
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach))
            ->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'name_en'])
            ->map(fn ($f) => ['id' => (string) $f->id, 'code' => $f->code, 'name_ar' => $f->name_ar, 'name_en' => $f->name_en])
            ->values()->all();
    }

    private function reaches(User $user, string $code, ?string $facultyId): bool
    {
        if (! $user->canPermission($code)) {
            return false;
        }

        return $facultyId === null ? Reach::isGlobal($user, $code) : Reach::covers($user, $code, null, (string) $facultyId);
    }

    private function assertReaches(User $user, string $code, ?string $facultyId): void
    {
        if (! $this->reaches($user, $code, $facultyId)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN_SCOPE', 403, details: ['permission' => $code]);
        }
    }

    /**
     * The holders of a permission whose reach covers the version.
     *
     * @return list<string>
     */
    private function holders(string $code, SemesterSchedulePlan $version, ?string $except = null): array
    {
        $ids = PermissionHolders::ids($code, $except);
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->get()
            ->filter(fn (User $user) => $this->reaches($user, $code, $version->faculty_id))
            ->map(fn (User $user) => (string) $user->id)
            ->values()->all();
    }

    /** @param  list<string>  $userIds */
    private function notify(array $userIds, string $title, string $message, string $type, SemesterSchedulePlan $version, string $route): void
    {
        if ($userIds === []) {
            return;
        }
        $version->loadMissing(['semester', 'faculty']);
        $this->dispatch->notifyUsers($userIds, $title, $message, $type, 'high', [
            'route' => $route,
            'link' => $route,
            'version_id' => (string) $version->id,
            'version_no' => (int) $version->version_no,
            'version_name' => (string) ($version->name ?? ''),
            'faculty_name' => (string) ($version->faculty?->name_en ?: $version->faculty?->name_ar ?: ''),
            'faculty_name_ar' => (string) ($version->faculty?->name_ar ?: $version->faculty?->name_en ?: ''),
            'semester_name' => (string) ($version->semester?->name_en ?: $version->semester?->code ?: ''),
            'semester_name_ar' => (string) ($version->semester?->name_ar ?: $version->semester?->code ?: ''),
        ], 'version:'.$type.':'.$version->id, 5);
    }

    /** The teachers and students of a version just published: their week changed. */
    private function notifyWeek(SemesterSchedulePlan $version): void
    {
        $teachers = DB::table('schedule_sessions as s')
            ->join('course_section_instructors as carrier', 'carrier.id', '=', 's.section_instructor_id')
            ->join('course_section_instructors as team', 'team.section_id', '=', 'carrier.section_id')
            ->join('instructors as i', 'i.id', '=', 'team.instructor_id')
            ->where('s.schedule_plan_id', $version->id)
            ->distinct()
            ->pluck('i.user_id')->map(fn ($id) => (string) $id)->all();
        $students = Seats::studentsOf([(string) $version->id]);
        foreach ([[$teachers, '/instructor/weekly-schedule'], [$students, '/student/weekly-schedule']] as [$ids, $route]) {
            if ($ids !== []) {
                $this->dispatch->notifyUsers($ids, 'New schedule published', 'A new published schedule is available for your classes.', 'schedule_published', 'high', [
                    'route' => $route,
                    'link' => $route,
                    'plan_id' => (string) $version->id,
                ]);
            }
        }
    }

    private function transition(SemesterSchedulePlan $version, string $action, ?string $from, string $to, ?User $by, ?string $note, ?array $meta = null): void
    {
        // Kept with every other status change (`status_transitions`).
        StatusTransition::query()->create([
            'subject_type' => $version->getMorphClass(),
            'subject_id' => $version->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $by?->id,
            'comment' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }

    private function nextNumber(string $semesterId, ?string $facultyId): int
    {
        return (int) SemesterSchedulePlan::query()
            ->where('semester_id', $semesterId)
            ->when($facultyId === null, fn ($q) => $q->whereNull('faculty_id'), fn ($q) => $q->where('faculty_id', $facultyId))
            ->max('version_no') + 1;
    }

    private function cleanName(mixed $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : mb_substr($name, 0, 150);
    }

    /** "Version 3 (Faculty of Informatics, Fall 2026)", for the English notices. */
    private function label(SemesterSchedulePlan $version): string
    {
        $version->loadMissing(['semester', 'faculty']);
        $name = $version->name ?: 'Version '.$version->version_no;
        $scope = $version->faculty?->name_en ?: 'the whole institution';

        return $name.' ('.$scope.', '.($version->semester?->name_en ?: $version->semester?->code).')';
    }

    /** @param  list<string>  $statuses */
    private function assertStatus(SemesterSchedulePlan $version, array $statuses): void
    {
        if (! in_array((string) $version->status, $statuses, true)) {
            throw BusinessRuleException::of('SCH_WRONG_STATUS', 409, details: ['status' => $version->status, 'expected' => $statuses]);
        }
    }

    /** A save made from a screen that read an older copy of the version is refused. */
    private function assertFresh(SemesterSchedulePlan $version, array $data): void
    {
        if (array_key_exists('lock_version', $data) && $data['lock_version'] !== null && (int) $data['lock_version'] !== (int) $version->lock_version) {
            throw BusinessRuleException::of('SCH_VERSION_STALE', 409, details: ['lock_version' => (int) $version->lock_version]);
        }
    }

    private function assertOpen(?Semester $term): void
    {
        if (! $term?->isOpen()) {
            throw BusinessRuleException::of('SCH_TERM_CLOSED', 409);
        }
    }

    /** @return array{id: string, name: ?string, name_en: ?string}|null */
    private function person(?User $user): ?array
    {
        return $user ? ['id' => (string) $user->id, 'name' => $user->full_name, 'name_en' => $user->name_en] : null;
    }
}

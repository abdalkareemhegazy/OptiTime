<?php

namespace App\Http\Controllers\Api\Scheduling;

use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Models\SemesterSchedulePlan;
use App\Services\AuditLogger;
use App\Services\Calendar\WindowService;
use App\Services\Scheduling\ScheduleConflicts;
use App\Services\Scheduling\ScheduleVersions;
use App\Services\Scheduling\VersionComparison;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A term's timetable versions and their workflow (Phase 6, step 5; plan:
 * `ScheduleVersionController`, `ScheduleWorkflowController`,
 * `ScheduleComparisonController`).
 *
 * Reading needs `schedules.view` (a dean or a head reads the published ones
 * of their faculty); making a version `schedules.create`, changing it
 * `schedules.update`, deleting a draft `schedules.delete`; submitting and
 * withdrawing `schedules.submit` (the coordinator); returning
 * `schedules.review`, approving `schedules.approve` and publishing
 * `schedules.publish` (academic affairs). A version for one faculty is
 * reached by a grant over that faculty; one for the whole institution by a
 * global grant.
 */
class ScheduleVersionController extends Controller
{
    public function __construct(
        private readonly ScheduleVersions $versions,
        private readonly VersionComparison $comparison,
        private readonly ScheduleConflicts $conflicts,
    ) {}

    /** The term's versions: the term asked for, else the one the board builds. */
    public function index(Request $request): JsonResponse
    {
        $asked = $request->query('semester_id');
        $term = is_string($asked) && $asked !== '' ? Semester::query()->findOrFail($asked) : ScheduleVersions::defaultTerm();
        // Before the migration there is nothing of the workflow to show.
        if ($term === null) {
            return response()->json([
                'term' => null,
                'terms' => [],
                'faculties' => [],
                'can' => ['create' => false, 'review' => false],
                'in_force' => [],
                'versions' => [],
            ]);
        }

        return response()->json($this->versions->overview($term, $request->user()));
    }

    /** Academic affairs' inbox: the versions waiting on it, and the ones decided lately. */
    public function approvals(Request $request): JsonResponse
    {
        return response()->json($this->versions->approvals($request->user()));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json(['version' => $this->versions->show($version, $request->user())]);
    }

    public function lectures(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json($this->versions->lectures($version, $request->user()));
    }

    /** Who sits in one of its lectures: read when the lecture is opened. */
    public function students(Request $request, string $id, string $lecture): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json(['students' => $this->versions->studentsOf($version, $lecture, $request->user())]);
    }

    public function history(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json(['history' => $this->versions->history($version)]);
    }

    /**
     * A version's conflicts as its last check found them, made again when its
     * lectures have changed since (Phase 6, step 8), with its quality.
     */
    public function conflicts(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json($this->conflicts->forVersion($version) + ['can' => ['decide' => $this->canDecide($request, $version)]]);
    }

    /** A version's quality out of 100, rule by rule (the plan's `/quality`). */
    public function quality(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $made = $this->conflicts->forVersion($version);

        return response()->json(['quality' => $made['quality'], 'checked_at' => $made['checked_at']]);
    }

    /** Checks a version's saved lectures again, now (the plan's `/validate`). */
    public function validateVersion(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);

        return response()->json($this->conflicts->forVersion($version, true) + ['can' => ['decide' => $this->canDecide($request, $version)]]);
    }

    /** Sets a soft conflict aside, with the reason; the board's live ones too, by their key. */
    public function ignoreConflict(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $this->versions->assertEditableBy($version, $request->user());
        $data = $request->validate([
            'key' => ['required', 'string', 'size:32'],
            'type' => ['required', 'string', 'in:'.implode(',', ScheduleConflicts::SOFT_TYPES)],
            'lectures' => ['nullable', 'array', 'max:50'],
            'lectures.*' => ['string', 'max:64'],
            'details' => ['nullable', 'array'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $row = $this->conflicts->ignore($version, $data + ['severity' => 'soft'], trim($data['reason']), $request->user());
        $this->audit($request, 'schedules.conflict_ignored', $version, $data['reason'], ['conflict' => $data['key'], 'type' => $data['type']]);

        return response()->json(['ignored' => ['key' => (string) $row->conflict_key, 'note' => $row->note, 'ignored_at' => $row->ignored_at?->toIso8601String()]]);
    }

    /** Takes a conflict set aside back into the open list. */
    public function restoreConflict(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $this->versions->assertEditableBy($version, $request->user());
        $data = $request->validate(['key' => ['required', 'string', 'size:32']]);
        $this->conflicts->restore($version, $data['key']);
        $this->audit($request, 'schedules.conflict_restored', $version, null, ['conflict' => $data['key']]);

        return response()->json(['restored' => $data['key']]);
    }

    /** Whether the asker may set a version's soft conflicts aside: theirs to change, and still a draft. */
    private function canDecide(Request $request, SemesterSchedulePlan $version): bool
    {
        try {
            $this->versions->assertEditableBy($version, $request->user());

            return true;
        } catch (BusinessRuleException) {
            return false;
        }
    }

    /** Two versions of the same term, lecture by lecture. */
    public function compare(Request $request): JsonResponse
    {
        $data = $request->validate(['a' => ['required', 'uuid'], 'b' => ['required', 'uuid', 'different:a']]);
        $a = $this->visible($request, $data['a']);
        $b = $this->visible($request, $data['b']);
        if ((string) $a->semester_id !== (string) $b->semester_id) {
            throw BusinessRuleException::of('SCH_COMPARE_TERMS', 422);
        }

        return response()->json([
            'a' => $this->versions->present($a, $request->user()),
            'b' => $this->versions->present($b, $request->user()),
        ] + $this->comparison->compare($a, $b));
    }

    /** A new draft, empty or cloned from another version. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'semester_id' => ['required', 'uuid', 'exists:semesters,id'],
            'faculty_id' => ['nullable', 'uuid', 'exists:faculties,id'],
            'name' => ['nullable', 'string', 'max:150'],
            'clone_from_id' => ['nullable', 'uuid'],
        ]);
        $from = ! empty($data['clone_from_id']) ? $this->visible($request, $data['clone_from_id']) : null;
        if ($from !== null && (string) $from->semester_id !== (string) $data['semester_id']) {
            throw BusinessRuleException::of('SCH_COMPARE_TERMS', 422);
        }
        $semester = Semester::query()->findOrFail($data['semester_id']);
        // Building a term's timetable is held to its windows, once it has any.
        app(WindowService::class)->assertOpen($semester, WindowType::Timetabling);
        $version = $this->versions->create($semester, $data['faculty_id'] ?? null, $data['name'] ?? null, $request->user(), $from);
        AuditLogger::log($request->user(), $from ? 'schedules.clone' : 'schedules.create', SemesterSchedulePlan::class, (string) $version->id,
            ['version_no' => $version->version_no, 'faculty_id' => $version->faculty_id] + ($from ? ['from' => (string) $from->id] : []), $request);

        return response()->json(['version' => $this->versions->show($version, $request->user())], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'faculty_id' => ['sometimes', 'nullable', 'uuid', 'exists:faculties,id'],
            'lock_version' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);
        $version = $this->visible($request, $id);
        $before = ['name' => $version->name, 'notes' => $version->notes, 'faculty_id' => $version->faculty_id];
        $this->versions->update($version, $data, $request->user());
        AuditLogger::record(
            action: 'schedules.update',
            user: $request->user(),
            entity: SemesterSchedulePlan::class,
            entityId: (string) $version->id,
            payload: ['version_no' => $version->version_no],
            request: $request,
            before: $before,
            after: ['name' => $version->name, 'notes' => $version->notes, 'faculty_id' => $version->faculty_id],
        );

        return response()->json(['version' => $this->versions->show($version->fresh(), $request->user())]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $summary = ['version_no' => $version->version_no, 'name' => $version->name, 'faculty_id' => $version->faculty_id];
        $this->versions->delete($version, $request->user());
        AuditLogger::log($request->user(), 'schedules.delete', SemesterSchedulePlan::class, $id, $summary, $request);

        return response()->json(['deleted' => true]);
    }

    /** Runs the checklist: for submitting while it is drafted, for deciding once it is submitted. */
    public function check(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $checklist = $this->versions->check($version, $version->isEditable());

        return response()->json(['checklist' => $checklist, 'version' => $this->versions->show($version->fresh(), $request->user())]);
    }

    public function submit(Request $request, string $id): JsonResponse
    {
        $note = $this->note($request);
        $version = $this->visible($request, $id);
        app(WindowService::class)->assertOpen($version->semester, WindowType::Timetabling);
        $this->versions->submit($version, $request->user(), $note);
        $this->audit($request, 'schedules.submit', $version, $note);

        return $this->answer($request, $version);
    }

    public function withdraw(Request $request, string $id): JsonResponse
    {
        $version = $this->visible($request, $id);
        $this->versions->withdraw($version, $request->user());
        $this->audit($request, 'schedules.withdraw', $version, null);

        return $this->answer($request, $version);
    }

    public function returnToCoordinator(Request $request, string $id): JsonResponse
    {
        $note = $this->note($request, true);
        $version = $this->visible($request, $id);
        $this->versions->returnToCoordinator($version, $request->user(), (string) $note);
        $this->audit($request, 'schedules.return', $version, $note);

        return $this->answer($request, $version);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $note = $this->note($request);
        $version = $this->visible($request, $id);
        $this->versions->approve($version, $request->user(), $note);
        $this->audit($request, 'schedules.approve', $version, $note);

        return $this->answer($request, $version);
    }

    public function publish(Request $request, string $id): JsonResponse
    {
        $note = $this->note($request);
        $version = $this->visible($request, $id);
        $result = $this->versions->publish($version, $request->user(), $note);
        $this->audit($request, 'schedules.publish', $version, $note, ['archived' => $result['archived'], 'carried' => $result['carried']]);

        return response()->json([
            'version' => $this->versions->show($version->fresh(), $request->user()),
            'archived' => $result['archived'],
            'carried' => $result['carried'],
        ]);
    }

    /* ---- Inner workings ------------------------------------------------------------------------ */

    /** A version the person may read, else refused. */
    private function visible(Request $request, string $id): SemesterSchedulePlan
    {
        $version = SemesterSchedulePlan::query()->with('semester')->findOrFail($id);
        $this->versions->assertVisible($version, $request->user());

        return $version;
    }

    private function note(Request $request, bool $required = false): ?string
    {
        $data = $request->validate(['note' => [$required ? 'required' : 'nullable', 'string', 'max:2000']]);

        return isset($data['note']) ? trim((string) $data['note']) : null;
    }

    private function audit(Request $request, string $action, SemesterSchedulePlan $version, ?string $note, array $extra = []): void
    {
        AuditLogger::log($request->user(), $action, SemesterSchedulePlan::class, (string) $version->id, [
            'version_no' => $version->version_no,
            'name' => $version->name,
            'faculty_id' => $version->faculty_id,
            'semester_id' => $version->semester_id,
            'status' => $version->status,
        ] + ($note ? ['note' => $note] : []) + $extra, $request);
    }

    private function answer(Request $request, SemesterSchedulePlan $version): JsonResponse
    {
        return response()->json(['version' => $this->versions->show($version->fresh(), $request->user())]);
    }
}

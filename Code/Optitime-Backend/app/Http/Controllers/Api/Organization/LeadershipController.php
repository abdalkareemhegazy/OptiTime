<?php

namespace App\Http\Controllers\Api\Organization;

use App\Actions\Organization\AssignLeaderAction;
use App\Actions\Organization\AssignManagerAction;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AdministrativeUnit;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\Access\Reach;
use App\Support\Organization\LeaderCandidates;
use App\Support\Organization\UnitLeaders;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Who leads each part of the institution: a faculty's dean, a department's
 * head, an administrative unit's manager.
 *
 * Naming one takes its own permission (`faculties.appoint`,
 * `departments.appoint`, `administrative_units.appoint`), apart from editing
 * the faculty, department or unit. A dean or a head is given a role by it, so
 * like any role change it asks the person doing it to confirm who they are.
 */
class LeadershipController extends Controller
{
    /** Each kind of post: its model, the permission that names it, the one that reads it, its trail action. */
    private const KINDS = [
        'faculty' => [Faculty::class, 'faculties.appoint', 'faculties.view', 'faculties.dean_assign'],
        'department' => [Department::class, 'departments.appoint', 'departments.view', 'departments.head_assign'],
        'unit' => [AdministrativeUnit::class, 'administrative_units.appoint', 'administrative_units.view', AssignManagerAction::ACTION],
    ];

    /** A post's appointments the page lists; the audit trail keeps the rest. */
    private const HISTORY_LIMIT = 30;

    public function assignDean(Request $request, string $id, AssignLeaderAction $assign): JsonResponse
    {
        $faculty = Faculty::query()->findOrFail($id);
        Reach::assertCovers($request->user(), 'faculties.appoint', null, (string) $faculty->id);
        [$person, $endsAt] = $this->validated($request);

        $assign->handle($request->user(), $faculty, $person, $endsAt, $request);

        return response()->json(UnitLeaders::of(collect([$faculty->fresh()]))[$id]);
    }

    public function assignHead(Request $request, string $id, AssignLeaderAction $assign): JsonResponse
    {
        $department = Department::query()->findOrFail($id);
        // A dean names the heads of their own faculty's departments only.
        Reach::assertCovers($request->user(), 'departments.appoint', (string) $department->id, (string) $department->faculty_id);
        [$person, $endsAt] = $this->validated($request);

        $assign->handle($request->user(), $department, $person, $endsAt, $request);

        return response()->json(UnitLeaders::of(collect([$department->fresh()]))[$id]);
    }

    /** An office's manager, or nobody; a manager is given no role, so there is no end date to it. */
    public function assignManager(Request $request, string $id, AssignManagerAction $assign): JsonResponse
    {
        $unit = AdministrativeUnit::query()->findOrFail($id);
        $data = $request->validate(['user_id' => ['present', 'nullable', 'uuid', 'exists:users,id']]);
        $person = $data['user_id'] ? User::query()->findOrFail($data['user_id']) : null;

        $unit = $assign->handle($request->user(), $unit, $person, $request);

        return response()->json(['manager_user_id' => $unit->manager_user_id]);
    }

    /**
     * One post's appointments, newest first (`GET /organization/appointments?kind=&id=`):
     * who was named or removed, by whom, and until when.
     */
    public function appointments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'id' => ['required', 'uuid'],
        ]);
        [$model, , $reads, $action] = self::KINDS[$data['kind']];
        $this->assertReads($request->user(), $model::query()->findOrFail($data['id']), $reads);

        $rows = AuditLog::query()->where('action', $action)->where('target_id', $data['id'])
            ->with('actor:id,full_name,name_en')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->map(fn (AuditLog $entry) => [
                'id' => $entry->id,
                'at' => $entry->created_at?->toIso8601String(),
                'before' => $entry->before_data['leader'] ?? null,
                'after' => $entry->after_data['leader'] ?? null,
                'ends_at' => $entry->after_data['ends_at'] ?? null,
                'actor' => $entry->actor ? ['name' => $entry->actor->full_name, 'name_en' => $entry->actor->name_en] : null,
            ]);

        return response()->json($rows->values()->all());
    }

    /**
     * Staff who could fill a post (`GET /organization/leader-candidates?kind=&id=&q=`),
     * the post's own people first, each with what they already lead.
     */
    public function candidates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'id' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();
        $appoints = self::KINDS[$data['kind']][1];
        if (! $user->canPermission($appoints)) {
            throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => $appoints]);
        }

        // Someone who names heads in one faculty picks from that faculty's staff.
        $within = $data['kind'] === 'unit' || Reach::isGlobal($user, $appoints) ? null : Reach::departmentIds($user, $appoints);

        return response()->json(LeaderCandidates::find($data['kind'], $data['id'] ?? null, trim((string) ($data['q'] ?? '')), $within));
    }

    private function assertReads(User $user, Faculty|Department|AdministrativeUnit $post, string $permission): void
    {
        match (true) {
            $post instanceof Faculty => Reach::assertCovers($user, $permission, null, (string) $post->id),
            $post instanceof Department => Reach::assertCovers($user, $permission, (string) $post->id, (string) $post->faculty_id),
            default => $user->canPermission($permission) ?: throw BusinessRuleException::of('GEN_FORBIDDEN', 403, details: ['permission' => $permission]),
        };
    }

    /** @return array{0: User|null, 1: CarbonImmutable|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'user_id' => ['present', 'nullable', 'uuid', 'exists:users,id'],
            'ends_at' => ['nullable', 'date', 'after:now'],
        ]);

        $person = $data['user_id'] ? User::query()->findOrFail($data['user_id']) : null;
        $endsAt = ! empty($data['ends_at']) && $person ? CarbonImmutable::parse($data['ends_at']) : null;

        return [$person, $endsAt];
    }
}

<?php

namespace App\Http\Controllers\Api\Organization;

use App\Enums\UserType;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AdministrativeUnit;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The institution's administrative units (API reference §5:
 * `/administrative-units`), a tree of offices each under the one it reports
 * to, with a manager, a place and the staff who work there. The manager is
 * named apart (`PUT /administrative-units/{id}/manager`, LeadershipController).
 *
 * The list is flat — every unit with its `parent_id` — and small enough that
 * the screen builds the tree itself.
 */
class AdministrativeUnitController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = $this->loaded(AdministrativeUnit::query())
            ->orderBy('code')
            ->get()
            ->map(fn (AdministrativeUnit $unit) => $this->present($unit));

        return response()->json($rows->values()->all());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->detailed($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $unit = AdministrativeUnit::query()->create($data);
        AuditLogger::log($request->user(), 'administrative_units.create', AdministrativeUnit::class, $unit->id, $data, $request);

        return response()->json($this->detailed($unit->id), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $unit = AdministrativeUnit::query()->findOrFail($id);
        $data = $this->validated($request, $unit);

        $before = $unit->only(array_keys($data));
        $unit->fill($data)->save();
        $changed = array_filter($data, fn ($value, $field) => ($before[$field] ?? null) != $value, ARRAY_FILTER_USE_BOTH);

        AuditLogger::record(
            action: 'administrative_units.update',
            user: $request->user(),
            entity: AdministrativeUnit::class,
            entityId: $unit->id,
            payload: [
                'code' => $unit->code,
                'name_ar' => $unit->name_ar,
                'name_en' => $unit->name_en,
                'fields' => array_keys($changed),
            ],
            request: $request,
            before: array_intersect_key($before, $changed),
            after: $changed,
        );

        return response()->json($this->detailed($unit->id));
    }

    /**
     * A unit goes only once nothing depends on it: no units report to it and
     * nobody works in it. Closing it is the way to retire an office whose
     * staff are still being moved.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $unit = AdministrativeUnit::query()->withCount(['children', 'members'])->findOrFail($id);
        if ($unit->children_count > 0 || $unit->members_count > 0) {
            throw BusinessRuleException::of('ORG_HAS_DEPENDENTS', 422, details: [
                'children_count' => (int) $unit->children_count,
                'members_count' => (int) $unit->members_count,
            ]);
        }

        $unit->delete();
        AuditLogger::log($request->user(), 'administrative_units.delete', AdministrativeUnit::class, $id, [
            'code' => $unit->code,
            'name_ar' => $unit->name_ar,
            'name_en' => $unit->name_en,
        ], $request);

        return response()->json(['deleted' => true]);
    }

    /**
     * Who works in the unit, set as a whole: the accounts listed are placed
     * here (moving from any other unit), and those here but not listed are
     * left in none. Only staff accounts work in a unit.
     */
    public function setMembers(Request $request, string $id): JsonResponse
    {
        $unit = AdministrativeUnit::query()->findOrFail($id);
        $data = $request->validate([
            'user_ids' => ['present', 'array', 'max:500'],
            'user_ids.*' => ['uuid', 'distinct', Rule::exists('users', 'id')],
        ]);
        $wanted = array_values(array_unique(array_map('strval', $data['user_ids'])));

        $ineligible = User::query()->whereIn('id', $wanted)
            ->where('user_type', '!=', UserType::Staff->value)
            ->pluck('id')->map(fn ($value) => (string) $value)->all();
        if ($ineligible !== []) {
            throw BusinessRuleException::of('ORG_UNIT_MEMBER_INELIGIBLE', 422, details: ['user_ids' => $ineligible]);
        }

        $current = $unit->members()->pluck('id')->map(fn ($value) => (string) $value)->all();
        $added = array_values(array_diff($wanted, $current));
        $removed = array_values(array_diff($current, $wanted));

        DB::transaction(function () use ($unit, $added, $removed) {
            if ($added !== []) {
                User::query()->whereIn('id', $added)->update(['administrative_unit_id' => $unit->id]);
            }
            if ($removed !== []) {
                User::query()->whereIn('id', $removed)->update(['administrative_unit_id' => null]);
            }
        });

        AuditLogger::log($request->user(), 'administrative_units.members', AdministrativeUnit::class, $unit->id, [
            'code' => $unit->code,
            'name_ar' => $unit->name_ar,
            'name_en' => $unit->name_en,
            'added' => count($added),
            'removed' => count($removed),
        ], $request);

        return response()->json($this->detailed($unit->id));
    }

    /**
     * Staff accounts to choose a manager or members from, found by name or
     * e-mail, each with the unit and department they are in now.
     */
    public function staff(Request $request): JsonResponse
    {
        $needle = trim((string) $request->input('q', ''));
        $limit = max(1, min(200, (int) $request->input('limit', 40)));

        $rows = User::query()
            ->with(['role', 'administrativeUnit', 'department'])
            ->where('user_type', UserType::Staff->value)
            ->when($needle !== '', function (Builder $query) use ($needle) {
                $like = '%'.addcslashes($needle, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner->where('full_name', 'like', $like)
                    ->orWhere('name_en', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->when($request->filled('unit_id'), fn (Builder $query) => $query->where('administrative_unit_id', $request->input('unit_id')))
            ->orderBy('full_name')
            ->limit($limit)
            ->get()
            ->map(fn (User $user) => $this->person($user));

        return response()->json($rows->values()->all());
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AdministrativeUnit $unit): array
    {
        // Codes are compared as capitals, so "fin" and "FIN" are one code.
        if ($request->has('code')) {
            $request->merge(['code' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('code')))]);
        }
        foreach (['email', 'phone'] as $field) {
            if ($request->has($field) && trim((string) $request->input($field)) === '') {
                $request->merge([$field => null]);
            }
        }

        $sometimes = $unit ? ['sometimes'] : [];
        $data = $request->validate([
            'parent_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('administrative_units', 'id')],
            'code' => [...$sometimes, 'required', 'string', 'min:2', 'max:20',
                'regex:'.AdministrativeUnit::CODE_PATTERN, Rule::unique('administrative_units', 'code')->ignore($unit?->id)],
            'name_ar' => [...$sometimes, 'required', 'string', 'max:150'],
            'name_en' => [...$sometimes, 'required', 'string', 'max:150'],
            'building_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('buildings', 'id')],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{2,30}$/'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('parent_id', $data)) {
            $this->checkPlace($unit, $data['parent_id']);
        }

        return $data;
    }

    /**
     * A unit cannot report to itself or to a unit below it, and the tree stays
     * within AdministrativeUnit::MAX_DEPTH levels with everything under it.
     */
    private function checkPlace(?AdministrativeUnit $unit, ?string $parentId): void
    {
        $parents = AdministrativeUnit::parentMap();
        if ($unit && $parentId !== null) {
            if ($parentId === $unit->id || in_array($parentId, AdministrativeUnit::descendantsOf($unit->id, $parents), true)) {
                throw BusinessRuleException::of('ORG_UNIT_CYCLE', 422);
            }
        }

        $height = $unit ? AdministrativeUnit::heightOf($unit->id, $parents) : 1;
        $depth = AdministrativeUnit::depthOf($parentId, $parents) + $height;
        if ($depth > AdministrativeUnit::MAX_DEPTH) {
            throw BusinessRuleException::of('ORG_UNIT_TOO_DEEP', 422, details: [
                'max_depth' => AdministrativeUnit::MAX_DEPTH,
                'depth' => $depth,
            ]);
        }
    }

    private function loaded(Builder $query): Builder
    {
        return $query->with(['manager', 'building'])->withCount(['children', 'members']);
    }

    /** @return array<string, mixed> */
    private function detailed(string $id): array
    {
        $unit = $this->loaded(AdministrativeUnit::query())->findOrFail($id);
        $members = $unit->members()->with(['role', 'administrativeUnit', 'department'])->orderBy('full_name')->get();

        return $this->present($unit) + [
            'members' => $members->map(fn (User $user) => $this->person($user))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(AdministrativeUnit $unit): array
    {
        $manager = $unit->manager;
        $building = $unit->building;

        return [
            'id' => $unit->id,
            'parent_id' => $unit->parent_id,
            'code' => $unit->code,
            'name_ar' => $unit->name_ar,
            'name_en' => $unit->name_en,
            'email' => $unit->email,
            'phone' => $unit->phone,
            'is_active' => (bool) $unit->is_active,
            'manager_user_id' => $unit->manager_user_id,
            'manager' => $manager ? [
                'id' => $manager->id,
                'name' => $manager->full_name,
                'name_en' => $manager->name_en,
                'email' => $manager->email,
                'avatar_url' => $manager->avatar_url,
                'can_sign_in' => $manager->statusEnum()->allowsAccess(),
                'in_unit' => (string) $manager->administrative_unit_id === (string) $unit->id,
            ] : null,
            'building_id' => $unit->building_id,
            'building' => $building ? [
                'id' => $building->id,
                'code' => $building->code,
                'name_ar' => $building->name_ar,
                'name_en' => $building->name_en,
            ] : null,
            'children_count' => (int) ($unit->children_count ?? 0),
            'members_count' => (int) ($unit->members_count ?? 0),
            'created_at' => $unit->created_at?->toIso8601String(),
            'updated_at' => $unit->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function person(User $user): array
    {
        $unit = $user->administrativeUnit;
        $department = $user->department;

        return [
            'id' => $user->id,
            'name' => $user->full_name,
            'name_en' => $user->name_en,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'can_sign_in' => $user->statusEnum()->allowsAccess(),
            'role' => $user->role ? [
                'code' => $user->role->code,
                'name_ar' => $user->role->name_ar,
                'name_en' => $user->role->name_en,
            ] : null,
            'unit' => $unit ? [
                'id' => $unit->id,
                'code' => $unit->code,
                'name_ar' => $unit->name_ar,
                'name_en' => $unit->name_en,
            ] : null,
            'department' => $department ? [
                'id' => $department->id,
                'code' => $department->code,
                'name_ar' => $department->name_ar,
                'name_en' => $department->name_en,
            ] : null,
        ];
    }
}

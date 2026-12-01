<?php

namespace App\Http\Controllers\Api\Identity;

use App\Actions\Identity\AssignRolesAction;
use App\Enums\ScopeType;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The roles one account holds, each with its reach and period.
 */
class UserRoleController extends Controller
{
    public function index(string $id): JsonResponse
    {
        return response()->json(self::describe(User::query()->findOrFail($id)));
    }

    public function update(Request $request, string $id, AssignRolesAction $assign): JsonResponse
    {
        $target = User::query()->findOrFail($id);
        $data = $request->validate([
            'assignments' => 'required|array|min:1|max:20',
            'assignments.*.role_id' => 'required|uuid',
            'assignments.*.scope_type' => ['nullable', Rule::in([ScopeType::Global->value, ScopeType::Faculty->value, ScopeType::Department->value])],
            'assignments.*.scope_id' => 'nullable|uuid',
            'assignments.*.starts_at' => 'nullable|date',
            'assignments.*.ends_at' => 'nullable|date|after:assignments.*.starts_at',
            'primary_role_id' => 'nullable|uuid',
        ]);

        $assign->handle($request->user(), $target, $data['assignments'], $data['primary_role_id'] ?? null, $request);

        return response()->json(self::describe($target->fresh()));
    }

    /** @return array<string, mixed> */
    public static function describe(User $user): array
    {
        $assignments = $user->roleAssignments()
            ->with(['role:id,code,name_ar,name_en,sidebar_color,scope_level,is_active', 'assigner:id,full_name'])
            ->orderBy('created_at')
            ->get();

        $faculties = Faculty::query()
            ->whereIn('id', $assignments->where('scope_type', ScopeType::Faculty->value)->pluck('scope_id')->filter())
            ->get(['id', 'code', 'name_ar', 'name_en'])->keyBy('id');
        $departments = Department::query()
            ->whereIn('id', $assignments->where('scope_type', ScopeType::Department->value)->pluck('scope_id')->filter())
            ->get(['id', 'code', 'name_ar', 'name_en', 'faculty_id'])->keyBy('id');

        return [
            'user_id' => $user->id,
            'primary_role_id' => $user->role_id,
            'assignments' => $assignments->map(function (UserRole $a) use ($user, $faculties, $departments) {
                $scope = match ($a->scope_type) {
                    ScopeType::Faculty->value => $faculties->get($a->scope_id),
                    ScopeType::Department->value => $departments->get($a->scope_id),
                    default => null,
                };

                return [
                    'id' => $a->id,
                    'role_id' => $a->role_id,
                    'role' => $a->role,
                    'scope_type' => $a->scope_type,
                    'scope_id' => $a->scope_id,
                    'scope' => $scope,
                    'starts_at' => $a->starts_at,
                    'ends_at' => $a->ends_at,
                    'in_force' => $a->isCurrent(),
                    'is_primary' => (string) $a->role_id === (string) $user->role_id,
                    'assigned_by' => $a->assigner?->only(['id', 'full_name']),
                    'created_at' => $a->created_at,
                ];
            })->values()->all(),
        ];
    }
}

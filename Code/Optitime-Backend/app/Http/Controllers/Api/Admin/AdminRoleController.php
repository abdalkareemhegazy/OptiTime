<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminRoleController extends Controller
{
    /**
     * Permissions the admin role, and the role of whoever is editing, must keep:
     * without them nobody could open this screen again to undo the change.
     */
    private const MANAGEMENT_CODES = ['roles.view', 'roles.update'];

    private const CODE_RULE = 'regex:/^[a-z][a-z0-9_]*$/';

    private const COLOR_RULE = 'regex:/^#[0-9a-fA-F]{6}$/';

    private const DEFAULT_COLOR = '#6d5efc';

    private const SCOPE_LEVELS = ['global', 'faculty', 'department', 'self'];

    public function index(): JsonResponse
    {
        return response()->json($this->withDetails(Role::query())->orderBy('code')->get());
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->withDetails(Role::query())->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:50', self::CODE_RULE, 'unique:roles,code'],
            'name_ar' => 'required|string|max:120',
            'name_en' => 'required|string|max:120',
            'sidebar_color' => ['nullable', 'string', self::COLOR_RULE],
            'description' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
            'scope_level' => ['sometimes', Rule::in(self::SCOPE_LEVELS)],
            'requires_two_factor' => 'sometimes|boolean',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'uuid|exists:permissions,id',
        ]);
        $permissionIds = array_values(array_unique($data['permission_ids'] ?? []));
        unset($data['permission_ids']);
        $data['sidebar_color'] = $data['sidebar_color'] ?? self::DEFAULT_COLOR;

        $role = DB::transaction(function () use ($data, $permissionIds, $request) {
            $role = Role::query()->create($data + ['is_system' => false, 'is_active' => true]);
            $this->grant($role, $permissionIds, $request);

            return $role;
        });

        AuditLogger::log($request->user(), 'roles.create', Role::class, $role->id, $data + [
            'permissions' => $this->codesFor($permissionIds),
        ], $request);

        return response()->json($this->withDetails(Role::query())->findOrFail($role->id), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $role = Role::query()->with('permissions:id,code')->findOrFail($id);
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'min:2', 'max:50', self::CODE_RULE, 'unique:roles,code,'.$role->id],
            'name_ar' => 'sometimes|string|max:120',
            'name_en' => 'sometimes|string|max:120',
            'sidebar_color' => ['nullable', 'string', self::COLOR_RULE],
            'description' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
            'scope_level' => ['sometimes', Rule::in(self::SCOPE_LEVELS)],
            'requires_two_factor' => 'sometimes|boolean',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'uuid|exists:permissions,id',
        ]);
        $permissionIds = is_array($data['permission_ids'] ?? null) ? array_values(array_unique($data['permission_ids'])) : null;
        unset($data['permission_ids']);
        if (array_key_exists('sidebar_color', $data) && $data['sidebar_color'] === null) {
            unset($data['sidebar_color']);
        }

        // Parts of the app look system roles up by code.
        if ($role->is_system && isset($data['code']) && $data['code'] !== $role->code) {
            throw BusinessRuleException::of('ROL_CODE_LOCKED', 422);
        }
        // How far a system role reaches is part of what it is.
        if ($role->is_system && isset($data['scope_level']) && $data['scope_level'] !== $role->scope_level) {
            throw BusinessRuleException::of('ROL_SCOPE_LOCKED', 422);
        }

        if ($this->isGuarded($role, $request)) {
            if (array_key_exists('is_active', $data) && ! $data['is_active']) {
                throw BusinessRuleException::of('ROL_LOCKOUT', 422);
            }
            if ($permissionIds !== null) {
                $required = Permission::query()->whereIn('code', self::MANAGEMENT_CODES)->pluck('id')->all();
                if (array_diff($required, $permissionIds) !== []) {
                    throw BusinessRuleException::of('ROL_LOCKOUT', 422);
                }
            }
        }

        $before = $role->permissions->pluck('id')->all();
        DB::transaction(function () use ($role, $data, $permissionIds, $before, $request) {
            if ($data !== []) {
                $role->update($data);
            }
            if ($permissionIds !== null) {
                $role->permissions()->detach(array_values(array_diff($before, $permissionIds)));
                $this->grant($role, array_values(array_diff($permissionIds, $before)), $request);
            }
        });

        $audit = $data;
        if ($permissionIds !== null) {
            $audit['permissions_added'] = $this->codesFor(array_diff($permissionIds, $before));
            $audit['permissions_removed'] = $this->codesFor(array_diff($before, $permissionIds));
        }
        AuditLogger::log($request->user(), 'roles.update', Role::class, $role->id, $audit, $request);

        return response()->json($this->withDetails(Role::query())->findOrFail($role->id));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $role = Role::query()->withCount('users')->findOrFail($id);
        if ($role->is_system || $role->code === 'admin') {
            throw BusinessRuleException::of('ROL_SYSTEM', 422);
        }
        // Users must be moved first: as their primary role, or as one of the
        // roles they hold, their accounts reference it.
        $holders = $role->holdersCount();
        if ($holders > 0) {
            throw BusinessRuleException::of('ROL_IN_USE', 422, details: ['users_count' => $holders]);
        }

        DB::transaction(function () use ($role) {
            $role->permissions()->detach();
            $role->delete();
        });
        AuditLogger::log($request->user(), 'roles.delete', Role::class, $id, ['code' => $role->code], $request);

        return response()->json(['deleted' => true]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json(
            Permission::query()->orderBy('code')->get(['id', 'code', 'module', 'action', 'name_ar', 'name_en', 'is_sensitive'])
        );
    }

    private function withDetails(Builder $query): Builder
    {
        return $query
            ->with(['permissions' => fn ($q) => $q->select('permissions.id', 'permissions.code')])
            ->withCount(['users', 'assignments']);
    }

    /**
     * The admin role, and any role the editor holds, may never lose role
     * management: without it nobody could open this screen again to undo.
     */
    private function isGuarded(Role $role, Request $request): bool
    {
        $editor = $request->user();
        if ($role->code === 'admin' || (string) $editor?->role_id === (string) $role->id) {
            return true;
        }

        return (bool) $editor?->roleAssignments()->where('role_id', $role->id)->exists();
    }

    /**
     * @param  array<int, string>  $permissionIds
     */
    private function grant(Role $role, array $permissionIds, Request $request): void
    {
        if ($permissionIds === []) {
            return;
        }
        $grantedBy = $request->user()?->id;
        $role->permissions()->attach(array_fill_keys($permissionIds, ['granted_by' => $grantedBy]));
    }

    /**
     * @param  array<int, string>  $permissionIds
     * @return array<int, string>
     */
    private function codesFor(array $permissionIds): array
    {
        if ($permissionIds === []) {
            return [];
        }

        return Permission::query()->whereIn('id', array_values($permissionIds))->orderBy('code')->pluck('code')->all();
    }
}

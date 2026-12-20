<?php

namespace App\Services\Identity;

use App\Enums\ScopeType;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one account may do, and how far each permission reaches.
 *
 * An account can hold several roles at once, each over the whole institution,
 * one faculty or one department, and each possibly for a limited period. A
 * permission is granted when any assignment in force carries it through a role
 * that is switched on; its reach is the union of the reaches of the
 * assignments that carry it.
 *
 * Worked out once per request and account, and kept on the request rather
 * than on the model: a test that reuses one account object across requests,
 * or a long-lived worker, must never see the grants of an earlier request.
 * Every request asks, so the roles and their hundred or so permissions are
 * read as plain rows; `assignments()` gives them as models to whoever shows
 * them.
 */
final class PermissionResolver
{
    private const ATTRIBUTE = 'identity.permission_resolver.';

    /** @var Collection<int, object> the roles in force and switched on: role_id, code, requires_two_factor, scope_type, scope_id */
    private Collection $roles;

    /** @var array<string, array<int, array{type: string, id: string|null}>> code → reaches */
    private array $reach = [];

    private function __construct(private readonly User $user)
    {
        $this->roles = $this->rolesInForce();

        $codes = self::codesOf($this->roles->pluck('role_id')->unique()->values()->all());
        foreach ($this->roles as $role) {
            $scope = ['type' => (string) $role->scope_type, 'id' => $role->scope_id];
            foreach ($codes[$role->role_id] ?? [] as $code) {
                $this->reach[$code][] = $scope;
            }
        }
    }

    public static function for(User $user): self
    {
        $request = app()->bound('request') ? app('request') : null;
        if ($request === null) {
            return new self($user);
        }

        $key = self::ATTRIBUTE.$user->getKey();
        $cached = $request->attributes->get($key);
        if ($cached instanceof self && $cached->user === $user) {
            return $cached;
        }

        $resolver = new self($user);
        $request->attributes->set($key, $resolver);

        return $resolver;
    }

    public static function forget(User $user): void
    {
        if (app()->bound('request')) {
            app('request')->attributes->remove(self::ATTRIBUTE.$user->getKey());
        }
    }

    public function allows(string $code): bool
    {
        return isset($this->reach[$code]);
    }

    /** @return array<int, string> every permission code held, sorted */
    public function codes(): array
    {
        $codes = array_keys($this->reach);
        sort($codes);

        return $codes;
    }

    /**
     * How far a permission reaches: `['global']` when any assignment carrying
     * it is global, otherwise the faculties and departments it covers.
     *
     * @return array{global: bool, faculties: array<int, string>, departments: array<int, string>}
     */
    public function reachOf(string $code): array
    {
        $global = false;
        $faculties = [];
        $departments = [];

        foreach ($this->reach[$code] ?? [] as $scope) {
            match ($scope['type']) {
                ScopeType::Faculty->value => $faculties[] = (string) $scope['id'],
                ScopeType::Department->value => $departments[] = (string) $scope['id'],
                default => $global = true,
            };
        }

        return [
            'global' => $global,
            'faculties' => array_values(array_unique($faculties)),
            'departments' => array_values(array_unique($departments)),
        ];
    }

    /**
     * Whether a permission reaches a row that belongs to this faculty and/or
     * department. A faculty-wide assignment covers every department in it.
     */
    public function reaches(string $code, ?string $facultyId, ?string $departmentId = null): bool
    {
        if (! $this->allows($code)) {
            return false;
        }

        $reach = $this->reachOf($code);
        if ($reach['global']) {
            return true;
        }

        return ($facultyId !== null && in_array($facultyId, $reach['faculties'], true))
            || ($departmentId !== null && in_array($departmentId, $reach['departments'], true));
    }

    public function hasRole(string $key): bool
    {
        return $this->roles->contains('code', $key);
    }

    public function requiresTwoFactor(): bool
    {
        return $this->roles->contains(fn (object $role) => (bool) $role->requires_two_factor);
    }

    /** @return Collection<int, UserRole> the same roles, each assignment a model with its role */
    public function assignments(): Collection
    {
        $assignments = $this->user->roleAssignments()->current()->with('role')->get();
        if ($assignments->isEmpty() && $this->roles->isNotEmpty()) {
            $primary = new UserRole(['role_id' => $this->user->role_id, 'scope_type' => ScopeType::Global->value]);
            $assignments = collect([$primary->setRelation('role', $this->user->role()->first())]);
        }

        return $assignments->filter(fn (UserRole $a) => $a->role?->is_active)->values();
    }

    /** @return Collection<int, object> */
    private function rolesInForce(): Collection
    {
        $columns = ['role.id as role_id', 'role.code', 'role.requires_two_factor'];
        $now = now();
        $held = DB::table('user_roles as held')
            ->join('roles as role', 'role.id', '=', 'held.role_id')
            ->where('held.user_id', $this->user->getKey())
            ->where('role.is_active', true)
            ->where(fn ($q) => $q->whereNull('held.starts_at')->orWhere('held.starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('held.ends_at')->orWhere('held.ends_at', '>', $now))
            ->get([...$columns, 'held.scope_type', 'held.scope_id']);

        // An account created before role assignments existed, or written
        // straight into the table, still opens in its primary role.
        if ($held->isEmpty() && $this->user->role_id && $this->user->roleAssignments()->doesntExist()) {
            return DB::table('roles as role')->where('role.id', $this->user->role_id)->where('role.is_active', true)->get($columns)
                ->each(function (object $role) {
                    $role->scope_type = ScopeType::Global->value;
                    $role->scope_id = null;
                });
        }

        return $held;
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, list<string>> role id → the codes it carries
     */
    private static function codesOf(array $roleIds): array
    {
        $codes = [];
        if ($roleIds !== []) {
            $rows = DB::table('role_permissions as held')
                ->join('permissions as permission', 'permission.id', '=', 'held.permission_id')
                ->whereIn('held.role_id', $roleIds)
                ->get(['held.role_id', 'permission.code']);
            foreach ($rows as $row) {
                $codes[$row->role_id][] = $row->code;
            }
        }

        return $codes;
    }
}

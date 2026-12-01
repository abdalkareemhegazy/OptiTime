<?php

namespace App\Services\Identity;

use App\Enums\ScopeType;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Collection;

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
 */
final class PermissionResolver
{
    private const ATTRIBUTE = 'identity.permission_resolver.';

    /** @var Collection<int, UserRole> assignments in force whose role is switched on */
    private Collection $assignments;

    /** @var array<string, array<int, array{type: string, id: string|null}>> code → reaches */
    private array $reach = [];

    private function __construct(private readonly User $user)
    {
        $this->assignments = $this->loadAssignments();

        foreach ($this->assignments as $assignment) {
            $scope = ['type' => (string) $assignment->scope_type, 'id' => $assignment->scope_id];
            foreach ($assignment->role->permissions as $permission) {
                $this->reach[$permission->code][] = $scope;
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

    /** @return Collection<int, UserRole> */
    public function assignments(): Collection
    {
        return $this->assignments;
    }

    public function hasRole(string $key): bool
    {
        return $this->assignments->contains(fn (UserRole $a) => $a->role->code === $key);
    }

    public function requiresTwoFactor(): bool
    {
        return $this->assignments->contains(fn (UserRole $a) => (bool) $a->role->requires_two_factor);
    }

    /** @return Collection<int, UserRole> */
    private function loadAssignments(): Collection
    {
        $assignments = $this->user->roleAssignments()
            ->current()
            ->with(['role.permissions:id,code'])
            ->get();

        // An account created before role assignments existed, or written
        // straight into the table, still opens in its primary role.
        if ($assignments->isEmpty() && $this->user->role_id
            && $this->user->roleAssignments()->doesntExist()) {
            $fallback = new UserRole([
                'role_id' => $this->user->role_id,
                'scope_type' => ScopeType::Global->value,
            ]);
            $fallback->setRelation('role', $this->user->role()->with('permissions:id,code')->first());
            $assignments = collect([$fallback]);
        }

        return $assignments
            ->filter(fn (UserRole $a) => $a->role !== null && $a->role->is_active)
            ->values();
    }
}

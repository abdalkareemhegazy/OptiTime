<?php

namespace App\Services\Identity;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Database\ListPage;
use App\Support\Database\WordSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The accounts, a page at a time: found by what is typed, narrowed by kind,
 * state and role, ordered and counted by the database. An institution has
 * thousands of them, and the whole list weighed tens of megabytes.
 */
final class UserDirectory
{
    public const SCOPES = ['all', 'staff', 'instructor', 'student'];

    public const STATES = ['all', 'active', 'inactive', 'suspended', 'locked', 'never'];

    public const SORTS = ['name', 'role', 'lastLogin', 'newest'];

    /** What a list row and a detail carry about the account's roles. */
    public const WITH = [
        'role:id,code,name_ar,name_en,sidebar_color,scope_level,is_active',
        'roleAssignments:id,user_id,role_id,scope_type,scope_id,starts_at,ends_at',
        'roleAssignments.role:id,code,name_ar,name_en,sidebar_color,scope_level,is_active',
    ];

    /** Accounts made, and given their role, on a page of their own. */
    private const PROFILE_ROLES = ['instructor', 'student'];

    private const SEARCHED = [
        'users.full_name', 'users.name_en', 'users.email', 'users.username', 'users.employee_number', 'users.phone',
        'role.name_ar', 'role.name_en',
        'department.name_ar', 'department.name_en', 'faculty.name_ar', 'faculty.name_en',
    ];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return ListPage::rules() + [
            'q' => 'sometimes|nullable|string|max:100',
            'scope' => ['sometimes', Rule::in(self::SCOPES)],
            'status' => ['sometimes', Rule::in(self::STATES)],
            'role' => 'sometimes|nullable|string|max:60',
            'sort' => ['sometimes', Rule::in(self::SORTS)],
        ];
    }

    /**
     * @param  array<string, mixed>  $ask  by the rules above
     * @param  callable(User): array<string, mixed>  $present
     * @return array<string, mixed>
     */
    public static function page(array $ask, callable $present): array
    {
        $scope = $ask['scope'] ?? 'all';
        $query = self::inScope(self::accounts(), $scope);
        self::inState($query, $ask['status'] ?? 'all');
        if (filled($ask['role'] ?? null)) {
            $query->where('role.code', $ask['role']);
        }
        WordSearch::in($query, $ask['q'] ?? null, self::SEARCHED);
        self::inOrder($query, $ask['sort'] ?? 'name');
        $query->select('users.*')->with(self::WITH)->withCount('sectionAssignments');

        return ListPage::of($query, $ask, fn (Collection $users) => $users->map($present)) + [
            'totals' => self::totals(),
            'roles' => self::rolesIn($scope),
        ];
    }

    private static function accounts(): Builder
    {
        return User::query()
            ->leftJoin('roles as role', 'role.id', '=', 'users.role_id')
            ->leftJoin('departments as department', 'department.id', '=', 'users.department_id')
            ->leftJoin('faculties as faculty', 'faculty.id', '=', 'department.faculty_id');
    }

    private static function inScope(Builder $query, string $scope): Builder
    {
        return match ($scope) {
            'staff' => $query->where(fn (Builder $either) => $either->whereNull('role.code')->orWhereNotIn('role.code', self::PROFILE_ROLES)),
            'instructor', 'student' => $query->where('role.code', $scope),
            default => $query,
        };
    }

    private static function inState(Builder $query, string $state): void
    {
        match ($state) {
            'active', 'suspended' => $query->where('users.status', $state),
            'inactive' => $query->where('users.is_active', false),
            'locked' => $query->where(fn (Builder $either) => $either
                ->where('users.status', UserStatus::Locked->value)
                ->orWhere('users.locked_until', '>', now())),
            'never' => $query->whereNull('users.last_login_at'),
            default => null,
        };
    }

    private static function inOrder(Builder $query, string $sort): void
    {
        match ($sort) {
            'role' => $query->orderBy(app()->getLocale() === 'ar' ? 'role.name_ar' : 'role.name_en'),
            'lastLogin' => $query->orderByDesc('users.last_login_at'),
            'newest' => $query->orderByDesc('users.created_at'),
            default => null,
        };
        $query->orderBy('users.full_name')->orderBy('users.id');
    }

    /**
     * The whole directory in figures, whatever is being shown of it.
     *
     * @return array<string, int>
     */
    private static function totals(): array
    {
        $count = fn (string $condition) => "sum(case when {$condition} then 1 else 0 end)";
        $row = self::accounts()->toBase()->selectRaw(implode(', ', [
            'count(*) as everyone',
            $count("role.code = 'instructor'").' as instructors',
            $count("role.code = 'student'").' as students',
            $count("users.status = 'active'").' as active',
            $count('users.last_login_at is null').' as never',
        ]))->first();

        return [
            'all' => (int) $row->everyone,
            'staff' => (int) $row->everyone - (int) $row->instructors - (int) $row->students,
            'instructors' => (int) $row->instructors,
            'students' => (int) $row->students,
            'active' => (int) $row->active,
            'never' => (int) $row->never,
        ];
    }

    /**
     * The roles the accounts of a scope open in, the most held first.
     *
     * @return list<array{code: string, name_ar: string, name_en: string, count: int}>
     */
    private static function rolesIn(string $scope): array
    {
        return self::inScope(self::accounts(), $scope)
            ->toBase()
            ->whereNotNull('role.code')
            ->groupBy('role.code', 'role.name_ar', 'role.name_en')
            ->orderByDesc('held')
            ->orderBy('role.code')
            ->get(['role.code', 'role.name_ar', 'role.name_en', DB::raw('count(*) as held')])
            ->map(fn (object $role) => [
                'code' => (string) $role->code,
                'name_ar' => (string) $role->name_ar,
                'name_en' => (string) $role->name_en,
                'count' => (int) $role->held,
            ])
            ->all();
    }
}

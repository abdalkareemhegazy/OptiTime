<?php

namespace App\Support\Organization;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\AdministrativeUnit;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Staff who could fill a post, found by name, English name or e-mail: the
 * post's own people first (the faculty's or department's, or those working in
 * the unit), then its teachers, each with what they already lead, so the
 * picker can say "already dean of …".
 */
final class LeaderCandidates
{
    /** Enough to find somebody by typing; the list is not a directory. */
    private const LIMIT = 30;

    /**
     * @param  string  $kind  faculty, department or unit
     * @param  list<string>|null  $within  the departments to pick from, or null for anyone
     * @return list<array<string, mixed>>
     */
    public static function find(string $kind, ?string $postId, string $term, ?array $within): array
    {
        [$column, $near] = self::near($kind, $postId);
        $teacher = Role::query()->where('code', 'instructor')->value('id');
        $people = User::query()
            ->with(['role:id,code,name_ar,name_en', 'department:id,code,name_ar,name_en', 'administrativeUnit:id,code,name_ar,name_en'])
            ->where('user_type', UserType::Staff->value)
            // Inactive and suspended accounts cannot lead anything.
            ->whereNotIn('status', [UserStatus::Inactive->value, UserStatus::Suspended->value])
            ->when($within !== null, fn (Builder $query) => $query->whereIn('department_id', $within))
            ->when($term !== '', function (Builder $query) use ($term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner->where('full_name', 'like', $like)
                    ->orWhere('name_en', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->orderByRaw("CASE WHEN {$column} IN (".implode(',', array_fill(0, count($near), '?')).') THEN 0 ELSE 1 END', $near)
            ->orderByRaw('CASE WHEN role_id = ? THEN 0 ELSE 1 END', [$teacher ?? ''])
            ->orderBy('full_name')
            ->limit(self::LIMIT)
            ->get();

        $ids = $people->modelKeys();
        $leads = collect([
            ...Faculty::query()->whereIn('dean_user_id', $ids)->get(['id', 'code', 'name_ar', 'name_en', 'dean_user_id'])
                ->map(fn (Faculty $one) => self::post('faculty', $one, $one->dean_user_id)),
            ...Department::query()->whereIn('head_user_id', $ids)->get(['id', 'code', 'name_ar', 'name_en', 'head_user_id'])
                ->map(fn (Department $one) => self::post('department', $one, $one->head_user_id)),
            ...AdministrativeUnit::query()->whereIn('manager_user_id', $ids)->get(['id', 'code', 'name_ar', 'name_en', 'manager_user_id'])
                ->map(fn (AdministrativeUnit $one) => self::post('unit', $one, $one->manager_user_id)),
        ])->groupBy('holder');

        return $people->map(fn (User $person) => [
            'id' => $person->id,
            'name' => $person->full_name,
            'name_en' => $person->name_en,
            'email' => $person->email,
            'avatar_url' => $person->avatar_url,
            'role' => $person->role?->only(['code', 'name_ar', 'name_en']),
            'department' => $person->department?->only(['id', 'code', 'name_ar', 'name_en']),
            'unit' => $person->administrativeUnit?->only(['id', 'code', 'name_ar', 'name_en']),
            'leads' => ($leads->get($person->id) ?? collect())->map(fn (array $post) => array_diff_key($post, ['holder' => true]))->values()->all(),
        ])->values()->all();
    }

    /**
     * Where the post's own people are: a faculty's departments, the department,
     * or the unit. An empty IN () is not valid SQL; a value no id can equal stands in.
     *
     * @return array{0: string, 1: list<string>}
     */
    private static function near(string $kind, ?string $postId): array
    {
        $ids = match (true) {
            $postId === null => [],
            $kind === 'faculty' => Department::query()->where('faculty_id', $postId)->pluck('id')->map(fn ($id) => (string) $id)->all(),
            default => [$postId],
        };

        return [$kind === 'unit' ? 'administrative_unit_id' : 'department_id', $ids === [] ? [''] : array_values($ids)];
    }

    /** @return array<string, mixed> */
    private static function post(string $kind, Faculty|Department|AdministrativeUnit $post, ?string $holder): array
    {
        return ['kind' => $kind, 'holder' => $holder, ...$post->only(['id', 'code', 'name_ar', 'name_en'])];
    }
}

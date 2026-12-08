<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\Semester;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One search across everything the person is allowed to see.
 *
 * The box in the top bar was there from the beginning and did nothing: it
 * caught the "/" key and swallowed whatever was typed. What a person wants
 * from it is to reach a thing by name — a room, a course, a colleague, a
 * student's number — without first remembering which screen keeps it.
 *
 * Every group is gated by the permission that opens the screen it leads to, so
 * the search can never become a way around the permission system: an
 * instructor searching a student's name finds nothing, because nothing here
 * would let them open that record anyway.
 */
final class GlobalSearch
{
    /** Below this, a search matches half the university and helps nobody. */
    public const MIN_LENGTH = 2;

    /** Per group, so no one kind of thing crowds out the rest. */
    public const PER_GROUP = 5;

    /**
     * The groups in the order they are offered, each with the permission that
     * opens it. The order is the order of a working day: rooms and courses are
     * looked up constantly, semesters hardly ever.
     *
     * @var array<string, string>
     */
    private const GROUPS = [
        'course' => 'courses.view',
        'room' => 'rooms.view',
        'instructor' => 'instructors.view',
        'student' => 'users.view',
        'user' => 'users.view',
        'department' => 'departments.view',
        'faculty' => 'faculties.view',
        'specialization' => 'specializations.view',
        'semester' => 'semesters.view',
    ];

    /**
     * @return array{term: string, groups: list<array{type: string, items: list<array<string, mixed>>, more: bool}>, total: int}
     */
    public static function run(User $user, string $term, string $locale = 'ar'): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return ['term' => $term, 'groups' => [], 'total' => 0];
        }

        $groups = [];
        $total = 0;
        foreach (self::GROUPS as $type => $permission) {
            if (! $user->canPermission($permission)) {
                continue;
            }
            // One row more than is shown, so the group can say there are more
            // without a second count query.
            $found = self::find($type, $term, $locale);
            if ($found->isEmpty()) {
                continue;
            }
            $more = $found->count() > self::PER_GROUP;
            $items = $found->take(self::PER_GROUP)->values()->all();
            $total += count($items);
            $groups[] = ['type' => $type, 'items' => $items, 'more' => $more];
        }

        return ['term' => $term, 'groups' => $groups, 'total' => $total];
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function find(string $type, string $term, string $locale): Collection
    {
        $limit = self::PER_GROUP + 1;

        return match ($type) {
            'course' => Course::query()
                ->with('department')
                ->where(fn (Builder $q) => self::match($q, $term, ['code', 'name_ar', 'name_en']))
                ->orderBy('code')
                ->limit($limit)
                ->get()
                ->map(fn (Course $row) => [
                    'id' => (string) $row->id,
                    'title' => self::name($row, $locale),
                    'subtitle' => self::name($row->department, $locale),
                    'badge' => (string) $row->code,
                ]),

            'room' => Room::query()
                ->with('faculty')
                ->where(fn (Builder $q) => self::match($q, $term, ['name_ar', 'name_en', 'location_ar', 'location_en']))
                ->orderBy('name_ar')
                ->limit($limit)
                ->get()
                ->map(fn (Room $row) => [
                    'id' => (string) $row->id,
                    'title' => self::name($row, $locale),
                    'subtitle' => self::name($row->faculty, $locale),
                    'badge' => (string) $row->type,
                    'meta' => ['capacity' => (int) $row->capacity, 'status' => (string) $row->status],
                ]),

            'instructor' => Instructor::query()
                ->with(['user', 'specialization'])
                ->whereHas('user', fn (Builder $q) => self::match($q, $term, ['full_name', 'email']))
                ->limit($limit)
                ->get()
                ->map(fn (Instructor $row) => [
                    'id' => (string) $row->user_id,
                    'title' => (string) ($row->user?->name ?? ''),
                    'subtitle' => self::name($row->specialization, $locale),
                    'badge' => '',
                    'meta' => ['email' => (string) ($row->user?->email ?? '')],
                ]),

            'student' => Student::query()
                ->with('user')
                ->where(function (Builder $q) use ($term) {
                    self::match($q, $term, ['university_number']);
                    $q->orWhereHas('user', fn (Builder $inner) => self::match($inner, $term, ['full_name', 'email']));
                })
                ->limit($limit)
                ->get()
                ->map(fn (Student $row) => [
                    'id' => (string) $row->user_id,
                    'title' => (string) ($row->user?->name ?? ''),
                    'subtitle' => (string) ($row->user?->email ?? ''),
                    'badge' => (string) $row->university_number,
                    'meta' => ['year_level' => (int) $row->year_level, 'study_status' => (string) $row->study_status],
                ]),

            // Accounts that are neither a teacher nor a student — the staff the
            // other two groups would otherwise hide.
            'user' => User::query()
                ->with('role')
                ->whereNotIn('user_type', ['student', 'instructor'])
                ->where(fn (Builder $q) => self::match($q, $term, ['full_name', 'email']))
                ->orderBy('full_name')
                ->limit($limit)
                ->get()
                ->map(fn (User $row) => [
                    'id' => (string) $row->id,
                    'title' => (string) $row->name,
                    'subtitle' => (string) $row->email,
                    'badge' => self::name($row->role, $locale),
                    'meta' => ['status' => (string) $row->status],
                ]),

            'department' => Department::query()
                ->with('faculty')
                ->where(fn (Builder $q) => self::match($q, $term, ['code', 'name_ar', 'name_en']))
                ->orderBy('name_ar')
                ->limit($limit)
                ->get()
                ->map(fn (Department $row) => [
                    'id' => (string) $row->id,
                    'title' => self::name($row, $locale),
                    'subtitle' => self::name($row->faculty, $locale),
                    'badge' => (string) $row->code,
                ]),

            'faculty' => Faculty::query()
                ->where(fn (Builder $q) => self::match($q, $term, ['code', 'name_ar', 'name_en']))
                ->orderBy('name_ar')
                ->limit($limit)
                ->get()
                ->map(fn (Faculty $row) => [
                    'id' => (string) $row->id,
                    'title' => self::name($row, $locale),
                    'subtitle' => '',
                    'badge' => (string) $row->code,
                ]),

            'specialization' => Specialization::query()
                ->where(fn (Builder $q) => self::match($q, $term, ['code', 'name_ar', 'name_en']))
                ->orderBy('name_ar')
                ->limit($limit)
                ->get()
                ->map(fn (Specialization $row) => [
                    'id' => (string) $row->id,
                    'title' => self::name($row, $locale),
                    'subtitle' => '',
                    'badge' => (string) $row->code,
                ]),

            'semester' => Semester::query()
                ->where(fn (Builder $q) => self::match($q, $term, ['code', 'name', 'academic_year']))
                ->orderByDesc('start_date')
                ->limit($limit)
                ->get()
                ->map(fn (Semester $row) => [
                    'id' => (string) $row->id,
                    'title' => (string) $row->name,
                    'subtitle' => (string) $row->academic_year,
                    'badge' => (string) $row->code,
                    'meta' => ['is_active' => (bool) $row->is_active],
                ]),

            default => collect(),
        };
    }

    /**
     * The character that turns a wildcard back into ordinary text.
     *
     * Not a backslash: MySQL takes one inside a string literal as an escape of
     * its own while SQLite does not, so the same query would mean two
     * different things on the two databases. A tilde is ordinary text to both.
     */
    private const ESCAPE = '~';

    /**
     * Anything that holds the words typed, in any of these columns.
     *
     * Each word has to appear somewhere, so "physics lab" finds the physics lab
     * and not every lab in the university. The wildcards a person types are
     * escaped: a search for "100%" looks for that text, not for everything.
     *
     * @param  list<string>  $columns
     */
    private static function match(Builder $query, string $term, array $columns): Builder
    {
        $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $query->where(function (Builder $outer) use ($words, $columns) {
            foreach ($words as $word) {
                $like = '%'.self::literal($word).'%';
                $outer->where(function (Builder $inner) use ($columns, $like) {
                    $grammar = $inner->getQuery()->getGrammar();
                    foreach ($columns as $column) {
                        $inner->orWhereRaw(
                            $grammar->wrap($column)." like ? escape '".self::ESCAPE."'",
                            [$like]
                        );
                    }
                });
            }
        });
    }

    /** What a person typed, as text rather than as a pattern. */
    private static function literal(string $word): string
    {
        return str_replace(
            [self::ESCAPE, '%', '_'],
            [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'],
            $word
        );
    }

    /** A thing's name in the reader's language, falling back to the other. */
    private static function name(mixed $row, string $locale): string
    {
        if ($row === null) {
            return '';
        }
        $ar = trim((string) ($row->name_ar ?? ''));
        $en = trim((string) ($row->name_en ?? ''));
        if ($ar === '' && $en === '') {
            return trim((string) ($row->name ?? ''));
        }

        return $locale === 'en' ? ($en !== '' ? $en : $ar) : ($ar !== '' ? $ar : $en);
    }
}

<?php

namespace App\Support\Identity;

use App\Models\Student;
use App\Models\User;
use App\Services\System\NumberSequenceService;
use Closure;

/**
 * Employee numbers: what a staff account — a teacher or any other employee —
 * signs in with besides its e-mail, the way a student signs in with a
 * university number.
 *
 * A new staff account is given the next number of the `employee` sequence
 * ("EMP-000123"), which never restarts. A number may also be given by hand
 * (one an institution already uses); it is kept in capitals and must not read
 * the same as anybody's username or university number, since all three are
 * typed into the same box at sign-in.
 */
final class EmployeeNumbers
{
    /** Letters, digits and dashes, starting with a letter or digit. */
    public const PATTERN = '/^[A-Z0-9][A-Z0-9-]*$/';

    public const MAX = 20;

    public static function normalize(?string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $value));
    }

    /** The next number, skipping any that somebody already signs in with. */
    public static function next(): string
    {
        $sequence = app(NumberSequenceService::class);
        do {
            $number = $sequence->next('employee', 'all');
        } while (! self::isFree($number, null));

        return $number;
    }

    /**
     * Whether nobody else signs in with this: no other employee number,
     * username or university number reads the same, whatever the case.
     */
    public static function isFree(string $number, ?string $ignoreUserId): bool
    {
        $upper = strtoupper($number);
        $taken = User::query()
            ->where(fn ($query) => $query->whereRaw('UPPER(employee_number) = ?', [$upper])
                ->orWhereRaw('UPPER(username) = ?', [$upper]))
            ->when($ignoreUserId, fn ($query) => $query->whereKeyNot($ignoreUserId))
            ->exists();

        return ! $taken && ! Student::query()->whereRaw('UPPER(university_number) = ?', [$upper])
            ->when($ignoreUserId, fn ($query) => $query->where('user_id', '!=', $ignoreUserId))
            ->exists();
    }

    /**
     * The validation rules for a number typed by hand, on the account whose
     * id is given (none while creating).
     *
     * @return list<mixed>
     */
    public static function rules(?string $userId): array
    {
        return [
            'string', 'min:3', 'max:'.self::MAX, 'regex:'.self::PATTERN,
            function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                if (! self::isFree(self::normalize((string) $value), $userId)) {
                    $fail('The :attribute is already what somebody signs in with.');
                }
            },
        ];
    }

    /**
     * The rule for a username: it must not read like anybody's employee
     * number, whatever the case, since both are typed into one box.
     */
    public static function notAnEmployeeNumber(?string $userId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
            $clash = User::query()->whereRaw('UPPER(employee_number) = ?', [strtoupper((string) $value)])
                ->when($userId, fn ($query) => $query->whereKeyNot($userId))
                ->exists();
            if ($clash) {
                $fail('The :attribute reads like an employee number somebody has.');
            }
        };
    }
}

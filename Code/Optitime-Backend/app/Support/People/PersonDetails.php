<?php

namespace App\Support\People;

use App\Models\Employee;
use App\Models\User;
use App\Support\Countries;
use App\Support\Students\StudentDetails;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A person's own record beyond their account: a teacher's now, and any
 * member of the staff's. Who they are, how they are reached (the first
 * telephone is the account's), where home is, whom to call in an emergency,
 * and when they joined. It follows a student's record (StudentDetails): the
 * same kinds of document, kept the same way, the same telephone numbers, the
 * same relations.
 *
 * It is kept in the ERD's `employees` (App\Models\Employee), under the ERD's
 * names; the screens keep the names they always had, and this class carries
 * one to the other (STORED).
 *
 * Everything is optional, and the screens say what is still missing. Each
 * refusal is a word the screen translates.
 */
final class PersonDetails
{
    public const FIELDS = [
        'father_name', 'mother_name',
        'gender', 'date_of_birth', 'place_of_birth', 'nationality',
        'second_phone', 'personal_email',
        'address_country', 'address_city', 'address_line',
        'emergency_name', 'emergency_relation', 'emergency_phone',
        'joined_on',
    ];

    /**
     * Where a field the screens name otherwise is kept on `employees`: a
     * column, or a column and the part of it (`address.city`). The others
     * are kept under their own names.
     */
    public const STORED = [
        'date_of_birth' => 'birth_date',
        'joined_on' => 'hire_date',
        'address_country' => 'address.country',
        'address_city' => 'address.city',
        'address_line' => 'address.line',
        'emergency_name' => 'emergency_contact.name',
        'emergency_relation' => 'emergency_contact.relation',
        'emergency_phone' => 'emergency_contact.phone',
    ];

    public const COUNTRY_FIELDS = ['nationality', 'address_country'];

    /** What a record needs before it counts as complete (the phone is the account's). */
    public const ESSENTIAL = ['phone', 'gender', 'date_of_birth', 'nationality', 'address_city', 'emergency_phone'];

    /** How old a member of the staff can be on the day they are recorded. */
    public const MIN_AGE = 16;

    public const MAX_AGE = 100;

    /**
     * Input as it arrives, tidied: text trimmed, empty text as nothing, country
     * codes in capitals, Arabic-Indic digits made Western, an e-mail in small
     * letters, and a document number without its spaces, dashes and dots.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function tidy(array $input): array
    {
        foreach ([...self::FIELDS, 'phone', 'id_document_type', 'id_document_number'] as $field) {
            if (! array_key_exists($field, $input) || ! is_string($input[$field])) {
                continue;
            }
            $value = trim(StudentDetails::westernDigits($input[$field]));
            if (in_array($field, self::COUNTRY_FIELDS, true)) {
                $value = strtoupper($value);
            }
            if ($field === 'personal_email') {
                $value = mb_strtolower($value);
            }
            if ($field === 'id_document_number') {
                $value = StudentDetails::normalNumber($value);
            }
            $input[$field] = $value === '' ? null : $value;
        }

        return $input;
    }

    /**
     * The rules of each field on its own, every one optional.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $country = ['sometimes', 'nullable', 'string', Rule::in(Countries::CODES)];
        $phone = ['sometimes', 'nullable', 'string', 'regex:'.StudentDetails::PHONE];
        $day = ['sometimes', 'nullable', 'date_format:Y-m-d'];

        return [
            'phone' => $phone,
            'father_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'mother_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'gender' => ['sometimes', 'nullable', Rule::in(StudentDetails::GENDERS)],
            'date_of_birth' => $day,
            'place_of_birth' => ['sometimes', 'nullable', 'string', 'max:120'],
            'nationality' => $country,
            'id_document_type' => ['sometimes', 'nullable', Rule::in(StudentDetails::ID_TYPES)],
            'id_document_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'id_document_clear' => ['sometimes', 'boolean'],
            'second_phone' => $phone,
            'personal_email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'address_country' => $country,
            'address_city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:190'],
            'emergency_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'emergency_relation' => ['sometimes', 'nullable', Rule::in(StudentDetails::GUARDIAN_RELATIONS)],
            'emergency_phone' => $phone,
            'joined_on' => $day,
        ];
    }

    /**
     * What the rules of one field cannot see: the birth date against today,
     * the day they joined against it, and the document against its kind and
     * every other person's.
     *
     * @param  array<string, mixed>  $data  tidied and validated
     * @return array<string, string> field => the reason
     */
    public static function problems(array $data, ?Employee $record = null): array
    {
        $problems = [];
        $given = fn (string $field): bool => array_key_exists($field, $data);
        $value = fn (string $field): mixed => $given($field) ? $data[$field] : self::value($record, $field);
        $today = Carbon::today();

        $birth = self::date($value('date_of_birth'));
        if ($given('date_of_birth') && $birth !== null) {
            $age = StudentDetails::ageOn($birth, $today);
            $problems += match (true) {
                $birth->isAfter($today) => ['date_of_birth' => 'future'],
                $age < self::MIN_AGE => ['date_of_birth' => 'too_young'],
                $age > self::MAX_AGE => ['date_of_birth' => 'too_old'],
                default => [],
            };
        }

        $joined = self::date($value('joined_on'));
        if (($given('joined_on') || $given('date_of_birth')) && $joined !== null) {
            if ($joined->isAfter($today)) {
                $problems['joined_on'] = 'future';
            } elseif ($birth !== null && StudentDetails::ageOn($birth, $joined) < self::MIN_AGE) {
                $problems['joined_on'] = 'before_age';
            }
        }

        if (empty($data['id_document_clear'])) {
            $number = $data['id_document_number'] ?? null;
            $type = $given('id_document_type') ? $data['id_document_type'] : $record?->id_document_type;
            // A new kind for the number already kept is checked as if typed again.
            if ($number === null && $given('id_document_type') && $type !== null) {
                $number = self::documentNumber($record);
            }
            if ($number !== null) {
                if ($type === null) {
                    $problems['id_document_type'] = 'required';
                } elseif (! preg_match(StudentDetails::ID_FORMATS[$type] ?? '/^$/', (string) $number)) {
                    $problems['id_document_number'] = 'format';
                } elseif (Employee::query()
                    ->where('national_id_hash', StudentDetails::documentHash($type, (string) $number))
                    ->when($record?->exists, fn ($query) => $query->whereKeyNot($record->getKey()))
                    ->exists()) {
                    $problems['id_document_number'] = 'taken';
                }
            } elseif ($given('id_document_type') && $type !== null) {
                $problems['id_document_number'] = 'required';
            }
        }

        return $problems;
    }

    /**
     * Writes what was given onto the record, without saving; the telephone is
     * the account's, and written there.
     *
     * @param  array<string, mixed>  $data  tidied, validated and checked
     */
    public static function fill(Employee $record, array $data): void
    {
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                self::put($record, $field, $data[$field]);
            }
        }

        if (! empty($data['id_document_clear'])) {
            $record->forceFill(['id_document_type' => null, 'national_id_encrypted' => null, 'national_id_hash' => null]);

            return;
        }
        $number = $data['id_document_number'] ?? null;
        $type = array_key_exists('id_document_type', $data) ? $data['id_document_type'] : $record->id_document_type;
        if ($number === null && array_key_exists('id_document_type', $data)) {
            // The kind changed and the number stays.
            $number = self::documentNumber($record);
        }
        if ($number !== null && $type !== null) {
            $record->forceFill([
                'id_document_type' => $type,
                'national_id_encrypted' => $number,
                'national_id_hash' => StudentDetails::documentHash($type, $number),
            ]);
        }
    }

    /**
     * A record as the seed writes it straight into `employees`: the fields by
     * the screens' names, the number already encrypted and its hash.
     *
     * @param  array<string, mixed>  $fields  by the screens' names, with id_document_type,
     *                                        id_document_number (encrypted) and id_document_hash
     * @return array<string, mixed> by the columns' names
     */
    public static function columns(array $fields): array
    {
        $columns = [];
        $parts = [];
        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $fields)) {
                continue;
            }
            $stored = self::STORED[$field] ?? $field;
            if (! str_contains($stored, '.')) {
                $columns[$stored] = $fields[$field];

                continue;
            }
            [$column, $part] = explode('.', $stored, 2);
            $parts[$column] ??= [];
            if ($fields[$field] !== null && $fields[$field] !== '') {
                $parts[$column][$part] = $fields[$field];
            }
        }
        foreach ($parts as $column => $given) {
            $columns[$column] = $given === [] ? null : json_encode($given, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $columns + [
            'id_document_type' => $fields['id_document_type'] ?? null,
            'national_id_encrypted' => $fields['id_document_number'] ?? null,
            'national_id_hash' => $fields['id_document_hash'] ?? null,
        ];
    }

    /**
     * The record as the screens show it: the document as its kind and last
     * four characters, and what is still missing.
     *
     * @return array<string, mixed>
     */
    public static function present(User $user): array
    {
        $record = $user->details;
        $document = null;
        if ($record?->id_document_type !== null) {
            $number = self::documentNumber($record);
            $document = [
                'type' => $record->id_document_type,
                'last4' => $number !== null ? mb_substr($number, -4) : null,
                // A number saved under another application key cannot be read back.
                'readable' => $number !== null,
            ];
        }

        $fields = array_combine(self::FIELDS, array_map(fn (string $field) => self::value($record, $field), self::FIELDS));
        foreach (['date_of_birth', 'joined_on'] as $field) {
            $fields[$field] = $fields[$field]?->format('Y-m-d');
        }

        return ['user_id' => $user->id, 'phone' => $user->phone] + $fields + [
            'id_document' => $document,
            'missing' => self::missing($user),
        ];
    }

    /** @return list<string> the essential fields still empty */
    public static function missing(User $user): array
    {
        return self::missingOf(fn (string $field) => $field === 'phone' ? $user->phone : self::value($user->details, $field));
    }

    /**
     * The essential fields still empty of many people at once, by user.
     *
     * @param  list<string>  $userIds
     * @return array<string, list<string>>
     */
    public static function missingOfMany(array $userIds): array
    {
        $read = array_map(function (string $field) {
            $stored = self::STORED[$field] ?? $field;

            return 'own.'.str_replace('.', '->', $stored).' as '.$field;
        }, array_values(array_diff(self::ESSENTIAL, ['phone'])));

        $found = [];
        foreach (array_chunk($userIds, 1000) as $chunk) {
            DB::table('users')->leftJoin('employees as own', 'own.user_id', '=', 'users.id')
                ->whereIn('users.id', $chunk)
                ->get(['users.id', 'users.phone', ...$read])
                ->each(function (object $row) use (&$found) {
                    $found[(string) $row->id] = self::missingOf(fn (string $field) => $row->{$field} ?? null);
                });
        }

        return $found;
    }

    /** One field of a record, by the screens' name. */
    public static function value(?Employee $record, string $field): mixed
    {
        if ($record === null) {
            return null;
        }
        $stored = self::STORED[$field] ?? $field;
        if (! str_contains($stored, '.')) {
            return $record->getAttribute($stored);
        }
        [$column, $part] = explode('.', $stored, 2);

        return ((array) ($record->getAttribute($column) ?? []))[$part] ?? null;
    }

    /** Writes one field, by the screens' name; a part left empty is left out of its column. */
    private static function put(Employee $record, string $field, mixed $value): void
    {
        $stored = self::STORED[$field] ?? $field;
        if (! str_contains($stored, '.')) {
            $record->setAttribute($stored, $value);

            return;
        }
        [$column, $part] = explode('.', $stored, 2);
        $parts = (array) ($record->getAttribute($column) ?? []);
        if ($value === null || $value === '') {
            unset($parts[$part]);
        } else {
            $parts[$part] = $value;
        }
        $record->setAttribute($column, $parts === [] ? null : $parts);
    }

    /** @return list<string> */
    private static function missingOf(callable $valueOf): array
    {
        return array_values(array_filter(self::ESSENTIAL, fn (string $field) => in_array($valueOf($field), [null, ''], true)));
    }

    /** The kept number, or null when there is none or it cannot be decrypted. */
    private static function documentNumber(?Employee $record): ?string
    {
        if ($record === null || ! array_key_exists('national_id_encrypted', $record->getAttributes())) {
            return null;
        }
        try {
            $number = $record->national_id_encrypted;
        } catch (DecryptException) {
            return null;
        }

        return $number === null || $number === '' ? null : (string) $number;
    }

    private static function date(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy()->startOfDay();
        }
        if (! is_string($value) || $value === '') {
            return null;
        }
        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date ?: null;
    }
}

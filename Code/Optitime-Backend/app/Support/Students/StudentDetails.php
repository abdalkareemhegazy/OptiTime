<?php

namespace App\Support\Students;

use App\Models\Student;
use App\Services\System\SettingsService;
use App\Support\Countries;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A student's own record beyond their account (Phase 7, brought forward):
 * who they are, where home is, whom to call, and the certificate they were
 * admitted on. These are the plan's `students` (gender, birth date,
 * nationality, address, guardian) and its applicant's `high_school`.
 *
 * Everything here is optional: a student is enrolled without it and completed
 * later, and the screens say what is still missing. The rules live in one
 * place so the students screen and the import refuse the same things for the
 * same reasons, each reason a word the screen translates.
 *
 * The identity document's number is personal data the proposal asks to keep
 * encrypted. It is stored with the application key (the `encrypted` cast)
 * beside a keyed hash, so two students cannot share one document while the
 * number stays unreadable in the database, its backups and the audit trail.
 * It leaves the server as its last four characters only.
 */
final class StudentDetails
{
    public const GENDERS = ['male', 'female'];

    public const RESIDENCIES = ['local', 'international'];

    public const ID_TYPES = ['national_id', 'passport'];

    public const GUARDIAN_RELATIONS = ['father', 'mother', 'brother', 'sister', 'spouse', 'relative', 'other'];

    /**
     * The certificate a student was admitted on: a branch of the secondary
     * certificate, a foreign one, or a qualification for those reading for a
     * higher degree.
     */
    public const CERTIFICATE_TYPES = [
        'secondary_scientific', 'secondary_literary', 'secondary_vocational', 'secondary_religious',
        'secondary_foreign', 'diploma', 'bachelor', 'master', 'other',
    ];

    /** How old a student can be on the day they are recorded. */
    public const MIN_AGE = 10;

    public const MAX_AGE = 100;

    public const FIRST_CERTIFICATE_YEAR = 1950;

    /** Nobody holds a certificate before this age. */
    public const CERTIFICATE_MIN_AGE = 10;

    public const MAX_SCORE = 10000;

    /** A telephone number as people write it: digits, spaces, dashes, brackets, a leading plus. */
    public const PHONE = '/^\+?[0-9][0-9 ()\-]{5,19}$/';

    /** What a document number may hold once spaces and dashes are taken out, by its kind (a person's too). */
    public const ID_FORMATS = [
        'national_id' => '/^[0-9]{5,20}$/',
        'passport' => '/^[A-Z0-9]{5,20}$/',
    ];

    /** The fields written as they are given (the document has its own three columns). */
    public const FIELDS = [
        'gender', 'date_of_birth', 'place_of_birth', 'nationality', 'residency',
        'address_country', 'address_city', 'address_line',
        'guardian_name', 'guardian_relation', 'guardian_phone',
        'certificate_type', 'certificate_year', 'certificate_score', 'certificate_score_max',
        'certificate_country', 'certificate_institution',
    ];

    public const COUNTRY_FIELDS = ['nationality', 'address_country', 'certificate_country'];

    /** What a record needs before it counts as complete (the phone is the account's). */
    public const ESSENTIAL = [
        'gender', 'date_of_birth', 'nationality', 'residency', 'phone',
        'address_city', 'guardian_phone', 'certificate_type', 'certificate_year',
    ];

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** The country the institution is in, which "local" means. */
    public static function homeCountry(): string
    {
        $code = strtoupper((string) SettingsService::value('app.institution_country'));

        return Countries::valid($code) ? $code : 'SY';
    }

    /**
     * Input as it arrives, tidied: text trimmed, empty text as nothing, country
     * codes in capitals, Arabic-Indic digits made Western, and a document
     * number without its spaces, dashes and dots.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function tidy(array $input): array
    {
        foreach ([...self::FIELDS, 'id_document_type', 'id_document_number'] as $field) {
            if (! array_key_exists($field, $input) || ! is_string($input[$field])) {
                continue;
            }
            $value = trim(self::westernDigits($input[$field]));
            if (in_array($field, self::COUNTRY_FIELDS, true)) {
                $value = strtoupper($value);
            }
            if ($field === 'id_document_number') {
                $value = self::normalNumber($value);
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

        return [
            'gender' => ['sometimes', 'nullable', Rule::in(self::GENDERS)],
            'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'place_of_birth' => ['sometimes', 'nullable', 'string', 'max:120'],
            'nationality' => $country,
            'residency' => ['sometimes', 'nullable', Rule::in(self::RESIDENCIES)],
            'id_document_type' => ['sometimes', 'nullable', Rule::in(self::ID_TYPES)],
            'id_document_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'id_document_clear' => ['sometimes', 'boolean'],
            'address_country' => $country,
            'address_city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:190'],
            'guardian_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'guardian_relation' => ['sometimes', 'nullable', Rule::in(self::GUARDIAN_RELATIONS)],
            'guardian_phone' => ['sometimes', 'nullable', 'string', 'regex:'.self::PHONE],
            'certificate_type' => ['sometimes', 'nullable', Rule::in(self::CERTIFICATE_TYPES)],
            'certificate_year' => ['sometimes', 'nullable', 'integer', 'min:'.self::FIRST_CERTIFICATE_YEAR, 'max:'.Carbon::today()->year],
            'certificate_score' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:'.self::MAX_SCORE],
            'certificate_score_max' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:'.self::MAX_SCORE],
            'certificate_country' => $country,
            'certificate_institution' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    /**
     * What the rules of one field cannot see: the birth date against today and
     * the certificate, the score against its scale, and the document against
     * its kind and every other student's.
     *
     * @param  array<string, mixed>  $data  tidied and validated
     * @param  (callable(string): bool)|null  $taken  whether a document hash already belongs to someone else
     * @return array<string, string> field => the reason, a word the screen translates
     */
    public static function problems(array $data, ?Student $student = null, ?callable $taken = null): array
    {
        $problems = [];
        $given = fn (string $field): bool => array_key_exists($field, $data);
        $value = fn (string $field): mixed => $given($field) ? $data[$field] : $student?->getAttribute($field);

        $birth = self::date($value('date_of_birth'));
        if ($given('date_of_birth') && $birth !== null) {
            $age = self::ageOn($birth, Carbon::today());
            if ($birth->isAfter(Carbon::today())) {
                $problems['date_of_birth'] = 'future';
            } elseif ($age < self::MIN_AGE) {
                $problems['date_of_birth'] = 'too_young';
            } elseif ($age > self::MAX_AGE) {
                $problems['date_of_birth'] = 'too_old';
            }
        }

        $year = $value('certificate_year');
        if ($year !== null && $birth !== null && ($given('certificate_year') || $given('date_of_birth'))
            && (int) $year < $birth->year + self::CERTIFICATE_MIN_AGE) {
            $problems['certificate_year'] = 'before_birth';
        }

        if ($given('certificate_score') || $given('certificate_score_max')) {
            $score = $value('certificate_score');
            $max = $value('certificate_score_max');
            if ($score !== null && $max === null) {
                $problems['certificate_score_max'] = 'required';
            } elseif ($score !== null && (float) $score > (float) $max) {
                $problems['certificate_score'] = 'over_max';
            }
        }

        if (empty($data['id_document_clear'])) {
            $number = $data['id_document_number'] ?? null;
            $type = $value('id_document_type');
            // A new kind for the number already kept is checked as if typed again.
            if ($number === null && $given('id_document_type') && $type !== null) {
                $number = self::documentNumber($student);
            }
            if ($number !== null) {
                if ($type === null) {
                    $problems['id_document_type'] = 'required';
                } elseif (! preg_match(self::ID_FORMATS[$type] ?? '/^$/', (string) $number)) {
                    $problems['id_document_number'] = 'format';
                } else {
                    $hash = self::documentHash($type, (string) $number);
                    $belongs = $taken ?? fn (string $h): bool => Student::query()
                        ->where('id_document_hash', $h)
                        ->when($student, fn ($query) => $query->whereKeyNot($student->getKey()))
                        ->exists();
                    if ($belongs($hash)) {
                        $problems['id_document_number'] = 'taken';
                    }
                }
            } elseif ($given('id_document_type') && $type !== null) {
                $problems['id_document_number'] = 'required';
            }
        }

        return $problems;
    }

    /**
     * Writes what was given onto the student, without saving.
     *
     * @param  array<string, mixed>  $data  tidied, validated and checked
     */
    public static function fill(Student $student, array $data): void
    {
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $student->setAttribute($field, $data[$field]);
            }
        }

        if (! empty($data['id_document_clear'])) {
            $student->forceFill(['id_document_type' => null, 'id_document_number' => null, 'id_document_hash' => null]);

            return;
        }

        $number = $data['id_document_number'] ?? null;
        $type = array_key_exists('id_document_type', $data) ? $data['id_document_type'] : $student->id_document_type;
        if ($number === null && array_key_exists('id_document_type', $data)) {
            // The kind changed and the number stays.
            $number = self::documentNumber($student);
        }
        if ($number !== null && $type !== null) {
            $student->forceFill([
                'id_document_type' => $type,
                'id_document_number' => $number,
                'id_document_hash' => self::documentHash($type, $number),
            ]);
        }
    }

    /**
     * The record as the students screen shows it: the list gets what it
     * filters and marks by; one student's panel gets everything, the document
     * as its kind and last four characters.
     *
     * @return array<string, mixed>
     */
    public static function present(Student $student, bool $full): array
    {
        $summary = [
            'gender' => $student->gender,
            'residency' => $student->residency,
            'nationality' => $student->nationality,
            'certificate_type' => $student->certificate_type,
            'missing' => self::missing($student),
        ];
        if (! $full) {
            return $summary;
        }

        $document = null;
        if ($student->id_document_type !== null) {
            $number = self::documentNumber($student);
            $document = [
                'type' => $student->id_document_type,
                'last4' => $number !== null ? mb_substr($number, -4) : null,
                // A number saved under another application key cannot be read back.
                'readable' => $number !== null,
            ];
        }

        return $summary + [
            'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
            'place_of_birth' => $student->place_of_birth,
            'id_document' => $document,
            'address_country' => $student->address_country,
            'address_city' => $student->address_city,
            'address_line' => $student->address_line,
            'guardian_name' => $student->guardian_name,
            'guardian_relation' => $student->guardian_relation,
            'guardian_phone' => $student->guardian_phone,
            'certificate_year' => $student->certificate_year,
            'certificate_score' => $student->certificate_score === null ? null : (float) $student->certificate_score,
            'certificate_score_max' => $student->certificate_score_max === null ? null : (float) $student->certificate_score_max,
            'certificate_country' => $student->certificate_country,
            'certificate_institution' => $student->certificate_institution,
        ];
    }

    /** @return list<string> the essential fields still empty */
    public static function missing(Student $student): array
    {
        $missing = [];
        foreach (self::ESSENTIAL as $field) {
            $value = $field === 'phone' ? $student->user?->phone : $student->getAttribute($field);
            if ($value === null || $value === '') {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /** "MM-DD" of the student's birthday, for the greeting on the day; null when it is not known. */
    public static function birthday(?Student $student): ?string
    {
        if ($student === null || ! array_key_exists('date_of_birth', $student->getAttributes())) {
            return null;
        }

        return $student->date_of_birth?->format('m-d');
    }

    /** A keyed hash of the document: the same document gives the same hash, and the hash gives nothing back. */
    public static function documentHash(string $type, string $number): string
    {
        return hash_hmac('sha256', $type.':'.self::normalNumber($number), (string) config('app.key'));
    }

    /** The kept number, or null when there is none or it cannot be decrypted. */
    public static function documentNumber(?Student $student): ?string
    {
        if ($student === null || ! array_key_exists('id_document_number', $student->getAttributes())) {
            return null;
        }
        try {
            $number = $student->id_document_number;
        } catch (DecryptException) {
            return null;
        }

        return $number === null || $number === '' ? null : (string) $number;
    }

    public static function ageOn(Carbon $birth, Carbon $day): int
    {
        $age = $day->year - $birth->year;
        if ($day->month < $birth->month || ($day->month === $birth->month && $day->day < $birth->day)) {
            $age--;
        }

        return $age;
    }

    public static function westernDigits(string $text): string
    {
        return strtr($text, self::DIGITS);
    }

    public static function normalNumber(string $number): string
    {
        return strtoupper((string) preg_replace('/[\s\-.\/]+/u', '', self::westernDigits($number)));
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

<?php

namespace App\Services\System\Imports;

use App\Models\Department;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Identity\PasswordPolicy;
use App\Support\Countries;
use App\Support\Organization\ProgramPlacement;
use App\Support\Students\StudentDetails;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Students and their accounts, as the students screen creates them
 * (AdminStudentController). Every imported account must choose its own
 * password at its first sign-in.
 *
 * The student's own record (StudentDetails) comes in the same row, once the
 * database has it: a blank cell leaves what is already there, and the
 * identity document's number never appears in a problem report.
 */
final class StudentImporter extends Importer
{
    public const STUDY_STATUSES = ['regular', 'suspended', 'graduated'];

    /** Why a programme could not be used (ProgramPlacement) => the row's error. */
    private const PLACEMENT_ERRORS = [
        'not_found' => 'not_found',
        'other_department' => 'program_other_department',
        'closed' => 'program_closed',
        'choose' => 'program_choose',
    ];

    private const STATUS_ALIASES = [
        'منتظم' => 'regular',
        'موقوف' => 'suspended',
        'متوقف' => 'suspended',
        'متخرج' => 'graduated',
        'خريج' => 'graduated',
    ];

    /** What people write in the record's cells, for its fixed lists. */
    private const GENDER_ALIASES = ['ذكر' => 'male', 'أنثى' => 'female', 'm' => 'male', 'f' => 'female'];

    private const RESIDENCY_ALIASES = ['محلي' => 'local', 'دولي' => 'international', 'وافد' => 'international', 'أجنبي' => 'international'];

    private const DOCUMENT_ALIASES = [
        'هوية' => 'national_id', 'بطاقة شخصية' => 'national_id', 'رقم وطني' => 'national_id', 'وطني' => 'national_id',
        'national id' => 'national_id', 'id card' => 'national_id', 'جواز' => 'passport', 'جواز سفر' => 'passport',
    ];

    private const RELATION_ALIASES = [
        'أب' => 'father', 'الأب' => 'father', 'والد' => 'father', 'أم' => 'mother', 'الأم' => 'mother', 'والدة' => 'mother',
        'أخ' => 'brother', 'أخت' => 'sister', 'زوج' => 'spouse', 'زوجة' => 'spouse', 'قريب' => 'relative', 'قريبة' => 'relative',
        'آخر' => 'other', 'أخرى' => 'other',
    ];

    private const CERTIFICATE_ALIASES = [
        'علمي' => 'secondary_scientific', 'ثانوية علمية' => 'secondary_scientific', 'الفرع العلمي' => 'secondary_scientific', 'scientific' => 'secondary_scientific',
        'أدبي' => 'secondary_literary', 'ثانوية أدبية' => 'secondary_literary', 'الفرع الأدبي' => 'secondary_literary', 'literary' => 'secondary_literary',
        'مهني' => 'secondary_vocational', 'ثانوية مهنية' => 'secondary_vocational', 'صناعي' => 'secondary_vocational', 'تجاري' => 'secondary_vocational', 'vocational' => 'secondary_vocational',
        'شرعي' => 'secondary_religious', 'ثانوية شرعية' => 'secondary_religious', 'religious' => 'secondary_religious',
        'أجنبية' => 'secondary_foreign', 'ثانوية أجنبية' => 'secondary_foreign', 'معادلة' => 'secondary_foreign', 'foreign' => 'secondary_foreign',
        'دبلوم' => 'diploma', 'معهد' => 'diploma', 'معهد متوسط' => 'diploma',
        'بكالوريوس' => 'bachelor', 'إجازة' => 'bachelor', 'إجازة جامعية' => 'bachelor', 'ماجستير' => 'master', 'أخرى' => 'other',
    ];

    public function type(): string
    {
        return 'students';
    }

    public function permission(): string
    {
        return 'users.create';
    }

    public function fields(): array
    {
        return [
            'university_number' => ['synonyms' => ['student number', 'student id', 'id', 'الرقم الجامعي', 'رقم الطالب'], 'example' => '20261234'],
            'full_name' => ['required' => true, 'synonyms' => ['name', 'name ar', 'arabic name', 'الاسم', 'الاسم الكامل', 'اسم الطالب'], 'example' => 'سارة أحمد'],
            'name_en' => ['synonyms' => ['english name', 'name en', 'الاسم بالانجليزية'], 'example' => 'Sara Ahmad'],
            'email' => ['required' => true, 'synonyms' => ['e-mail', 'mail', 'البريد', 'البريد الالكتروني'], 'example' => 'sara@example.edu'],
            'phone' => ['synonyms' => ['mobile', 'phone number', 'الهاتف', 'الجوال', 'رقم الهاتف'], 'example' => '0790000000'],
            'department_code' => ['synonyms' => ['department', 'dept', 'القسم', 'رمز القسم'], 'example' => 'SE'],
            'program_code' => ['synonyms' => ['program', 'programme', 'program code', 'degree', 'البرنامج', 'رمز البرنامج', 'البرنامج الدراسي'], 'example' => 'BSC-SE'],
            'year_level' => ['synonyms' => ['year', 'level', 'السنة', 'المستوى', 'السنة الدراسية'], 'example' => '1'],
            'completed_hours' => ['synonyms' => ['hours', 'credit hours', 'الساعات', 'الساعات المنجزة'], 'example' => '0'],
            'study_status' => ['synonyms' => ['status', 'الحالة', 'الحالة الدراسية'], 'options' => self::STUDY_STATUSES, 'example' => 'regular'],
            'is_active' => ['synonyms' => ['active', 'نشط', 'الحساب نشط'], 'example' => 'yes'],
            'password' => ['synonyms' => ['كلمة المرور'], 'example' => ''],
            ...(self::DETAIL_FIELDS),
        ];
    }

    /** The student's own record, as columns of the same row. */
    private const DETAIL_FIELDS = [
        'gender' => ['synonyms' => ['sex', 'الجنس'], 'options' => StudentDetails::GENDERS, 'example' => 'female'],
        'date_of_birth' => ['synonyms' => ['birth date', 'date of birth', 'dob', 'birthday', 'تاريخ الميلاد', 'تاريخ الولادة'], 'example' => '2007-03-15'],
        'place_of_birth' => ['synonyms' => ['birthplace', 'place of birth', 'مكان الولادة', 'مكان الميلاد'], 'example' => 'دمشق'],
        'nationality' => ['synonyms' => ['citizenship', 'الجنسية'], 'example' => 'SY'],
        'residency' => ['synonyms' => ['student type', 'local or international', 'محلي أو دولي', 'فئة الطالب'], 'options' => StudentDetails::RESIDENCIES, 'example' => 'local'],
        'id_document_type' => ['synonyms' => ['document type', 'id type', 'نوع الوثيقة'], 'options' => StudentDetails::ID_TYPES, 'example' => 'national_id'],
        'id_document_number' => ['synonyms' => ['national id', 'national number', 'id number', 'passport number', 'الرقم الوطني', 'رقم الهوية', 'رقم الوثيقة', 'رقم الجواز'], 'example' => '01012345678'],
        'address_country' => ['synonyms' => ['country', 'home country', 'بلد الإقامة', 'الدولة'], 'example' => 'SY'],
        'address_city' => ['synonyms' => ['city', 'governorate', 'المدينة', 'المحافظة'], 'example' => 'دمشق'],
        'address_line' => ['synonyms' => ['address', 'street', 'العنوان', 'العنوان التفصيلي'], 'example' => 'المزة، شارع الجلاء'],
        'guardian_name' => ['synonyms' => ['guardian', 'parent', 'ولي الأمر', 'اسم ولي الأمر'], 'example' => 'أحمد الحلبي'],
        'guardian_relation' => ['synonyms' => ['relation', 'relationship', 'صلة القرابة', 'القرابة'], 'options' => StudentDetails::GUARDIAN_RELATIONS, 'example' => 'father'],
        'guardian_phone' => ['synonyms' => ['guardian phone', 'parent phone', 'هاتف ولي الأمر'], 'example' => '0944123456'],
        'certificate_type' => ['synonyms' => ['certificate', 'qualification', 'الشهادة', 'نوع الشهادة'], 'options' => StudentDetails::CERTIFICATE_TYPES, 'example' => 'secondary_scientific'],
        'certificate_year' => ['synonyms' => ['certificate year', 'year obtained', 'سنة الشهادة', 'سنة الحصول على الشهادة'], 'example' => '2025'],
        'certificate_score' => ['synonyms' => ['score', 'total', 'average', 'المجموع', 'المعدل'], 'example' => '2210'],
        'certificate_score_max' => ['synonyms' => ['out of', 'maximum', 'max score', 'الدرجة العظمى', 'المجموع الكلي'], 'example' => '2400'],
        'certificate_country' => ['synonyms' => ['certificate country', 'بلد الشهادة'], 'example' => 'SY'],
        'certificate_institution' => ['synonyms' => ['school', 'institution', 'المدرسة', 'اسم المدرسة', 'الجهة المانحة'], 'example' => 'ثانوية جول جمال'],
    ];

    public function sensitiveFields(): array
    {
        return ['id_document_number'];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $context->remember('programs', DepartmentLookup::programs());
        $context->remember('emails', User::query()->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [mb_strtolower((string) $email) => $id])->all());
        $context->remember('numbers', Student::query()->pluck('user_id', 'university_number')->mapWithKeys(fn ($id, $n) => [mb_strtolower((string) $n) => $id])->all());
        $context->remember('role', ['student' => Role::query()->where('code', 'student')->value('id')]);
        $context->remember('home', ['country' => StudentDetails::homeCountry()]);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];

        $data['university_number'] = self::text($values['university_number'] ?? '', 40, false, $errors, 'university_number');
        $data['full_name'] = self::text($values['full_name'] ?? '', 150, true, $errors, 'full_name');
        $data['name_en'] = self::text($values['name_en'] ?? '', 150, false, $errors, 'name_en');
        $data['phone'] = self::text($values['phone'] ?? '', 20, false, $errors, 'phone');

        $email = mb_strtolower($values['email'] ?? '');
        if ($email === '') {
            $errors['email'] = 'required';
        } elseif (Validator::make(['e' => $email], ['e' => 'email|max:190'])->fails()) {
            $errors['email'] = 'email';
        }
        $data['email'] = $email ?: null;

        $departmentText = $values['department_code'] ?? '';
        $data['department_id'] = null;
        if ($departmentText !== '') {
            $data['department_id'] = $context->lookup('departments', Importer::normalize($departmentText));
            if ($data['department_id'] === null) {
                $errors['department_code'] = 'not_found';
            }
        }

        $programText = $values['program_code'] ?? '';
        $programId = null;
        if ($programText !== '') {
            $programId = $context->lookup('programs', Importer::normalize($programText));
            if ($programId === null) {
                $errors['program_code'] = 'not_found';
            }
        }

        // Left empty, the year is read from the hours and the programme.
        $data['year_level'] = self::integer($values['year_level'] ?? '', 1, 12, false, $errors, 'year_level');
        $data['completed_hours'] = self::integer($values['completed_hours'] ?? '', 0, 400, false, $errors, 'completed_hours');
        $data['study_status'] = self::option($values['study_status'] ?? '', self::STUDY_STATUSES, false, $errors, 'study_status', self::STATUS_ALIASES);

        $active = $values['is_active'] ?? '';
        $data['is_active'] = $active === '' ? null : self::bool($active);
        if ($active !== '' && $data['is_active'] === null) {
            $errors['is_active'] = 'not_allowed';
        }

        $password = $values['password'] ?? '';
        $data['password'] = $password === '' ? null : $password;
        if ($password !== '' && Validator::make(['p' => $password], ['p' => array_slice(PasswordPolicy::rules(false), 1)])->fails()) {
            $errors['password'] = 'password_weak';
        }

        $existing = $this->existing($data, $context);
        $data['details'] = $this->details($values, $errors, $existing, $context);
        // The same document twice in one file is caught like a repeated e-mail.
        $type = $data['details']['id_document_type'] ?? $existing?->id_document_type;
        if (isset($data['details']['id_document_number']) && $type !== null && ! isset($errors['id_document_number'])) {
            $data['document_key'] = StudentDetails::documentHash($type, $data['details']['id_document_number']);
        }

        // The programme: the one named, or the department's only open one.
        $data['program_id'] = $existing?->program_id;
        if (! isset($errors['program_code']) && ! isset($errors['department_code'])) {
            $placement = ProgramPlacement::resolve(
                $existing,
                $departmentText !== '',
                $data['department_id'],
                $programText !== '',
                $programId,
            );
            if ($placement['error'] !== null) {
                $errors['program_code'] = self::PLACEMENT_ERRORS[$placement['error']];
            } else {
                $program = $placement['program'];
                $data['department_id'] = $placement['department_id'];
                $data['program_id'] = $program?->id;
                if ($data['year_level'] === null && ! $existing && $program) {
                    $data['year_level'] = $program->levelFor((int) ($data['completed_hours'] ?? 0));
                }
                // No further than the years the programme counts.
                $levels = $program ? count($program->level_thresholds ?? []) : 0;
                if ($levels > 0 && $data['year_level'] !== null && $data['year_level'] > $levels) {
                    $errors['year_level'] = 'max:'.$levels;
                }
            }
        }
        if ($data['year_level'] === null && ! $existing && ! isset($errors['year_level']) && ! isset($errors['program_code'])) {
            $errors['year_level'] = 'required';
        }

        // A regular student is only ever scheduled through a department.
        $status = $data['study_status'] ?? ($existing?->study_status ?? 'regular');
        $department = $data['department_id'] ?? ($existing ? $existing->user?->department_id : null);
        if ($status === 'regular' && ! $department && ! isset($errors['department_code'])) {
            $errors['department_code'] = 'required_for_regular';
        }

        // The same address or number twice in this file, or on another account.
        if ($data['email'] && ! isset($errors['email'])) {
            $owner = $context->lookup('emails', $data['email']);
            if ($owner && (! $existing || (string) $owner !== (string) $existing->user_id)) {
                $errors['email'] = 'already_exists';
            }
        }
        if ($data['university_number']) {
            $owner = $context->lookup('numbers', mb_strtolower($data['university_number']));
            if ($owner && $existing && (string) $owner !== (string) $existing->user_id) {
                $errors['university_number'] = 'already_exists';
            }
        }

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        $userId = null;
        if (! empty($data['university_number'])) {
            $userId = $context->lookup('numbers', mb_strtolower((string) $data['university_number']));
        }
        if (! $userId && ! empty($data['email'])) {
            $candidate = $context->lookup('emails', (string) $data['email']);
            $userId = $candidate && Student::query()->where('user_id', $candidate)->exists() ? $candidate : null;
        }

        return $userId ? Student::query()->with('user')->find($userId) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $user = User::query()->create([
            'role_id' => $context->lookup('role', 'student'),
            'department_id' => $data['department_id'],
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password_hash' => Hash::make($data['password'] ?? self::randomPassword()),
            'password_updated_at' => now(),
            'must_change_password' => true,
            'is_active' => $data['is_active'] ?? true,
        ]);
        UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        $student = new Student([
            'user_id' => $user->id,
            'program_id' => $data['program_id'] ?? null,
            'university_number' => $data['university_number'] ?: StudentNumbers::generate(),
            'completed_hours' => $data['completed_hours'] ?? 0,
            'year_level' => $data['year_level'],
            'study_status' => $data['study_status'] ?? 'regular',
        ]);
        StudentDetails::fill($student, $data['details'] ?? []);
        $student->save();

        $context->remember('emails', $context->lookupAll('emails') + [mb_strtolower((string) $user->email) => $user->id]);
        $context->remember('numbers', $context->lookupAll('numbers') + [mb_strtolower((string) $student->university_number) => $user->id]);

        return $student;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var Student $record */
        $user = $record->user;
        $user->fill(array_filter([
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'department_id' => $data['department_id'],
        ], fn ($v) => $v !== null));
        if ($data['is_active'] !== null) {
            $user->is_active = $data['is_active'];
        }
        $user->save();

        $record->fill(array_filter([
            'year_level' => $data['year_level'],
            'completed_hours' => $data['completed_hours'],
            'study_status' => $data['study_status'],
        ], fn ($v) => $v !== null));
        // Worked out in check(): the programme named, or the one that fits.
        $record->program_id = $data['program_id'] ?? null;
        StudentDetails::fill($record, $data['details'] ?? []);
        $record->save();
    }

    /**
     * The student's own record from the row: only what the file fills in, so
     * an update keeps whatever a blank cell leaves out.
     *
     * @param  array<string, string>  $values
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    private function details(array $values, array &$errors, ?Student $existing, ImportContext $context): array
    {
        $details = [];
        $put = function (string $field, mixed $value) use (&$details): void {
            if ($value !== null) {
                $details[$field] = $value;
            }
        };
        $cell = fn (string $field): string => trim(StudentDetails::westernDigits($values[$field] ?? ''));

        $put('gender', self::option($cell('gender'), StudentDetails::GENDERS, false, $errors, 'gender', self::GENDER_ALIASES));
        $put('date_of_birth', self::date($cell('date_of_birth'), $errors, 'date_of_birth'));
        $put('place_of_birth', self::text($cell('place_of_birth'), 120, false, $errors, 'place_of_birth'));
        foreach (StudentDetails::COUNTRY_FIELDS as $field) {
            if ($cell($field) !== '') {
                $code = Countries::fromText($cell($field));
                if ($code === null) {
                    $errors[$field] = 'country';
                } else {
                    $details[$field] = $code;
                }
            }
        }
        $put('residency', self::option($cell('residency'), StudentDetails::RESIDENCIES, false, $errors, 'residency', self::RESIDENCY_ALIASES));
        $put('id_document_type', self::option($cell('id_document_type'), StudentDetails::ID_TYPES, false, $errors, 'id_document_type', self::DOCUMENT_ALIASES));
        if ($cell('id_document_number') !== '') {
            $details['id_document_number'] = StudentDetails::normalNumber($cell('id_document_number'));
        }
        $put('address_city', self::text($cell('address_city'), 80, false, $errors, 'address_city'));
        $put('address_line', self::text($cell('address_line'), 190, false, $errors, 'address_line'));
        $put('guardian_name', self::text($cell('guardian_name'), 150, false, $errors, 'guardian_name'));
        $put('guardian_relation', self::option($cell('guardian_relation'), StudentDetails::GUARDIAN_RELATIONS, false, $errors, 'guardian_relation', self::RELATION_ALIASES));
        if ($cell('guardian_phone') !== '') {
            if (preg_match(StudentDetails::PHONE, $cell('guardian_phone'))) {
                $details['guardian_phone'] = $cell('guardian_phone');
            } else {
                $errors['guardian_phone'] = 'phone';
            }
        }
        $put('certificate_type', self::option($cell('certificate_type'), StudentDetails::CERTIFICATE_TYPES, false, $errors, 'certificate_type', self::CERTIFICATE_ALIASES));
        $put('certificate_year', self::integer($cell('certificate_year'), StudentDetails::FIRST_CERTIFICATE_YEAR, (int) date('Y'), false, $errors, 'certificate_year'));
        $put('certificate_score', self::decimal($cell('certificate_score'), 0, StudentDetails::MAX_SCORE, $errors, 'certificate_score'));
        $put('certificate_score_max', self::decimal($cell('certificate_score_max'), 0.01, StudentDetails::MAX_SCORE, $errors, 'certificate_score_max'));
        $put('certificate_institution', self::text($cell('certificate_institution'), 150, false, $errors, 'certificate_institution'));

        // Left blank, a student's residency follows their nationality.
        $home = $context->lookup('home', 'country');
        if (! isset($details['residency']) && isset($details['nationality']) && $home && ! $existing?->residency) {
            $details['residency'] = $details['nationality'] === $home ? 'local' : 'international';
        }

        // A field already refused is not written, nor checked against the others.
        $details = array_diff_key($details, $errors);
        foreach (StudentDetails::problems($details, $existing) as $field => $code) {
            $errors[$field] ??= $code;
        }

        return array_diff_key($details, $errors);
    }
}

<?php

namespace App\Services\System\Imports;

use App\Models\Department;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Identity\PasswordPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Students and their accounts, as the students screen creates them
 * (AdminStudentController). Every imported account must choose its own
 * password at its first sign-in.
 */
final class StudentImporter extends Importer
{
    public const STUDY_STATUSES = ['regular', 'suspended', 'graduated'];

    private const STATUS_ALIASES = [
        'منتظم' => 'regular',
        'موقوف' => 'suspended',
        'متوقف' => 'suspended',
        'متخرج' => 'graduated',
        'خريج' => 'graduated',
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
            'department_code' => ['synonyms' => ['department', 'dept', 'القسم', 'رمز القسم'], 'example' => 'CS'],
            'year_level' => ['required' => true, 'synonyms' => ['year', 'level', 'السنة', 'المستوى', 'السنة الدراسية'], 'example' => '1'],
            'completed_hours' => ['synonyms' => ['hours', 'credit hours', 'الساعات', 'الساعات المنجزة'], 'example' => '0'],
            'study_status' => ['synonyms' => ['status', 'الحالة', 'الحالة الدراسية'], 'options' => self::STUDY_STATUSES, 'example' => 'regular'],
            'is_active' => ['synonyms' => ['active', 'نشط', 'الحساب نشط'], 'example' => 'yes'],
            'password' => ['synonyms' => ['كلمة المرور'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $context->remember('emails', User::query()->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [mb_strtolower((string) $email) => $id])->all());
        $context->remember('numbers', Student::query()->pluck('user_id', 'university_number')->mapWithKeys(fn ($id, $n) => [mb_strtolower((string) $n) => $id])->all());
        $context->remember('role', ['student' => Role::query()->where('code', 'student')->value('id')]);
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

        $data['year_level'] = self::integer($values['year_level'] ?? '', 1, 10, true, $errors, 'year_level');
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

        // A regular student is only ever scheduled through a department.
        $existing = $this->existing($data, $context);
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

        $student = Student::query()->create([
            'user_id' => $user->id,
            'university_number' => $data['university_number'] ?: StudentNumbers::generate(),
            'completed_hours' => $data['completed_hours'] ?? 0,
            'year_level' => $data['year_level'],
            'study_status' => $data['study_status'] ?? 'regular',
        ]);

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
        $record->save();
    }
}

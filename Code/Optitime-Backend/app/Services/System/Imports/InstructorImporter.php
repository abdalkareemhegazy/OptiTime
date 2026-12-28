<?php

namespace App\Services\System\Imports;

use App\Models\Instructor;
use App\Models\Role;
use App\Models\Specialization;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Identity\PasswordPolicy;
use App\Support\Identity\EmployeeNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Instructors and their accounts, as the instructors screen creates them
 * (AdminInstructorController): an active specialization, and weekly hours
 * whose minimum does not exceed the maximum.
 */
final class InstructorImporter extends Importer
{
    public const MAX_WEEKLY_HOURS = 60;

    public function type(): string
    {
        return 'instructors';
    }

    public function permission(): string
    {
        return 'users.create';
    }

    public function fields(): array
    {
        return [
            'full_name' => ['required' => true, 'synonyms' => ['name', 'name ar', 'arabic name', 'الاسم', 'الاسم الكامل', 'اسم المدرس'], 'example' => 'د. خالد يوسف'],
            'name_en' => ['synonyms' => ['english name', 'name en', 'الاسم بالانجليزية'], 'example' => 'Dr. Khaled Yousef'],
            'email' => ['required' => true, 'synonyms' => ['e-mail', 'mail', 'البريد', 'البريد الالكتروني'], 'example' => 'khaled@example.edu'],
            'employee_number' => ['synonyms' => ['employee number', 'employee id', 'staff number', 'staff id', 'الرقم الوظيفي', 'رقم الموظف'], 'example' => ''],
            'phone' => ['synonyms' => ['mobile', 'phone number', 'الهاتف', 'الجوال'], 'example' => ''],
            'department_code' => ['synonyms' => ['department', 'dept', 'القسم', 'رمز القسم'], 'example' => 'CS'],
            'specialization_code' => ['required' => true, 'synonyms' => ['specialization', 'speciality', 'specialty', 'التخصص', 'رمز التخصص'], 'example' => 'AI'],
            'min_work_hours_per_week' => ['required' => true, 'synonyms' => ['min hours', 'minimum hours', 'الحد الادنى', 'اقل عدد ساعات'], 'example' => '6'],
            'max_work_hours_per_week' => ['required' => true, 'synonyms' => ['max hours', 'maximum hours', 'الحد الاعلى', 'اكثر عدد ساعات'], 'example' => '12'],
            'is_active' => ['synonyms' => ['active', 'نشط'], 'example' => 'yes'],
            'password' => ['synonyms' => ['كلمة المرور'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $specializations = [];
        foreach (Specialization::query()->get(['id', 'code', 'name_ar', 'name_en', 'is_active']) as $s) {
            foreach ([$s->code, $s->name_ar, $s->name_en] as $key) {
                $key = Importer::normalize((string) $key);
                if ($key !== '') {
                    $specializations[$key] = ['id' => $s->id, 'active' => (bool) $s->is_active];
                }
            }
        }
        $context->remember('specializations', $specializations);
        $context->remember('emails', User::query()->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [mb_strtolower((string) $email) => $id])->all());
        $context->remember('instructors', Instructor::query()->pluck('id', 'user_id')->all());
        $context->remember('role', ['instructor' => Role::query()->where('code', 'instructor')->value('id')]);
        // Everything typed into the sign-in box: numbers must not collide with any.
        $signins = [];
        foreach (User::query()->get(['id', 'username', 'employee_number']) as $row) {
            foreach ([$row->username, $row->employee_number] as $name) {
                if ($name) {
                    $signins[mb_strtolower((string) $name)] = $row->id;
                }
            }
        }
        foreach (Student::query()->get(['user_id', 'university_number']) as $row) {
            $signins[mb_strtolower((string) $row->university_number)] = $row->user_id;
        }
        $context->remember('signins', $signins);
    }

    public function check(array $values, ImportContext $context): array
    {
        $errors = [];
        $data = [];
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

        $data['department_id'] = null;
        if (($values['department_code'] ?? '') !== '') {
            $data['department_id'] = $context->lookup('departments', Importer::normalize($values['department_code']));
            if (! $data['department_id']) {
                $errors['department_code'] = 'not_found';
            }
        }

        $existing = $this->existing($data, $context);
        $existingForNumber = $existing?->user_id;

        // Left empty, the next number is issued; given, it is kept in capitals
        // and must not be what somebody else signs in with.
        $number = EmployeeNumbers::normalize($values['employee_number'] ?? '');
        $data['employee_number'] = $number === '' ? null : $number;
        if ($number !== '') {
            if (mb_strlen($number) < 3 || mb_strlen($number) > EmployeeNumbers::MAX || ! preg_match(EmployeeNumbers::PATTERN, $number)) {
                $errors['employee_number'] = 'employee_number_format';
            } else {
                $holder = $context->lookup('signins', mb_strtolower($number));
                $mine = $existingForNumber ?? null;
                if ($holder && (! $mine || (string) $holder !== (string) $mine)) {
                    $errors['employee_number'] = 'already_exists';
                }
            }
        }

        $data['specialization_id'] = null;
        $specText = $values['specialization_code'] ?? '';
        if ($specText === '') {
            $errors['specialization_code'] = 'required';
        } else {
            $spec = $context->lookup('specializations', Importer::normalize($specText));
            if (! $spec) {
                $errors['specialization_code'] = 'not_found';
            } elseif (! $spec['active'] && (! $existing || (string) $existing->specialization_id !== (string) $spec['id'])) {
                // A switched-off heading is not offered for new staff.
                $errors['specialization_code'] = 'inactive';
            } else {
                $data['specialization_id'] = $spec['id'];
            }
        }

        $data['min_work_hours_per_week'] = self::integer($values['min_work_hours_per_week'] ?? '', 0, self::MAX_WEEKLY_HOURS, true, $errors, 'min_work_hours_per_week');
        $data['max_work_hours_per_week'] = self::integer($values['max_work_hours_per_week'] ?? '', 1, self::MAX_WEEKLY_HOURS, true, $errors, 'max_work_hours_per_week');
        if ($data['min_work_hours_per_week'] !== null && $data['max_work_hours_per_week'] !== null
            && $data['min_work_hours_per_week'] > $data['max_work_hours_per_week'] && ! isset($errors['max_work_hours_per_week'])) {
            $errors['max_work_hours_per_week'] = 'below_minimum';
        }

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

        if ($data['email'] && ! isset($errors['email'])) {
            $owner = $context->lookup('emails', $data['email']);
            if ($owner && ! $existing) {
                // The address belongs to an account that is not an instructor.
                $errors['email'] = 'already_exists';
            }
        }

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        if (empty($data['email'])) {
            return null;
        }
        $userId = $context->lookup('emails', (string) $data['email']);
        $instructorId = $userId ? $context->lookup('instructors', (string) $userId) : null;

        return $instructorId ? Instructor::query()->with('user')->find($instructorId) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $user = User::query()->create([
            'role_id' => $context->lookup('role', 'instructor'),
            'department_id' => $data['department_id'],
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'email' => $data['email'],
            'employee_number' => $data['employee_number'],
            'phone' => $data['phone'],
            'password_hash' => Hash::make($data['password'] ?? self::randomPassword()),
            'password_updated_at' => now(),
            'must_change_password' => true,
            'is_active' => $data['is_active'] ?? true,
        ]);
        UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        $instructor = Instructor::query()->create([
            'user_id' => $user->id,
            'specialization_id' => $data['specialization_id'],
            'min_work_hours_per_week' => $data['min_work_hours_per_week'],
            'max_work_hours_per_week' => $data['max_work_hours_per_week'],
        ]);

        $context->remember('emails', $context->lookupAll('emails') + [mb_strtolower((string) $user->email) => $user->id]);
        $context->remember('instructors', $context->lookupAll('instructors') + [$user->id => $instructor->id]);
        if ($user->employee_number) {
            $context->remember('signins', $context->lookupAll('signins') + [mb_strtolower((string) $user->employee_number) => $user->id]);
        }

        return $instructor;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var Instructor $record */
        $user = $record->user;
        $user->fill(array_filter([
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'phone' => $data['phone'],
            'department_id' => $data['department_id'],
            'employee_number' => $data['employee_number'],
        ], fn ($v) => $v !== null));
        if ($data['is_active'] !== null) {
            $user->is_active = $data['is_active'];
        }
        $user->save();

        $record->fill(array_filter([
            'specialization_id' => $data['specialization_id'],
            'min_work_hours_per_week' => $data['min_work_hours_per_week'],
            'max_work_hours_per_week' => $data['max_work_hours_per_week'],
        ], fn ($v) => $v !== null));
        $record->save();
    }
}

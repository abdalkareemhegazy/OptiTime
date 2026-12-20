<?php

namespace App\Services\System\Imports;

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserSetting;
use App\Services\Identity\PasswordPolicy;
use App\Support\Identity\EmployeeNumbers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Staff accounts (the accounts screen, AdminUserController).
 *
 * Students and instructors have their own imports, since they carry more
 * than an account. Administrator accounts are never created in bulk: each
 * is made on the accounts screen, one at a time. An existing account's role
 * is not changed from a file either; that is done where its reach and period
 * can be seen.
 */
final class UserImporter extends Importer
{
    /** Roles this import does not create. */
    public const EXCLUDED_ROLES = ['admin', 'student', 'instructor', 'applicant'];

    private const STATUSES = ['active', 'inactive', 'suspended'];

    private const STATUS_ALIASES = [
        'نشط' => 'active',
        'فعال' => 'active',
        'غير نشط' => 'inactive',
        'معطل' => 'inactive',
        'موقوف' => 'suspended',
    ];

    public function type(): string
    {
        return 'users';
    }

    public function permission(): string
    {
        return 'users.create';
    }

    public function fields(): array
    {
        return [
            'full_name' => ['required' => true, 'synonyms' => ['name', 'name ar', 'arabic name', 'الاسم', 'الاسم الكامل'], 'example' => 'ليلى حسن'],
            'name_en' => ['synonyms' => ['english name', 'name en', 'الاسم بالانجليزية'], 'example' => 'Layla Hasan'],
            'email' => ['required' => true, 'synonyms' => ['e-mail', 'mail', 'البريد', 'البريد الالكتروني'], 'example' => 'layla@example.edu'],
            'username' => ['synonyms' => ['user name', 'login', 'اسم المستخدم'], 'example' => 'layla.h'],
            'employee_number' => ['synonyms' => ['employee number', 'employee id', 'staff number', 'staff id', 'الرقم الوظيفي', 'رقم الموظف'], 'example' => ''],
            'phone' => ['synonyms' => ['mobile', 'phone number', 'الهاتف', 'الجوال'], 'example' => ''],
            'role_code' => ['required' => true, 'synonyms' => ['role', 'الدور', 'رمز الدور'], 'example' => 'coordinator'],
            'department_code' => ['synonyms' => ['department', 'dept', 'القسم', 'رمز القسم'], 'example' => ''],
            'status' => ['synonyms' => ['account status', 'الحالة', 'حالة الحساب'], 'options' => self::STATUSES, 'example' => 'active'],
            'password' => ['synonyms' => ['كلمة المرور'], 'example' => ''],
        ];
    }

    public function prepare(ImportContext $context): void
    {
        $context->remember('departments', DepartmentLookup::map());
        $roles = [];
        foreach (Role::query()->get(['id', 'code', 'name_ar', 'name_en', 'is_active']) as $role) {
            foreach ([$role->code, $role->name_ar, $role->name_en] as $key) {
                $key = Importer::normalize((string) $key);
                if ($key !== '') {
                    $roles[$key] = ['id' => $role->id, 'code' => $role->code, 'active' => (bool) $role->is_active];
                }
            }
        }
        $context->remember('roles', $roles);
        $context->remember('emails', User::query()->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [mb_strtolower((string) $email) => $id])->all());
        $context->remember('usernames', User::query()->whereNotNull('username')->pluck('id', 'username')->mapWithKeys(fn ($id, $u) => [mb_strtolower((string) $u) => $id])->all());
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

        $username = $values['username'] ?? '';
        $data['username'] = $username === '' ? null : $username;
        if ($username !== '' && ! preg_match('/^[A-Za-z0-9._-]{1,50}$/', $username)) {
            $errors['username'] = 'username_format';
        }

        $data['department_id'] = null;
        if (($values['department_code'] ?? '') !== '') {
            $data['department_id'] = $context->lookup('departments', Importer::normalize($values['department_code']));
            if (! $data['department_id']) {
                $errors['department_code'] = 'not_found';
            }
        }

        $existing = $this->existing($data, $context);

        $data['role_id'] = null;
        $roleText = $values['role_code'] ?? '';
        if ($roleText === '') {
            $errors['role_code'] = 'required';
        } else {
            $role = $context->lookup('roles', Importer::normalize($roleText));
            if (! $role) {
                $errors['role_code'] = 'not_found';
            } elseif (in_array($role['code'], self::EXCLUDED_ROLES, true)) {
                $errors['role_code'] = 'role_not_importable';
            } elseif (! $role['active']) {
                $errors['role_code'] = 'inactive';
            } elseif ($existing && (string) $existing->role_id !== (string) $role['id']) {
                $errors['role_code'] = 'role_differs';
            } else {
                $data['role_id'] = $role['id'];
            }
        }

        $data['status'] = self::option($values['status'] ?? '', self::STATUSES, false, $errors, 'status', self::STATUS_ALIASES);

        $password = $values['password'] ?? '';
        $data['password'] = $password === '' ? null : $password;
        if ($password !== '' && Validator::make(['p' => $password], ['p' => array_slice(PasswordPolicy::rules(false), 1)])->fails()) {
            $errors['password'] = 'password_weak';
        }

        // Left empty, the next number is issued; given, it is kept in capitals
        // and must not be what somebody else signs in with.
        $number = EmployeeNumbers::normalize($values['employee_number'] ?? '');
        $data['employee_number'] = $number === '' ? null : $number;
        if ($number !== '') {
            if (mb_strlen($number) < 3 || mb_strlen($number) > EmployeeNumbers::MAX || ! preg_match(EmployeeNumbers::PATTERN, $number)) {
                $errors['employee_number'] = 'employee_number_format';
            } else {
                $holder = $context->lookup('signins', mb_strtolower($number));
                if ($holder && (! $existing || (string) $holder !== (string) $existing->id)) {
                    $errors['employee_number'] = 'already_exists';
                }
            }
        }

        if ($data['username'] && ! isset($errors['username'])) {
            $owner = $context->lookup('usernames', mb_strtolower($data['username']));
            if ($owner && (! $existing || (string) $owner !== (string) $existing->id)) {
                $errors['username'] = 'already_exists';
            }
        }

        // An address that belongs to a student or instructor is theirs, not a staff row to update.
        if ($existing && in_array($existing->role?->code, self::EXCLUDED_ROLES, true) && ! isset($errors['email'])) {
            $errors['email'] = 'already_exists';
        }

        return [$data, $errors];
    }

    public function existing(array $data, ImportContext $context): ?Model
    {
        $id = ! empty($data['email']) ? $context->lookup('emails', (string) $data['email']) : null;

        return $id ? User::query()->with('role:id,code')->find($id) : null;
    }

    public function create(array $data, ImportContext $context, User $actor): Model
    {
        $user = User::query()->create([
            'role_id' => $data['role_id'],
            'department_id' => $data['department_id'],
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'email' => $data['email'],
            'username' => $data['username'],
            'employee_number' => $data['employee_number'],
            'phone' => $data['phone'],
            'user_type' => UserType::Staff->value,
            'status' => $data['status'] ?? UserStatus::Active->value,
            'password_hash' => Hash::make($data['password'] ?? self::randomPassword()),
            'password_updated_at' => now(),
            'must_change_password' => true,
        ]);
        UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        $context->remember('emails', $context->lookupAll('emails') + [mb_strtolower((string) $user->email) => $user->id]);
        if ($user->username) {
            $context->remember('usernames', $context->lookupAll('usernames') + [mb_strtolower((string) $user->username) => $user->id]);
        }
        if ($user->employee_number) {
            $context->remember('signins', $context->lookupAll('signins') + [mb_strtolower((string) $user->employee_number) => $user->id]);
        }

        return $user;
    }

    public function update(Model $record, array $data, ImportContext $context, User $actor): void
    {
        /** @var User $record */
        $record->fill(array_filter([
            'full_name' => $data['full_name'],
            'name_en' => $data['name_en'],
            'username' => $data['username'],
            'employee_number' => $data['employee_number'],
            'phone' => $data['phone'],
            'department_id' => $data['department_id'],
        ], fn ($v) => $v !== null));

        // Switching an account off from a file is allowed, except for the
        // founding account and the one running the import.
        if ($data['status'] !== null && ! $record->is_protected && (string) $record->id !== (string) $actor->id) {
            $record->status = $data['status'];
        }
        $record->save();
    }
}

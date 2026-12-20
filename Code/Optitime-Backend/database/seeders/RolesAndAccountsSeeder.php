<?php

namespace Database\Seeders;

use App\Authorization\PermissionNames;
use App\Authorization\RbacCatalogue;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The roles, each with exactly its permissions, and one account for every role
 * an installation starts with: what a fresh database needs before anybody can
 * sign in, in one file.
 *
 * The roles. Every permission the system enforces, and every system role, come
 * from `App\Authorization\RbacCatalogue`, the list the router is tested against
 * (`RbacCatalogueTest`). Each run brings every system role's grants back to the
 * catalogue's list: a permission ticked by hand on a system role is taken off,
 * a missing one is put back, and codes the catalogue has dropped are retired.
 * A role's name, colour and active switch stay as an administrator left them.
 *
 * The accounts. One for each role but the teacher's and the student's: teachers
 * and students are people with a teaching profile or a student record, made on
 * their own screens or imported. Each account holds its one role over the whole
 * institution; a dean, a head of department or an advisor is narrowed to a
 * faculty or a department on the roles screen once those exist. The
 * administrator's account is protected (it cannot be deleted, switched off or
 * moved to another role), so the installation always has a way in.
 *
 * The passwords. None is written here, because this file is committed. Each
 * comes from the environment (`ADMIN_PASSWORD`, `DEAN_PASSWORD`, …, at least 12
 * characters) or is generated (20 letters and digits) and shown once, in the
 * table printed at the end. An account that already exists is left as it is,
 * password included, so running this again changes no one's way in.
 */
class RolesAndAccountsSeeder extends Seeder
{
    /** Roles with no account here: their people are made on their own screens. */
    public const WITHOUT_ACCOUNT = ['instructor', 'student'];

    /**
     * One account for each other role: role => [environment prefix, e-mail,
     * name, English name].
     *
     * `<PREFIX>_EMAIL`, `<PREFIX>_NAME`, `<PREFIX>_NAME_EN` and `<PREFIX>_PASSWORD`
     * replace the defaults. The first three prefixes are the ones an
     * installation's `.env` already has.
     */
    public const ACCOUNTS = [
        'admin' => ['ADMIN', 'admin@optitime.local', 'مدير النظام', 'System Administrator'],
        'coordinator' => ['COORDINATOR', 'coordinator@optitime.local', 'منسق الجداول والموارد', 'Schedule and Resource Coordinator'],
        'executive' => ['MANAGEMENT', 'management@optitime.local', 'الإدارة العليا', 'Senior Management'],
        'dean' => ['DEAN', 'dean@optitime.local', 'عميد الكلية', 'Dean'],
        'department_head' => ['DEPARTMENT_HEAD', 'head@optitime.local', 'رئيس القسم', 'Head of Department'],
        'academics_officer' => ['ACADEMICS', 'academics@optitime.local', 'موظف الشؤون الأكاديمية', 'Academic Affairs Officer'],
        'exam_officer' => ['EXAMS', 'exams@optitime.local', 'مديرية الامتحانات', 'Exams Office'],
        'admission_officer' => ['ADMISSIONS', 'admissions@optitime.local', 'موظف القبول والتسجيل', 'Admissions Officer'],
        'advisor' => ['ADVISOR', 'advisor@optitime.local', 'المرشد الأكاديمي', 'Academic Advisor'],
        'finance_officer' => ['FINANCE', 'finance@optitime.local', 'موظف الشؤون المالية', 'Finance Officer'],
        'hr_officer' => ['HR', 'hr@optitime.local', 'موظف شؤون العاملين', 'HR Officer'],
        'librarian' => ['LIBRARIAN', 'library@optitime.local', 'أمين المكتبة', 'Librarian'],
        'employee' => ['EMPLOYEE', 'employee@optitime.local', 'موظف', 'Employee'],
        'applicant' => ['APPLICANT', 'applicant@optitime.local', 'متقدم للقبول', 'Applicant'],
    ];

    /** The account that can never be deleted, switched off or moved. */
    private const PROTECTED_ROLE = 'admin';

    private const MIN_PASSWORD = 12;

    public function run(): void
    {
        // Every account's details are settled first, so a password the
        // environment gets wrong stops the run before anything is written.
        $accounts = [];
        foreach (self::ACCOUNTS as $role => [$prefix, $email, $name, $nameEn]) {
            $accounts[$role] = $this->settle($prefix, $email, $name, $nameEn);
        }

        $rows = DB::transaction(function () use ($accounts): array {
            $this->writeRoles();

            $rows = [];
            foreach ($accounts as $role => $account) {
                $rows[] = $this->createAccount($role, $account);
            }

            return $rows;
        });

        $this->report($rows);
    }

    /* ---- The roles -------------------------------------------------------------------- */

    /**
     * Writes the catalogue: every permission by code, the codes it has dropped
     * retired, and every system role with exactly its grants.
     */
    public function writeRoles(): void
    {
        $this->writePermissions();
        $this->retireWithdrawnPermissions();

        foreach (RbacCatalogue::PRESENTATION as $code => [$nameAr, $nameEn, $colour]) {
            $role = Role::query()->firstOrNew(['code' => $code]);

            // A role being created takes the defaults; one that is already
            // there keeps the name, colour and switch an administrator gave it.
            if (! $role->exists) {
                $role->fill([
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'sidebar_color' => $colour,
                    'is_active' => true,
                ]);
            }
            $role->is_system = true;
            // How far a system role reaches is part of what the role is.
            $role->scope_level = RbacCatalogue::SCOPE_LEVELS[$code] ?? 'global';
            $role->save();

            $role->permissions()->sync(
                Permission::query()->whereIn('code', RbacCatalogue::GRANTS[$code] ?? [])->pluck('id')->all()
            );
        }
    }

    private function writePermissions(): void
    {
        foreach (RbacCatalogue::CATALOGUE as $group => $codes) {
            foreach ($codes as $code) {
                [$module, $action] = array_pad(explode('.', $code, 2), 2, 'view');
                [$nameAr, $nameEn] = PermissionNames::for($code);
                Permission::query()->updateOrCreate(
                    ['code' => $code],
                    [
                        'module' => $module,
                        'action' => $action,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        // What a person reading a role sees it filed under.
                        'description' => $group.': '.$code,
                        'is_system' => true,
                        'is_sensitive' => in_array($code, RbacCatalogue::SENSITIVE, true),
                    ],
                );
            }
        }
    }

    /**
     * Removes the system permissions the catalogue no longer has: left in the
     * table, a withdrawn code stays a switch on the roles screen that guards
     * nothing. A permission an administrator made by hand is left alone.
     */
    private function retireWithdrawnPermissions(): void
    {
        $withdrawn = Permission::query()
            ->where('is_system', true)
            ->whereNotIn('code', RbacCatalogue::codes())
            ->get();

        if ($withdrawn->isEmpty()) {
            return;
        }

        Permission::query()->whereIn('id', $withdrawn->pluck('id'))->delete();
        $this->command?->info(
            'Retired '.$withdrawn->count().' permission(s) the catalogue no longer has: '
            .$withdrawn->pluck('code')->implode(', ')
        );
    }

    /* ---- The accounts ----------------------------------------------------------------- */

    /**
     * An account's address, names and password, from the environment where it
     * gives them.
     *
     * @return array{prefix: string, email: string, name: string, name_en: string, password: string, generated: bool}
     */
    private function settle(string $prefix, string $email, string $name, string $nameEn): array
    {
        $env = fn (string $suffix, string $fallback): string => trim((string) env("{$prefix}_{$suffix}", $fallback)) ?: $fallback;

        $given = (string) env("{$prefix}_PASSWORD", '');
        if ($given !== '' && mb_strlen($given) < self::MIN_PASSWORD) {
            throw new RuntimeException(
                "{$prefix}_PASSWORD is shorter than ".self::MIN_PASSWORD.' characters. '
                .'Set a longer one, or leave it unset and one will be generated.'
            );
        }

        return [
            'prefix' => $prefix,
            'email' => Str::lower($env('EMAIL', $email)),
            'name' => $env('NAME', $name),
            'name_en' => $env('NAME_EN', $nameEn),
            'password' => $given !== '' ? $given : Str::password(20, symbols: false),
            'generated' => $given === '',
        ];
    }

    /**
     * Creates one account, or leaves the one already at its address alone.
     *
     * @param  array{prefix: string, email: string, name: string, name_en: string, password: string, generated: bool}  $account
     * @return array<int, string> its row in the report
     */
    private function createAccount(string $roleCode, array $account): array
    {
        $role = Role::query()->where('code', $roleCode)->firstOrFail();
        $isProtected = $roleCode === self::PROTECTED_ROLE;

        $existing = User::query()->where('email', $account['email'])->first();
        if ($existing) {
            // A protected account is brought back under protection and its way
            // in; nothing else about an existing account is touched.
            if ($isProtected) {
                $existing->is_protected = true;
                $existing->is_active = true;
                $existing->role_id = $role->id;
                $existing->save();
            }

            return $this->row($role, $existing, 'unchanged (the account already existed)');
        }

        $user = new User([
            'role_id' => $role->id,
            'full_name' => $account['name'],
            'name_en' => $account['name_en'],
            'email' => $account['email'],
            'is_active' => true,
        ]);
        $user->password_hash = Hash::make($account['password']);
        $user->password_updated_at = now();
        // Not fillable on purpose: nothing reaching the API can set it.
        $user->is_protected = $isProtected;
        // Its role assignment (over the whole institution), its employee number
        // and its first remembered password are made as it is saved.
        $user->save();

        UserSetting::query()->firstOrCreate(['user_id' => $user->id]);

        return $this->row(
            $role,
            $user,
            $account['generated'] ? $account['password'] : "from {$account['prefix']}_PASSWORD",
        );
    }

    /** @return array<int, string> */
    private function row(Role $role, User $user, string $password): array
    {
        return [
            $role->name_en.' ('.$role->code.')',
            $user->email,
            (string) ($user->employee_number ?? '—'),
            $password,
            (string) $role->permissions()->count(),
        ];
    }

    /** @param array<int, array<int, string>> $rows */
    private function report(array $rows): void
    {
        if (! $this->command) {
            return;
        }

        $this->command->table(['Role', 'Signs in with', 'Employee no.', 'Password', 'Permissions'], $rows);
        $this->command->warn(
            'A generated password is shown only now: save it, and change it after signing in. '
            .'Staff can also sign in with their employee number.'
        );
    }
}

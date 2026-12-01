<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The shared half of seeding a staff account an installation starts with.
 *
 * Two of these exist — the administrator and the coordinator — and a third is
 * easy to want. Writing the same forty lines again each time is how they drift:
 * one ends up reading a password from the environment and the next ends up with
 * one written into the repository.
 *
 * What every one of them does: create the account if its address is free, leave
 * it entirely alone if it is not, give it its notification settings row, and
 * say once what the password is. What none of them does is write a password
 * into a file that gets committed.
 */
abstract class StaffAccountSeeder extends Seeder
{
    private const MIN_PASSWORD = 12;

    /** The role code this account is created under. */
    abstract protected function roleCode(): string;

    /** The prefix of the environment keys that configure it, e.g. `ADMIN`. */
    abstract protected function envPrefix(): string;

    abstract protected function defaultEmail(): string;

    /** The name the account is shown under in Arabic, the default language. */
    abstract protected function defaultName(): string;

    /** The same name in English, shown when the interface is in English. */
    abstract protected function defaultNameEn(): string;

    /**
     * Whether the account is marked protected: undeletable, never switched off,
     * never moved to another role.
     */
    protected function isProtected(): bool
    {
        return false;
    }

    /** What the account is called in the line printed after it is created. */
    protected function describe(): string
    {
        return ucfirst($this->roleCode());
    }

    public function run(): void
    {
        $role = Role::query()->where('code', $this->roleCode())->first();
        if (! $role) {
            throw new RuntimeException(
                "The {$this->roleCode()} role does not exist yet. Run RbacSeeder first."
            );
        }

        $email = Str::lower(trim((string) $this->env('EMAIL', $this->defaultEmail())));
        $name = trim((string) $this->env('NAME', $this->defaultName())) ?: $this->defaultName();
        $nameEn = trim((string) $this->env('NAME_EN', $this->defaultNameEn())) ?: $this->defaultNameEn();

        $existing = User::query()->where('email', $email)->first();
        if ($existing) {
            if ($this->isProtected()) {
                $this->restore($existing, $role);
            }
            $this->command?->info("{$this->describe()} {$email} already exists; left as it is.");

            return;
        }

        [$password, $generated] = $this->password();

        $account = new User([
            'role_id' => $role->id,
            // A department if the installation has one; most do not on day one.
            'department_id' => Department::query()->value('id'),
            'full_name' => $name,
            'name_en' => $nameEn,
            'email' => $email,
            'is_active' => true,
        ]);
        $account->password_hash = Hash::make($password);
        $account->password_updated_at = now();
        // Not fillable on purpose: nothing reaching the API can set this.
        $account->is_protected = $this->isProtected();
        $account->save();

        UserSetting::query()->firstOrCreate(['user_id' => $account->id]);

        $this->announce($email, $password, $generated);
    }

    /**
     * Brings a protected account that is already there back under protection.
     *
     * Re-seeding must never demote or lock out the person currently signed in,
     * so nothing but the protection and the way in is touched.
     */
    private function restore(User $user, Role $role): void
    {
        $user->is_protected = true;
        if (! $user->is_active) {
            $user->is_active = true;
        }
        if ((string) $user->role_id !== (string) $role->id) {
            $user->role_id = $role->id;
        }
        $user->save();
    }

    /** @return array{0: string, 1: bool} the password, and whether it was generated */
    private function password(): array
    {
        $given = (string) $this->env('PASSWORD', '');
        if ($given === '') {
            return [Str::password(20, true, true, false), true];
        }
        if (mb_strlen($given) < self::MIN_PASSWORD) {
            throw new RuntimeException(
                $this->envPrefix().'_PASSWORD is shorter than '.self::MIN_PASSWORD.' characters. '
                .'Set a longer one, or leave it unset and one will be generated.'
            );
        }

        return [$given, false];
    }

    private function env(string $suffix, string $fallback): string
    {
        return (string) env($this->envPrefix().'_'.$suffix, $fallback);
    }

    private function announce(string $email, string $password, bool $generated): void
    {
        if (! $this->command) {
            return;
        }
        $this->command->info(
            $this->describe().' created'.($this->isProtected() ? ' and protected.' : '.')
        );
        $this->command->line('  email:    '.$email);
        if ($generated) {
            $this->command->line('  password: '.$password);
            $this->command->warn('  Shown once. Save it now, then change it after signing in.');
        } else {
            $this->command->line('  password: the value of '.$this->envPrefix().'_PASSWORD');
        }
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * What a real installation comes up with: the RBAC catalogue, the teaching
 * week, the academic structure, and a way in.
 *
 * This used to also create a faculty, four hundred students and a term's worth
 * of invented courses, so `php artisan migrate:fresh --seed` — the command
 * everybody reaches for — filled a live database with demo accounts that all
 * shared the password "password". That data now lives in `DemoDataSeeder` and
 * is asked for by name.
 *
 * Three accounts, because the work is split three ways and no one of them can
 * cover for another: an administrator can create accounts but cannot build a
 * timetable, a coordinator can build one but cannot create accounts, and senior
 * management can read what either of them produced without touching it.
 *
 * Running this twice is safe: permissions and roles are matched by code, and an
 * account that is already there is left alone.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);
        $this->call(ScheduleSettingsSeeder::class);
        $this->call(AcademicStructureSeeder::class);
        $this->call(AdminAccountSeeder::class);
        $this->call(CoordinatorAccountSeeder::class);
        $this->call(ManagementAccountSeeder::class);
    }
}

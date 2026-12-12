<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The world the test suite runs against.
 *
 * Tests need people to act as, rooms to book and courses to timetable, which a
 * real installation does not come with. They ask for this rather than for
 * `DatabaseSeeder`, so that what a live `migrate:fresh --seed` produces stays
 * honest: the three staff accounts and nothing else.
 */
class TestingSeeder extends Seeder
{
    public function run(): void
    {
        // The demo world first, so the staff accounts land in a real
        // department rather than nowhere.
        $this->call(RbacSeeder::class);
        $this->call(DemoDataSeeder::class);
        $this->call(AdminAccountSeeder::class);
        $this->call(CoordinatorAccountSeeder::class);
        $this->call(ManagementAccountSeeder::class);
    }
}

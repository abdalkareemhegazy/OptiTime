<?php

namespace Tests\Seeders;

use Database\Seeders\RolesAndAccountsSeeder;

/**
 * The roles and their permissions alone, for the tests: written exactly as an
 * installation's own seeder writes them (`RolesAndAccountsSeeder::writeRoles`),
 * without the accounts, since each test makes the people it acts as.
 *
 * Re-seeding is safe and repeatable: permissions are matched by code, and a
 * role keeps the name, colour and active flag an administrator gave it. Only
 * the grants are brought back into line.
 */
class RbacSeeder extends RolesAndAccountsSeeder
{
    public function run(): void
    {
        $this->writeRoles();
    }
}

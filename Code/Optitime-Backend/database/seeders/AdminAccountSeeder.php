<?php

namespace Database\Seeders;

/**
 * The account an installation is set up with.
 *
 * A fresh database has nobody in it and every screen is behind a sign-in, so
 * something has to create the first administrator. It is marked protected: it
 * cannot be deleted, switched off, or moved to another role, so an installation
 * can never be left with no way in. Its name, address and password remain its
 * owner's to change.
 *
 * It does not hold every permission — see `RbacSeeder::GRANTS` for what an
 * administrator operates and why the rest belongs to other roles.
 */
class AdminAccountSeeder extends StaffAccountSeeder
{
    protected function roleCode(): string
    {
        return 'admin';
    }

    protected function envPrefix(): string
    {
        return 'ADMIN';
    }

    protected function defaultEmail(): string
    {
        return 'admin@optitime.local';
    }

    protected function defaultName(): string
    {
        return 'مدير النظام';
    }

    protected function defaultNameEn(): string
    {
        return 'System Administrator';
    }

    protected function isProtected(): bool
    {
        return true;
    }

    protected function describe(): string
    {
        return 'Administrator';
    }
}

<?php

namespace Database\Seeders;

/**
 * The account that builds the timetable and keeps the resources.
 *
 * The administrator can create accounts but cannot schedule: generating,
 * editing and publishing a timetable, reviewing instructors' apologies and
 * make-ups, and managing rooms, courses, sections and equipment all sit with
 * the coordinator, and nothing else in the system can do them. An installation
 * with only an administrator can therefore be set up but not run, so this
 * account is seeded alongside it.
 *
 * Unlike the administrator it is not protected: it is an ordinary staff account
 * that an administrator can rename, move, switch off or replace as the post
 * changes hands.
 */
class CoordinatorAccountSeeder extends StaffAccountSeeder
{
    protected function roleCode(): string
    {
        return 'coordinator';
    }

    protected function envPrefix(): string
    {
        return 'COORDINATOR';
    }

    protected function defaultEmail(): string
    {
        return 'coordinator@optitime.local';
    }

    protected function defaultName(): string
    {
        return 'منسق الجداول والموارد';
    }

    protected function defaultNameEn(): string
    {
        return 'Schedule and Resource Coordinator';
    }

    protected function describe(): string
    {
        return 'Coordinator';
    }
}

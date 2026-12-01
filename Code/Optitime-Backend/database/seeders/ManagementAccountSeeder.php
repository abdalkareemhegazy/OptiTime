<?php

namespace Database\Seeders;

/**
 * The account senior management reads the institution through.
 *
 * It operates nothing. It holds no permission that creates, changes or deletes
 * anything at all: the six reports, the course catalogue and the list of terms,
 * all read-only. That is the point of the post — somebody has to be able to see
 * how hard the rooms and the staff are being worked without also being able to
 * move a lecture.
 *
 * Like the coordinator and unlike the administrator it is not protected: the
 * post changes hands, and an administrator can rename, move, switch off or
 * replace it.
 */
class ManagementAccountSeeder extends StaffAccountSeeder
{
    protected function roleCode(): string
    {
        return 'executive';
    }

    protected function envPrefix(): string
    {
        return 'MANAGEMENT';
    }

    protected function defaultEmail(): string
    {
        return 'management@optitime.local';
    }

    protected function defaultName(): string
    {
        return 'الإدارة العليا';
    }

    protected function defaultNameEn(): string
    {
        return 'Senior Management';
    }

    protected function describe(): string
    {
        return 'Senior management';
    }
}

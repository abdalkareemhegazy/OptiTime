<?php

namespace App\Enums;

enum UserType: string
{
    case Staff = 'staff';
    case Student = 'student';
    case Applicant = 'applicant';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}

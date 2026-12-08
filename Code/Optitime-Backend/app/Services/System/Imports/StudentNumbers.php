<?php

namespace App\Services\System\Imports;

use App\Models\Student;

/**
 * A new university number when none is given, in the format the students
 * screen has always used (`UNI-<year><4 digits>`). The plan's
 * `YYYY-DEPT-NNNN` sequence arrives with the student records phase.
 */
final class StudentNumbers
{
    public static function generate(): string
    {
        $year = (int) date('Y');
        for ($i = 0; $i < 50; $i++) {
            $candidate = 'UNI-'.$year.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            if (! Student::query()->where('university_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'UNI-'.$year.strtoupper(bin2hex(random_bytes(4)));
    }
}

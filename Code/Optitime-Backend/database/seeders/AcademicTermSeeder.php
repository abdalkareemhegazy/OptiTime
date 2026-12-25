<?php

namespace Database\Seeders;

use App\Enums\SemesterStatus;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Support\Calendar\TermCalendar;
use Illuminate\Database\Seeder;

/**
 * The academic year 2026/2027 and its first term, Fall 2026: the current one,
 * in the scheduling phase, so its timetable is the one being built and its
 * teachers' availability the one being given.
 *
 * Teachers give their week for a term, so availability cannot be written down
 * before a term exists. Made the way the calendar screen makes one: inside its
 * year, with both names, its phase recorded in its history. A term that is
 * already there (found by its code) is left in whatever phase it has reached.
 */
class AcademicTermSeeder extends Seeder
{
    public const TERM = [
        'code' => '2026-2027-f',
        'type' => 'fall',
        'name_ar' => 'الفصل الأول 2026/2027',
        'name_en' => 'Fall 2026',
        'start_date' => '2026-09-01',
        'end_date' => '2027-01-22',
        'classes_start_date' => '2026-09-06',
        'classes_end_date' => '2026-12-31',
    ];

    public function run(): void
    {
        $term = Semester::query()->where('code', self::TERM['code'])->first();
        $made = false;
        if (! $term) {
            $year = AcademicYear::forCode(TermCalendar::yearCodeFor(self::TERM['start_date']));
            $term = (new Semester)->fill(self::TERM + ['academic_year_id' => $year->id]);
            $term->transitionTo(SemesterStatus::Scheduling->value, 'semesters.seeded');
            $made = true;
        }

        // The current term, unless another one already is.
        if (! Semester::query()->where('is_active', true)->exists()) {
            $term->makeCurrent();
        }

        $this->command?->info(
            $made
                ? 'Academic term: 2026/2027 and Fall 2026 created, current, in the scheduling phase.'
                : 'Academic term: Fall 2026 already exists; left in its phase.'
        );
    }
}

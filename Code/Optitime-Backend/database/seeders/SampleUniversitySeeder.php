<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * A whole faculty ready to timetable, in one command.
 *
 *     php artisan migrate:fresh --seed --seeder=Database\\Seeders\\SampleUniversitySeeder
 *     php artisan db:seed --class=SampleUniversitySeeder
 *
 * Everything `DatabaseSeeder` gives a real installation — permissions, the
 * teaching week, the faculties, the three staff accounts — and on top of it the
 * campus divided between the colleges, a catalogue of courses with their
 * sections, the doctors and engineers who teach them, and the students reading
 * for them. Every one of those belongs to a college, which is what lets the
 * rooms, equipment, staff and student screens all group by one.
 *
 * It is kept apart from `DatabaseSeeder` on purpose. That one is what a live
 * installation comes up with, and a hundred and twenty-six invented people
 * sharing two passwords between them are not that; `TeachingStaffSeeder` and
 * `StudentBodySeeder` refuse to run outside local and testing for the same
 * reason.
 *
 * With the campus seeded too there is nothing left to fill in by hand: the
 * week can be generated the moment this finishes.
 */
class SampleUniversitySeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        $this->call(CampusSeeder::class);
        $this->call(CourseCatalogueSeeder::class);
        $this->call(TeachingStaffSeeder::class);
        $this->call(StudentBodySeeder::class);
    }
}

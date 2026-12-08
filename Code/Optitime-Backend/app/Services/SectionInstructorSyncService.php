<?php

namespace App\Services;

use App\Models\CourseSection;
use Illuminate\Support\Facades\DB;

class SectionInstructorSyncService
{
    public function __construct(private CourseStructureService $structure) {}

    /**
     * Set a section's instructors and return the section with instructors loaded.
     *
     * This used to delete every assignment and recreate them, which cascaded to
     * every lecture placed for the section and to the students' marks on them,
     * even when the list had not changed. It now changes only what differs, and
     * refuses to remove teachers whose lectures are published or graded.
     *
     * @param  list<string>  $instructorIds
     */
    public function sync(string $sectionId, array $instructorIds): CourseSection
    {
        $section = CourseSection::query()->findOrFail($sectionId);

        DB::transaction(fn () => $this->structure->syncInstructors($section, $instructorIds));

        return CourseSection::query()->with('instructors')->findOrFail($sectionId);
    }
}

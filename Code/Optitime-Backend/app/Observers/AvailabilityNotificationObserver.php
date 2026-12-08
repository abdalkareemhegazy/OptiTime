<?php

namespace App\Observers;

use App\Models\InstructorAvailabilityCell;
use App\Models\InstructorAvailabilityProfile;
use App\Services\SystemNotifier;

class AvailabilityNotificationObserver
{
    public function saved(InstructorAvailabilityCell $cell): void
    {
        $this->changed($cell);
    }

    public function deleted(InstructorAvailabilityCell $cell): void
    {
        $this->changed($cell);
    }

    private function changed(InstructorAvailabilityCell $cell): void
    {
        if (! SystemNotifier::observersEnabled()) {
            return;
        }
        $instructorId = InstructorAvailabilityProfile::query()
            ->whereKey($cell->availability_profile_id)
            ->value('instructor_id');
        if ($instructorId !== null) {
            app(SystemNotifier::class)->availabilityChanged((string) $instructorId);
        }
    }
}

<?php

namespace App\Observers;

use App\Models\CourseSectionInstructor;
use App\Services\SystemNotifier;

class SectionAssignmentNotificationObserver
{
    public function created(CourseSectionInstructor $assignment): void
    {
        if (SystemNotifier::observersEnabled()) {
            app(SystemNotifier::class)->sectionAssigned($assignment);
        }
    }
}

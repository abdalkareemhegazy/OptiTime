<?php

namespace App\Observers;

use App\Models\Semester;
use App\Services\SystemNotifier;

class SemesterNotificationObserver
{
    public function saved(Semester $semester): void
    {
        if (! SystemNotifier::observersEnabled() || ! $semester->is_active) {
            return;
        }
        if ($semester->wasRecentlyCreated || $semester->wasChanged('is_active')) {
            app(SystemNotifier::class)->semesterActivated($semester);
        }
    }
}

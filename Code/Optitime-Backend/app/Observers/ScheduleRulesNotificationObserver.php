<?php

namespace App\Observers;

use App\Services\SystemNotifier;
use Illuminate\Database\Eloquent\Model;

/**
 * Registered on the schedule settings model and its child tables (study
 * days, breaks, constraints, load ranges, room rules). Notices are deduped.
 */
class ScheduleRulesNotificationObserver
{
    public function saved(Model $model): void
    {
        $this->changed();
    }

    public function deleted(Model $model): void
    {
        $this->changed();
    }

    private function changed(): void
    {
        if (SystemNotifier::observersEnabled()) {
            app(SystemNotifier::class)->scheduleSettingsChanged();
        }
    }
}

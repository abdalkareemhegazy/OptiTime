<?php

namespace App\Providers;

use App\Models\CourseSectionInstructor;
use App\Models\InstructorAvailabilityCell;
use App\Models\Room;
use App\Models\ScheduleSetting;
use App\Models\ScheduleSettingBreakTime;
use App\Models\ScheduleSettingConstraint;
use App\Models\ScheduleSettingLoadRange;
use App\Models\ScheduleSettingRoomConstraint;
use App\Models\ScheduleSettingStudyDay;
use App\Models\Semester;
use App\Models\User;
use App\Observers\AvailabilityNotificationObserver;
use App\Observers\RoomNotificationObserver;
use App\Observers\ScheduleRulesNotificationObserver;
use App\Observers\SectionAssignmentNotificationObserver;
use App\Observers\SemesterNotificationObserver;
use App\Observers\UserNotificationObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One instance per request, so settings are read from the store once.
        $this->app->singleton(\App\Services\System\SettingsService::class);
        $this->app->singleton(\App\Services\System\MaintenanceMode::class);
    }

    public function boot(): void
    {
        // System-wide notifications: react to the data changing, whichever
        // controller or flow changed it.
        User::observe(UserNotificationObserver::class);
        Semester::observe(SemesterNotificationObserver::class);
        Room::observe(RoomNotificationObserver::class);
        CourseSectionInstructor::observe(SectionAssignmentNotificationObserver::class);
        InstructorAvailabilityCell::observe(AvailabilityNotificationObserver::class);

        foreach ([
            ScheduleSetting::class,
            ScheduleSettingStudyDay::class,
            ScheduleSettingBreakTime::class,
            ScheduleSettingConstraint::class,
            ScheduleSettingLoadRange::class,
            ScheduleSettingRoomConstraint::class,
        ] as $model) {
            $model::observe(ScheduleRulesNotificationObserver::class);
        }
    }
}

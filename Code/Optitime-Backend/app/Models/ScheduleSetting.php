<?php

namespace App\Models;

use App\Scheduling\DayMapping;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduleSetting extends Model
{
    use HasUuids;

    protected $table = 'schedule_settings';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'day_start', 'day_end', 'step_minutes', 'gap_minutes',
        'max_daily_lectures', 'capacity_threshold',
    ];

    public function constraints(): HasMany
    {
        return $this->hasMany(ScheduleSettingConstraint::class, 'schedule_setting_id');
    }

    public function roomConstraints(): HasMany
    {
        return $this->hasMany(ScheduleSettingRoomConstraint::class, 'schedule_setting_id');
    }

    /**
     * The study days in calendar order.
     *
     * Without an order they came back in whatever order the rows happened to
     * be stored — Monday, Sunday, Thursday, Tuesday, Wednesday — and every
     * screen and the generator itself took that as the week. The generator
     * breaks ties by the first day it is given, so the last day in that list
     * was filled last, every time.
     */
    public function studyDays(): HasMany
    {
        $cases = collect(DayMapping::WEEK)
            ->map(fn (string $day, int $index) => "WHEN '{$day}' THEN {$index}")
            ->implode(' ');

        return $this->hasMany(ScheduleSettingStudyDay::class, 'schedule_setting_id')
            ->orderByRaw("CASE day_value {$cases} ELSE 99 END");
    }

    public function breakTimes(): HasMany
    {
        return $this->hasMany(ScheduleSettingBreakTime::class, 'schedule_setting_id');
    }

    public function loadRanges(): HasMany
    {
        return $this->hasMany(ScheduleSettingLoadRange::class, 'schedule_setting_id');
    }
}

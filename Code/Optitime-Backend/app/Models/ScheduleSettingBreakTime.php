<?php

namespace App\Models;

use App\Observers\ScheduleRulesNotificationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy([ScheduleRulesNotificationObserver::class])]
class ScheduleSettingBreakTime extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'schedule_setting_id',
        'break_key',
        'start_time',
        'end_time',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];
}

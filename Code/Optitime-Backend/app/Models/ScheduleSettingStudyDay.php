<?php

namespace App\Models;

use App\Observers\ScheduleRulesNotificationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy([ScheduleRulesNotificationObserver::class])]
class ScheduleSettingStudyDay extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'schedule_setting_id',
        'day_value',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];
}

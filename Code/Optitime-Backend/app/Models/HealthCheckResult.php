<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One run of one health check, kept for 30 days (App\Services\System\HealthChecker). */
class HealthCheckResult extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['check_name', 'status', 'message', 'meta', 'created_at'];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];
}

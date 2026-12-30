<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One generation run, asked for from the board and run by the worker: what it
 * was asked, how far it is, and what it came to (Phase 6, step 7: the run's
 * own figures, kept beside it so runs can be listed and compared).
 */
class ScheduleGenerationJob extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'requested_by_user_id',
        'status',
        'algorithm',
        'semester_id',
        'request_payload',
        'result_payload',
        'error_message',
        'progress',
        'queued_at',
        'started_at',
        'finished_at',
        'faculty_id',
        'department_id',
        'mode',
        'relaxed_rule',
        'phase',
        'best_objective',
        'objective_value',
        'hard_violations',
        'placed_count',
        'unplaced_count',
        'bent_count',
        'stats',
    ];

    protected $casts = [
        'request_payload' => 'array',
        'result_payload' => 'array',
        'stats' => 'array',
        'progress' => 'integer',
        'best_objective' => 'float',
        'objective_value' => 'float',
        'hard_violations' => 'integer',
        'placed_count' => 'integer',
        'unplaced_count' => 'integer',
        'bent_count' => 'integer',
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a term's dated sittings stand (Phase 6, step 9): when they were last
 * laid and from which date, what that changed, and the date from which they
 * need laying again (a version published, a holiday added). One per term.
 */
class ClassSessionBuild extends Model
{
    use HasUuids;

    protected $table = 'class_session_builds';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['semester_id', 'stale_from', 'built_at', 'built_from', 'counts', 'took_ms', 'failed_at', 'error'];

    protected $casts = [
        'stale_from' => 'date',
        'built_at' => 'datetime',
        'built_from' => 'date',
        'counts' => 'array',
        'took_ms' => 'integer',
        'failed_at' => 'datetime',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }
}

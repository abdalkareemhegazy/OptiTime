<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One bulk import from a spreadsheet (plan: `imports`).
 *
 * uploaded → (mapping) → validated → importing → completed | failed;
 * cancelled from any step before importing.
 */
class Import extends Model
{
    use HasUuids;

    public const UPLOADED = 'uploaded';

    public const VALIDATED = 'validated';

    public const IMPORTING = 'importing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    /** At most this many row errors are kept; the counts are always exact. */
    public const MAX_ERRORS = 1000;

    protected $fillable = [
        'number',
        'type',
        'file_id',
        'status',
        'headers',
        'column_mapping',
        'options',
        'total_rows',
        'valid_rows',
        'imported_rows',
        'updated_rows',
        'skipped_rows',
        'failed_rows',
        'errors',
        'context_type',
        'context_id',
        'created_by',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'headers' => 'array',
        'column_mapping' => 'array',
        'options' => 'array',
        'errors' => 'array',
        'total_rows' => 'integer',
        'valid_rows' => 'integer',
        'imported_rows' => 'integer',
        'updated_rows' => 'integer',
        'skipped_rows' => 'integer',
        'failed_rows' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::UPLOADED, self::VALIDATED], true);
    }
}

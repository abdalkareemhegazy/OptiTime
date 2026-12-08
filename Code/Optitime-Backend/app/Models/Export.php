<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One generated download (plan: `exports`): queued → processing → ready | failed,
 * and expired once its keeping period ends.
 */
class Export extends Model
{
    use HasUuids;

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    protected $fillable = [
        'number',
        'type',
        'format',
        'params',
        'status',
        'file_id',
        'rows_count',
        'error',
        'created_by',
        'expires_at',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'params' => 'array',
        'rows_count' => 'integer',
        'expires_at' => 'datetime',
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

    public function isDownloadable(): bool
    {
        return $this->status === self::READY && $this->file_id !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}

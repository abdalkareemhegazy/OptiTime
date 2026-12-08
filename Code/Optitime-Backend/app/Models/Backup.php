<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A backup archive kept on the server (plan: `backups`).
 *
 * The archive holds the database as portable rows (and, on MySQL, an SQL dump
 * that the `mysql` client can load by hand) and/or the uploaded files. It is
 * encrypted at rest with the application key when the setting says so.
 */
class Backup extends Model
{
    use HasUuids;

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const TYPES = ['full', 'database', 'files'];

    /** Who or what asked for it. */
    public const TRIGGERS = ['manual', 'scheduled', 'pre_restore', 'legacy'];

    protected $fillable = [
        'type',
        'trigger',
        'disk',
        'path',
        'file_name',
        'size_bytes',
        'checksum_sha256',
        'is_encrypted',
        'status',
        'initiated_by',
        'meta',
        'started_at',
        'finished_at',
        'error',
    ];

    protected $hidden = ['path', 'disk'];

    protected $casts = [
        'size_bytes' => 'integer',
        'is_encrypted' => 'boolean',
        'meta' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function restores(): HasMany
    {
        return $this->hasMany(Restore::class);
    }

    /** Whether the archive is still on the server and can be downloaded or restored. */
    public function isAvailable(): bool
    {
        return $this->status === self::COMPLETED && filled($this->path);
    }
}

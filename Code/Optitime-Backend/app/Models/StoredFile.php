<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An uploaded or generated file (plan: `files`).
 *
 * The bytes live on the local disk under `files/`; this row says what they
 * are, who put them there, what they belong to, and whether they have been
 * checked. They are only ever handed out through a short-lived signed link.
 */
class StoredFile extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'files';

    public const SCAN_PENDING = 'pending';

    public const SCAN_CLEAN = 'clean';

    public const SCAN_SKIPPED = 'skipped';

    protected $fillable = [
        'disk',
        'path',
        'original_name',
        'extension',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'fileable_type',
        'fileable_id',
        'collection',
        'visibility',
        'scan_status',
        'uploaded_by',
    ];

    protected $hidden = ['disk', 'path'];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    public function fileable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored system setting. A setting without a row runs on the default the
 * catalogue gives it (App\Services\System\SettingsCatalogue).
 */
class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'group', 'value', 'type', 'is_public', 'updated_by'];

    protected $casts = [
        'value' => 'json',
        'is_public' => 'boolean',
    ];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

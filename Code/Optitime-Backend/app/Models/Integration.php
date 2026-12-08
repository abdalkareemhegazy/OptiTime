<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A system this one talks to: the mail server, an SMS gateway, the readers at
 * the doors.
 *
 * The settings hold passwords, so they are kept encrypted with the
 * application key and never leave the server as they are — the screen is shown
 * which fields are set, not what is in them.
 */
class Integration extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = [
        'key', 'driver', 'config_encrypted', 'is_enabled',
        'last_tested_at', 'last_test_result', 'last_test_message', 'updated_by',
    ];

    protected $hidden = ['config_encrypted'];

    protected $casts = [
        'is_enabled' => 'boolean',
        'last_tested_at' => 'datetime',
    ];

    /** @return array<string, mixed> */
    public function config(): array
    {
        $raw = (string) ($this->config_encrypted ?? '');
        if ($raw === '') {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($raw), true);

            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            // A row encrypted under a key this installation no longer has is
            // not readable, and pretending otherwise would hide the problem.
            return [];
        }
    }

    /** @param  array<string, mixed>  $config */
    public function setConfig(array $config): void
    {
        $this->config_encrypted = $config === []
            ? null
            : Crypt::encryptString(json_encode($config, JSON_UNESCAPED_UNICODE));
    }
}

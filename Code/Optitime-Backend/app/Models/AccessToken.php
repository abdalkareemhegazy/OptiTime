<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * A Sanctum token that knows which device holds it.
 *
 * Every sign-in issues one, so the list of an account's tokens is the list of
 * its signed-in devices: the security screen shows it and can end any of them.
 */
class AccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    protected $fillable = [
        'name',
        'token',
        'abilities',
        'ip_address',
        'user_agent',
        'impersonator_id',
        'expires_at',
    ];

    protected $hidden = [
        'token',
    ];
}

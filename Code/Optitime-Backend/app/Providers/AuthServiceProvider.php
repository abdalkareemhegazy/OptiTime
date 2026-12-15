<?php

namespace App\Providers;

use App\Models\AccessToken;
use App\Services\System\SettingsService;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [];

    public function boot(): void
    {
        $this->registerPolicies();

        // Every token is a signed-in device with its address and browser.
        Sanctum::usePersonalAccessTokenModel(AccessToken::class);

        // A device left unused for too long is signed out: its token stops
        // working, and the next request is answered AUTH_TOKEN_EXPIRED.
        Sanctum::authenticateAccessTokensUsing(static function ($token, bool $isValid): bool {
            if (! $isValid) {
                return false;
            }

            $idleDays = (int) SettingsService::value('security.session_idle_days');
            if ($idleDays <= 0) {
                return true;
            }

            $lastSeen = $token->last_used_at ?? $token->created_at;

            return $lastSeen === null || $lastSeen->gt(now()->subDays($idleDays));
        });
    }
}

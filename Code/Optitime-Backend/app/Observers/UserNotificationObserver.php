<?php

namespace App\Observers;

use App\Models\User;
use App\Services\SystemNotifier;

class UserNotificationObserver
{
    public function created(User $user): void
    {
        if (SystemNotifier::observersEnabled()) {
            app(SystemNotifier::class)->accountCreated($user);
        }
    }

    public function updated(User $user): void
    {
        if (! SystemNotifier::observersEnabled()) {
            return;
        }
        if ($user->wasChanged('role_id')) {
            app(SystemNotifier::class)->roleChanged($user);
        }
        // Covers self-service changes, OTP resets and admin resets alike.
        if ($user->wasChanged('password_hash')) {
            app(SystemNotifier::class)->passwordChanged($user);
        }
    }
}

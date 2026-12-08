<?php

namespace App\Services\System;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Whether the system is closed for maintenance, and to whom.
 *
 * It is closed while the switch is on, or while "now" falls inside an announced
 * window (`starts_at` … `ends_at`). Before a window starts it is announced: the
 * interface shows a banner, and nobody is turned away yet. Accounts that manage
 * settings keep working through it, so the people doing the maintenance can
 * still reach the system they are maintaining.
 */
final class MaintenanceMode
{
    public const BYPASS_PERMISSION = 'settings.manage';

    public function __construct(private readonly SettingsService $settings) {}

    public static function instance(): self
    {
        return app(self::class);
    }

    public function isActive(?Carbon $at = null): bool
    {
        $at ??= now();
        if ((bool) $this->settings->get('maintenance.enabled')) {
            return true;
        }

        $starts = $this->time('maintenance.starts_at');
        $ends = $this->time('maintenance.ends_at');

        return $starts !== null && $starts->lte($at) && ($ends === null || $ends->gt($at));
    }

    /** An announced window that has not started yet. */
    public function isScheduled(?Carbon $at = null): bool
    {
        $at ??= now();
        $starts = $this->time('maintenance.starts_at');

        return ! $this->isActive($at) && $starts !== null && $starts->gt($at);
    }

    public function canBypass(?User $user): bool
    {
        return $user !== null && $user->canPermission(self::BYPASS_PERMISSION);
    }

    /** What the interface is told, signed in or not. */
    public function state(): array
    {
        return [
            'active' => $this->isActive(),
            'scheduled' => $this->isScheduled(),
            'enabled' => (bool) $this->settings->get('maintenance.enabled'),
            'starts_at' => $this->settings->get('maintenance.starts_at'),
            'ends_at' => $this->settings->get('maintenance.ends_at'),
            'message_ar' => (string) $this->settings->get('maintenance.message_ar'),
            'message_en' => (string) $this->settings->get('maintenance.message_en'),
        ];
    }

    /** Seconds until the expected end, for a `Retry-After` header. */
    public function retryAfterSeconds(): ?int
    {
        $ends = $this->time('maintenance.ends_at');

        return $ends && $ends->isFuture() ? (int) ceil(now()->diffInSeconds($ends)) : null;
    }

    private function time(string $key): ?Carbon
    {
        $value = $this->settings->get($key);

        return $value ? Carbon::parse((string) $value) : null;
    }
}

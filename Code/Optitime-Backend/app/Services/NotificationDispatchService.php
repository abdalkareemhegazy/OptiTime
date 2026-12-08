<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class NotificationDispatchService
{
    public function __construct(
        private FcmClient $fcmClient
    ) {}

    /**
     * Stores one notification per recipient (honouring their notification
     * settings) and pushes it to their devices.
     *
     * Never throws: a notification problem must not break the action that
     * triggered it.
     *
     * @param  array<int, string>  $userIds
     * @param  string|null  $dedupeKey  with $dedupeMinutes, skips recipients who already have
     *                                  an unread notification of this type and key in that window
     * @return int number of notifications stored
     */
    public function notifyUsers(
        array $userIds,
        string $title,
        string $message,
        string $type,
        string $priority = 'medium',
        array $payload = [],
        ?string $dedupeKey = null,
        int $dedupeMinutes = 0,
    ): int {
        try {
            return $this->dispatch($userIds, $title, $message, $type, $priority, $payload, $dedupeKey, $dedupeMinutes);
        } catch (\Throwable $e) {
            Log::error('Notification dispatch failed', ['type' => $type, 'message' => $e->getMessage()]);

            return 0;
        }
    }

    private function dispatch(
        array $userIds,
        string $title,
        string $message,
        string $type,
        string $priority,
        array $payload,
        ?string $dedupeKey,
        int $dedupeMinutes,
    ): int {
        $ids = array_values(array_unique(array_filter(array_map('strval', $userIds), fn ($v) => $v !== '')));
        if ($ids === []) {
            return 0;
        }

        $users = User::query()
            ->whereIn('id', $ids)
            ->with(['deviceTokens', 'settings'])
            ->get()
            ->filter(fn (User $user) => $this->userAllowsNotificationType($user, $type));

        if ($dedupeKey !== null && $dedupeMinutes > 0 && $users->isNotEmpty()) {
            $payload['dedupe_key'] = $dedupeKey;
            $alreadyNotified = AppNotification::query()
                ->whereIn('user_id', $users->pluck('id')->all())
                ->where('type', $type)
                ->where('is_read', false)
                ->where('created_at', '>=', now()->subMinutes($dedupeMinutes))
                ->where('payload->dedupe_key', $dedupeKey)
                ->pluck('user_id')
                ->map(fn ($id) => (string) $id)
                ->flip();
            $users = $users->reject(fn (User $user) => $alreadyNotified->has((string) $user->id));
        }

        if ($users->isEmpty()) {
            return 0;
        }

        // One multi-row insert instead of a query per recipient.
        $now = now();
        $encodedPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $rows = [];
        $pushes = [];
        $pushConfigured = $this->fcmClient->isConfigured();
        $content = $pushConfigured ? NotificationContent::forPush($type, $payload, $title, $message) : [];

        foreach ($users as $user) {
            $notificationId = 'notif_'.Str::uuid()->toString();
            $rows[] = [
                'id' => $notificationId,
                'user_id' => (string) $user->id,
                'title' => $title,
                'message' => $message,
                'type' => $type,
                'priority' => $priority,
                'payload' => $encodedPayload,
                'is_read' => false,
                'created_at' => $now,
            ];

            if (! $pushConfigured) {
                continue;
            }
            foreach ($user->deviceTokens as $device) {
                $token = (string) $device->fcm_token;
                // A device receives an event once, even if several recipients share it.
                if ($token === '' || isset($pushes[$token])) {
                    continue;
                }
                $pushes[$token] = $payload + $content + [
                    'title' => $title,
                    'body' => $message,
                    'notification_type' => $type,
                    'notification_id' => $notificationId,
                    'priority' => $priority,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            AppNotification::query()->insert($chunk);
        }

        if ($pushes !== []) {
            // In a web request, push after the response has been sent so the
            // user's action never waits on Firebase.
            if (app()->runningInConsole()) {
                $this->sendPushes($pushes);
            } else {
                app()->terminating(fn () => $this->sendPushes($pushes));
            }
        }

        return count($rows);
    }

    /**
     * @param  array<string, array<string, mixed>>  $pushes  keyed by device token
     */
    private function sendPushes(array $pushes): void
    {
        foreach ($pushes as $token => $data) {
            try {
                if ($this->fcmClient->send($token, $data) === FcmClient::INVALID) {
                    UserDeviceToken::query()->where('fcm_token_sha256', hash('sha256', $token))->delete();
                }
            } catch (\Throwable $e) {
                Log::warning('FCM push failed', ['message' => $e->getMessage()]);
            }
        }
    }

    private function userAllowsNotificationType(User $user, string $type): bool
    {
        $settings = $user->settings;
        if (! $settings) {
            return true;
        }

        $normalizedType = strtolower(trim($type));
        $rules = [
            // Coordinator-facing announcements.
            'lecture_request_submitted' => ['push_announcements'],
            'availability_updated' => ['push_announcements'],
            'schedule_settings_updated' => ['push_announcements'],
            'semester_activated' => ['push_announcements'],
            // Student/instructor urgent alerts.
            'lecture_request_reviewed' => ['push_system_alerts'],
            'grade_posted' => ['push_system_alerts'],
            'section_assigned' => ['push_system_alerts'],
            'room_unavailable' => ['push_system_alerts'],
            // Weekly schedule changes are considered both schedule updates and system alerts.
            'schedule_updated' => ['push_system_alerts', 'email_schedule_updates'],
            'schedule_published' => ['push_system_alerts', 'email_schedule_updates'],
            // Reserved for digest jobs when implemented.
            'weekly_digest' => ['weekly_digest'],
            // Account security and results the user explicitly asked for are
            // always delivered: account_created, role_changed, password_changed,
            // schedule_generation_completed, schedule_generation_failed.
        ];

        $requiredAny = $rules[$normalizedType] ?? null;
        if (! is_array($requiredAny) || $requiredAny === []) {
            return true;
        }

        foreach ($requiredAny as $key) {
            if ((bool) ($settings->{$key} ?? false)) {
                return true;
            }
        }

        return false;
    }
}

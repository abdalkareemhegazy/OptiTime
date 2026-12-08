<?php

namespace App\Services;

use App\Models\CourseSectionInstructor;
use App\Models\Instructor;
use App\Models\Room;
use App\Models\ScheduleGenerationJob;
use App\Models\Semester;
use App\Models\User;

/**
 * Notifications for events across the system (accounts, semesters, rooms,
 * teaching assignments, scheduling rules, availability, generation results).
 *
 * Stored text is English (as elsewhere in the API); the web app and pushes
 * localize by type + payload. Every method is safe to call from observers:
 * NotificationDispatchService never throws.
 */
final class SystemNotifier
{
    public function __construct(
        private NotificationDispatchService $dispatch
    ) {}

    /**
     * Observers stay quiet in console runs (seeders, artisan) unless enabled,
     * so seeding hundreds of users does not send hundreds of welcomes.
     */
    public static function observersEnabled(): bool
    {
        return ! app()->runningInConsole() || (bool) config('optitime.notifications.observers_in_console', false);
    }

    public function accountCreated(User $user): void
    {
        $this->dispatch->notifyUsers(
            [(string) $user->id],
            'Welcome to OptiTime',
            'Your account is ready. Explore your dashboard to get started.',
            'account_created',
            'low',
            ['route' => '/dashboard'],
        );
    }

    public function roleChanged(User $user): void
    {
        $role = $user->role()->first();
        $this->dispatch->notifyUsers(
            [(string) $user->id],
            'Your role was updated',
            'An administrator changed your role to '.($role?->name_en ?? $role?->code ?? '').'.',
            'role_changed',
            'high',
            [
                'route' => '/dashboard',
                'role_code' => (string) ($role?->code ?? ''),
                'role_name_en' => (string) ($role?->name_en ?? ''),
                'role_name_ar' => (string) ($role?->name_ar ?? ''),
            ],
        );
    }

    public function passwordChanged(User $user): void
    {
        $this->dispatch->notifyUsers(
            [(string) $user->id],
            'Your password was changed',
            "If this wasn't you, contact an administrator right away.",
            'password_changed',
            'high',
            ['route' => '/settings#security', 'changed_at' => now()->toIso8601String()],
        );
    }

    public function semesterActivated(Semester $semester): void
    {
        $recipients = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->whereIn('code', ['coordinator', 'instructor', 'student']))
            ->pluck('id')
            ->all();

        $this->dispatch->notifyUsers(
            $recipients,
            'New semester started',
            "{$semester->name} is now the active semester.",
            'semester_activated',
            'medium',
            ['route' => '/dashboard', 'semester_id' => (string) $semester->id, 'semester_name' => (string) $semester->name],
            'semester:'.$semester->id,
            24 * 60,
        );
    }

    public function roomUnavailable(Room $room): void
    {
        $this->dispatch->notifyUsers(
            $this->coordinatorIds(),
            'Room unavailable',
            trim(($room->name_en ?: $room->name_ar ?: 'A room').' is no longer available for scheduling.'),
            'room_unavailable',
            'high',
            [
                'route' => '/coordinator/weekly-schedule',
                'room_id' => (string) $room->id,
                'room_name' => (string) ($room->name_en ?: $room->name_ar ?: ''),
                'room_name_ar' => (string) ($room->name_ar ?: $room->name_en ?: ''),
                'status' => (string) $room->status,
            ],
            'room:'.$room->id,
            60,
        );
    }

    public function sectionAssigned(CourseSectionInstructor $assignment): void
    {
        $assignment->loadMissing(['instructor', 'section.course']);
        $userId = $assignment->instructor?->user_id;
        if ($userId === null) {
            return;
        }
        $course = $assignment->section?->course;

        $this->dispatch->notifyUsers(
            [(string) $userId],
            'New teaching assignment',
            'You were assigned to teach '.trim(($course?->code ?? '').' '.($course?->name_en ?? '')).'.',
            'section_assigned',
            'medium',
            [
                'route' => '/instructor/weekly-schedule',
                'course_code' => (string) ($course?->code ?? ''),
                'course_name' => (string) ($course?->name_en ?: $course?->name_ar ?: ''),
                'course_name_ar' => (string) ($course?->name_ar ?: $course?->name_en ?: ''),
                'section_name' => (string) ($assignment->section?->section_name ?? ''),
            ],
            // Re-saving a section's instructors recreates these rows; notify once a day at most.
            'assignment:'.$assignment->section_id.':'.$assignment->instructor_id,
            24 * 60,
        );
    }

    public function scheduleSettingsChanged(): void
    {
        $this->dispatch->notifyUsers(
            $this->coordinatorIds(),
            'Scheduling rules updated',
            'Study days, hours or constraints changed. Regenerate the timetable to apply them.',
            'schedule_settings_updated',
            'medium',
            ['route' => '/coordinator/weekly-schedule'],
            // A single save touches many rows; one notice per half hour is plenty.
            'schedule-settings',
            30,
        );
    }

    public function availabilityChanged(string $instructorId): void
    {
        $instructor = Instructor::query()->with('user')->find($instructorId);
        if ($instructor === null) {
            return;
        }
        $name = (string) ($instructor->user?->full_name ?? '');

        $this->dispatch->notifyUsers(
            $this->coordinatorIds(),
            'Availability updated',
            ($name !== '' ? $name : 'An instructor').' updated their teaching availability.',
            'availability_updated',
            'low',
            ['route' => '/coordinator/weekly-schedule', 'instructor_id' => $instructorId, 'instructor_name' => $name],
            // Availability is saved cell by cell; group a whole editing session.
            'availability:'.$instructorId,
            30,
        );
    }

    public function generationFinished(ScheduleGenerationJob $job, array $result, ?string $error = null): void
    {
        if ($job->requested_by_user_id === null) {
            return;
        }
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $success = (bool) ($result['success'] ?? false) && $error === null;
        $seconds = ($job->started_at && $job->finished_at) ? $job->finished_at->diffInSeconds($job->started_at) : null;

        $payload = [
            'route' => '/coordinator/weekly-schedule',
            'job_id' => (string) $job->id,
            'algorithm' => (string) $job->algorithm,
            'sessions' => is_array($result['sessions'] ?? null) ? count($result['sessions']) : 0,
            'hard_violations' => (int) ($meta['hard_violations'] ?? 0),
            'duration_seconds' => $seconds !== null ? abs((int) $seconds) : null,
        ];

        if ($success) {
            $this->dispatch->notifyUsers(
                [(string) $job->requested_by_user_id],
                'Schedule ready for review',
                'The generator finished. Open the weekly schedule to review and publish it.',
                'schedule_generation_completed',
                'high',
                $payload,
            );

            return;
        }

        $this->dispatch->notifyUsers(
            [(string) $job->requested_by_user_id],
            'Schedule generation failed',
            'The generator could not produce a valid timetable. Open the weekly schedule to see why.',
            'schedule_generation_failed',
            'high',
            $payload + ['reason' => (string) ($error ?? $result['reason'] ?? '')],
        );
    }

    /** @return list<string> */
    private function coordinatorIds(): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('code', 'coordinator'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }
}

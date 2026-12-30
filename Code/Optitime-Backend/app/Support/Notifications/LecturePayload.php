<?php

namespace App\Support\Notifications;

use App\Models\Room;
use App\Models\ScheduleSession;
use App\Scheduling\DayMapping;

/**
 * What every notice about a lecture carries, in both languages: the course,
 * the section, the teacher, the times, and the room the notice is about. The
 * web app words each notice from these (features/notifications), and pushes
 * word theirs from the same keys (App\Services\NotificationContent).
 */
final class LecturePayload
{
    /**
     * @param  Room|null  $room  the room to name; the lecture's own when none
     * @param  string  $roomLabel  what to call a room that no longer exists
     * @return array<string, mixed>
     */
    public static function of(ScheduleSession $session, ?Room $room = null, string $roomLabel = ''): array
    {
        $session->loadMissing(['room', 'courseOffering.course', 'sectionInstructor.section', 'sectionInstructor.instructor.user']);
        $course = $session->courseOffering?->course;
        $section = $session->sectionInstructor?->section;
        $teacher = $session->sectionInstructor?->instructor?->user;
        $room ??= $session->room;

        return [
            'room_code' => (string) ($room?->code ?? ''),
            'room_name' => (string) ($room?->name_en ?: $room?->name_ar ?: $roomLabel),
            'room_name_ar' => (string) ($room?->name_ar ?: $room?->name_en ?: $roomLabel),
            'course_code' => (string) ($course?->code ?? ''),
            'course_name' => (string) ($course?->name_en ?: $course?->name_ar ?: ''),
            'course_name_ar' => (string) ($course?->name_ar ?: $course?->name_en ?: ''),
            'section_name' => (string) ($section?->section_name ?? ''),
            'instructor_name' => (string) ($teacher?->name_en ?: $teacher?->full_name ?: ''),
            'instructor_name_ar' => (string) ($teacher?->full_name ?: ''),
            'schedule_session' => [
                'id' => (string) $session->id,
                'day_value' => (string) $session->day_value,
                'day_of_week' => DayMapping::toLong((string) $session->day_value),
                'start_time' => substr((string) $session->start_time, 0, 5),
                'end_time' => substr((string) $session->end_time, 0, 5),
                'room' => [
                    'id' => (string) ($room?->id ?? $session->room_id),
                    'code' => (string) ($room?->code ?? ''),
                    'name' => (string) ($room?->name_en ?: $room?->name_ar ?: ''),
                    'name_ar' => (string) ($room?->name_ar ?: $room?->name_en ?: ''),
                ],
                'course' => $course ? [
                    'id' => (string) $course->id,
                    'code' => (string) $course->code,
                    'name' => (string) ($course->name_en ?: $course->name_ar),
                    'name_ar' => (string) ($course->name_ar ?: $course->name_en),
                ] : null,
                'section' => $section ? [
                    'id' => (string) $section->id,
                    'section_name' => (string) $section->section_name,
                ] : null,
            ],
        ];
    }
}

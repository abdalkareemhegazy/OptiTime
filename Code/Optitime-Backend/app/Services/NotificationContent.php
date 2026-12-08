<?php

namespace App\Services;

/**
 * Bilingual title/body for push notifications.
 *
 * The web app localizes stored notifications itself (from type + payload),
 * but a push shown by the service worker cannot reach the app's translations,
 * so pushes carry English and Arabic text and the worker picks one.
 * Unknown types fall back to the English text they were stored with.
 */
final class NotificationContent
{
    private const STATUS_AR = [
        'pending' => 'قيد الانتظار',
        'approved' => 'مقبول',
        'accepted' => 'مقبول',
        'rejected' => 'مرفوض',
    ];

    /**
     * @return array{title_en:string,body_en:string,title_ar:string,body_ar:string}
     */
    public static function forPush(string $type, array $payload, string $titleEn, string $bodyEn): array
    {
        $course = self::courseLabel($payload, false);
        $courseAr = self::courseLabel($payload, true);
        $room = self::pick($payload, 'room_name', false);
        $roomAr = self::pick($payload, 'room_name', true);
        $semester = self::isolate((string) ($payload['semester_name'] ?? ''));
        $status = strtolower((string) ($payload['status'] ?? ''));
        $isStudentReview = isset($payload['schedule_session']) || isset($payload['lecture_request']);

        $templates = [
            'schedule_published' => [
                'New schedule published', 'A new published schedule is available for your classes.',
                'تم نشر جدول جديد', 'أصبح جدول جديد منشور متاحاً لمحاضراتك.',
            ],
            'schedule_updated' => [
                'Schedule updated', 'Your weekly schedule has been updated.',
                'تم تحديث الجدول', 'تم تحديث جدولك الأسبوعي.',
            ],
            'lecture_request_submitted' => [
                'New lecture request', 'An instructor submitted a lecture request that needs your review.',
                'طلب محاضرة جديد', 'قدّم أحد المدرّسين طلب محاضرة يحتاج إلى مراجعتك.',
            ],
            'lecture_request_reviewed' => $isStudentReview
                ? [
                    'Lecture change reviewed', "The coordinator reviewed a request for {$course}.",
                    'تمت مراجعة تعديل على محاضرة', "راجع المنسّق طلباً يخص {$courseAr}.",
                ]
                : [
                    'Lecture request reviewed', "Your lecture request is now {$status}.",
                    'تمت مراجعة طلب المحاضرة', 'أصبحت حالة طلب محاضرتك: '.(self::STATUS_AR[$status] ?? $status).'.',
                ],
            'grade_posted' => [
                'New grade posted', 'A new grade was posted for one of your courses.',
                'تم نشر درجة جديدة', 'نُشرت درجة جديدة في أحد مقرراتك.',
            ],
            'schedule_generation_completed' => [
                'Schedule ready for review', 'The generator finished. Open the weekly schedule to review and publish it.',
                'الجدول جاهز للمراجعة', 'أنهى المولّد عمله. افتح الجدول الأسبوعي لمراجعته ونشره.',
            ],
            'schedule_generation_failed' => [
                'Schedule generation failed', 'The generator could not produce a valid timetable. Open the weekly schedule to see why.',
                'فشل توليد الجدول', 'تعذر على المولّد إنتاج جدول صالح. افتح الجدول الأسبوعي لمعرفة السبب.',
            ],
            'availability_updated' => [
                'Availability updated', self::name($payload, false).' updated their teaching availability.',
                'تم تحديث التوفر', 'حدّث '.self::name($payload, true).' أوقات التدريس المتاحة.',
            ],
            'account_created' => [
                'Welcome to OptiTime', 'Your account is ready. Explore your dashboard to get started.',
                'مرحباً بك في OptiTime', 'حسابك جاهز. استكشف لوحة التحكم للبدء.',
            ],
            'role_changed' => [
                'Your role was updated', 'An administrator changed your role to '.((string) ($payload['role_name_en'] ?? '')).'.',
                'تم تحديث دورك', 'غيّر المسؤول دورك إلى '.self::isolate((string) (($payload['role_name_ar'] ?? '') ?: ($payload['role_name_en'] ?? ''))).'.',
            ],
            'password_changed' => [
                'Your password was changed', "If this wasn't you, contact an administrator right away.",
                'تم تغيير كلمة المرور', 'إن لم تكن أنت من قام بذلك، تواصل مع المسؤول فوراً.',
            ],
            'semester_activated' => [
                'New semester started', "{$semester} is now the active semester.",
                'بدأ فصل دراسي جديد', "أصبح {$semester} الفصل الدراسي النشط.",
            ],
            'section_assigned' => [
                'New teaching assignment', "You were assigned to teach {$course}.",
                'تكليف تدريسي جديد', "تم تكليفك بتدريس {$courseAr}.",
            ],
            'room_unavailable' => [
                'Room unavailable', "{$room} is no longer available for scheduling.",
                'قاعة غير متاحة', "لم تعد {$roomAr} متاحة للجدولة.",
            ],
            'schedule_settings_updated' => [
                'Scheduling rules updated', 'Study days, hours or constraints changed. Regenerate the timetable to apply them.',
                'تم تحديث قواعد الجدولة', 'تغيّرت أيام الدراسة أو الساعات أو القيود. أعد توليد الجدول لتطبيقها.',
            ],
        ];

        [$tEn, $bEn, $tAr, $bAr] = $templates[$type] ?? [$titleEn, $bodyEn, $titleEn, $bodyEn];

        return ['title_en' => $tEn, 'body_en' => $bEn, 'title_ar' => $tAr, 'body_ar' => $bAr];
    }

    private static function courseLabel(array $payload, bool $arabic): string
    {
        $session = is_array($payload['schedule_session'] ?? null) ? $payload['schedule_session'] : [];
        $course = is_array($session['course'] ?? null) ? $session['course'] : [];
        $code = (string) ($course['code'] ?? $payload['course_code'] ?? '');
        $name = (string) ($course['name'] ?? '') ?: self::pick($payload, 'course_name', $arabic, false);
        $label = trim($code.($code !== '' && $name !== '' ? ' — ' : '').$name);

        if ($label === '') {
            return $arabic ? 'مقررك' : 'your course';
        }

        return self::isolate($label);
    }

    private static function name(array $payload, bool $arabic): string
    {
        $name = trim((string) ($payload['instructor_name'] ?? ''));
        if ($name === '') {
            return $arabic ? 'أحد المدرّسين' : 'An instructor';
        }

        return self::isolate($name);
    }

    /** Prefers the "_ar" variant of a value for Arabic text, falling back to the plain one. */
    private static function pick(array $payload, string $key, bool $arabic, bool $isolated = true): string
    {
        $value = trim((string) (($arabic ? ($payload[$key.'_ar'] ?? '') : '') ?: ($payload[$key] ?? '')));

        return $isolated ? self::isolate($value) : $value;
    }

    /**
     * Wraps a value in Unicode isolates so an English name or code inside an
     * Arabic sentence (or the reverse) cannot reorder the words around it.
     */
    private static function isolate(string $value): string
    {
        $value = trim($value);

        return $value === '' ? '' : "\u{2068}{$value}\u{2069}";
    }
}

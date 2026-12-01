<?php

namespace Database\Seeders;

/**
 * A readable Arabic and English name for every permission code.
 *
 * The API's permission list used to carry only the code, so anything other
 * than this installation's own roles screen had nothing to show a person but
 * "exam_grades.update". Names are composed from the thing and the verb, with
 * the codes that are not "verb a thing" written out whole.
 */
final class PermissionNames
{
    /** Codes whose name is not simply verb + thing: code => [ar, en]. */
    private const WHOLE = [
        'dashboard.view' => ['عرض لوحة البداية', 'View the home dashboard'],
        'profile.view' => ['عرض الملف الشخصي', 'View own profile'],
        'profile.update' => ['تعديل الملف الشخصي وكلمة المرور', 'Edit own profile and password'],
        'notifications.view' => ['عرض الإشعارات', 'View notifications'],
        'notifications.update' => ['إدارة الإشعارات وتفضيلاتها', 'Manage notifications and preferences'],
        'users.impersonate' => ['الدخول باسم مستخدم آخر', 'Sign in as another user'],
        'audit_logs.view' => ['عرض سجل التدقيق', 'View the audit trail'],
        'system_backups.create' => ['إنشاء نسخة احتياطية', 'Take a backup'],
        'system_backups.view' => ['عرض النسخ الاحتياطية وتنزيلها', 'View and download backups'],
        'system_backups.restore' => ['استعادة نسخة احتياطية', 'Restore a backup'],
        'system_backups.delete' => ['حذف نسخة احتياطية', 'Delete a backup'],
        'settings.view' => ['عرض إعدادات النظام', 'View system settings'],
        'settings.manage' => ['تعديل إعدادات النظام ووضع الصيانة', 'Change system settings and maintenance mode'],
        'system.health' => ['مراقبة صحة النظام والمهام الخلفية', 'Monitor system health and background work'],
        'imports.manage' => ['استخدام مركز الاستيراد', 'Use the import centre'],
        'integrations.manage' => ['إدارة التكاملات ومفاتيحها', 'Manage integrations and their keys'],
        'schedules.publish' => ['نشر الجدول الدراسي', 'Publish the timetable'],
        'schedule.generate' => ['توليد الجدول آلياً', 'Generate the timetable'],
        'instructor.schedule.view' => ['عرض جدولي التدريسي', 'View my teaching timetable'],
        'instructor.schedule.export' => ['تصدير جدولي التدريسي', 'Export my teaching timetable'],
        'instructor.requests.view' => ['عرض طلباتي على المحاضرات', 'View my lecture requests'],
        'instructor.requests.create' => ['تقديم طلب على محاضرة', 'Submit a lecture request'],
        'instructor.requests.update' => ['تعديل طلباتي على المحاضرات', 'Edit my lecture requests'],
        'instructor.requests.delete' => ['سحب طلباتي على المحاضرات', 'Withdraw my lecture requests'],
        'student.schedule.view' => ['عرض جدولي الدراسي', 'View my class timetable'],
        'student.schedule.export' => ['تصدير جدولي الدراسي', 'Export my class timetable'],
        'student.grades.view' => ['عرض درجاتي', 'View my grades'],
        'student.grades.export' => ['تصدير كشف درجاتي', 'Export my grade report'],
        'exam_grades.export' => ['تصدير كشوف العلامات', 'Export mark sheets'],
        'reports.classroom_occupancy' => ['تقرير إشغال القاعات', 'Classroom occupancy report'],
        'reports.lab_utilization' => ['تقرير استخدام المختبرات', 'Lab utilisation report'],
        'reports.study_hours' => ['تقرير توزيع الساعات الدراسية', 'Study-hours distribution report'],
        'reports.peak_periods' => ['تقرير أوقات الذروة', 'Peak periods report'],
        'reports.resource_utilization' => ['تقرير استخدام الموارد', 'Resource utilisation report'],
        'reports.compliance' => ['تقرير الالتزام بالقيود', 'Constraint compliance report'],
    ];

    /** The thing a code acts on: [ar, en]. */
    private const THINGS = [
        'roles' => ['الأدوار', 'roles'],
        'users' => ['المستخدمين', 'users'],
        'instructors' => ['أعضاء الهيئة التدريسية', 'instructors'],
        'faculties' => ['الكليات', 'faculties'],
        'departments' => ['الأقسام', 'departments'],
        'specializations' => ['الاختصاصات', 'specialisations'],
        'courses' => ['المقررات', 'courses'],
        'sections' => ['الشعب', 'sections'],
        'semesters' => ['الفصول الدراسية', 'semesters'],
        'rooms' => ['القاعات', 'rooms'],
        'resources' => ['الموارد', 'resources'],
        'schedule_settings' => ['إعدادات الجدولة', 'scheduling settings'],
        'schedules' => ['الجداول الدراسية', 'timetables'],
        'lecture_requests' => ['طلبات المحاضرات', 'lecture requests'],
        'instructor_availability' => ['أوقات التفرغ', 'availability'],
        'exam_sessions' => ['جلسات رصد العلامات', 'mark-entry sittings'],
        'exam_grades' => ['العلامات', 'marks'],
    ];

    /** The verb: [ar, en]. */
    private const VERBS = [
        'view' => ['عرض', 'View'],
        'create' => ['إنشاء', 'Create'],
        'update' => ['تعديل', 'Edit'],
        'delete' => ['حذف', 'Delete'],
        'export' => ['تصدير', 'Export'],
        'publish' => ['نشر', 'Publish'],
    ];

    /** @return array{0: string, 1: string} [ar, en] */
    public static function for(string $code): array
    {
        if (isset(self::WHOLE[$code])) {
            return self::WHOLE[$code];
        }

        $dot = strrpos($code, '.');
        $thing = $dot === false ? $code : substr($code, 0, $dot);
        $verb = $dot === false ? 'view' : substr($code, $dot + 1);

        [$thingAr, $thingEn] = self::THINGS[$thing] ?? [$thing, str_replace('_', ' ', $thing)];
        [$verbAr, $verbEn] = self::VERBS[$verb] ?? [$verb, ucfirst($verb)];

        return [$verbAr.' '.$thingAr, $verbEn.' '.$thingEn];
    }
}

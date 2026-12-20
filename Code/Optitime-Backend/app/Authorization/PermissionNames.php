<?php

namespace App\Authorization;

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
        'calendar.view' => ['عرض التقويم الأكاديمي والاشتراك فيه', 'View and subscribe to the academic calendar'],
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
        'ai.settings.manage' => ['إدارة الذكاء الاصطناعي: المزوّد ومفتاحه والميزات لكل دور والحصص', 'Manage AI: the provider and its key, features by role, and quotas'],
        'ai.usage.view' => ['تقرير استخدام الذكاء الاصطناعي وكلفته', 'AI usage and cost report'],
        // The regulations knowledge base (PAI, step 3).
        'regulations.view' => ['قراءة اللوائح النافذة والبحث فيها', 'Read and search the regulations in force'],
        'regulations.create' => ['رفع لائحة جديدة إلى قاعدة معرفة اللوائح', 'Upload a new regulation to the knowledge base'],
        'regulations.update' => ['تعديل اللوائح: بياناتها، ورفع إصدار جديد منها، وإيقاف إصدار أو إعادته', 'Edit regulations: their details, a new version, a version retired or restored'],
        'regulations.delete' => ['حذف لائحة كاملة أو أحد إصداراتها', 'Delete a regulation or one of its versions'],
        'schedules.publish' => ['نشر الجدول الدراسي', 'Publish the timetable'],
        'class_sessions.manage' => ['تغيير محاضرة في تاريخها: إلغاؤها ونقلها وتغيير قاعتها وتعويضها', 'Change a lecture on its date: call it off, move it, change its room, make it up'],
        // Substitutes for a teacher's lectures, and the leave that needs them (Phase 6, step 9, part 3).
        'substitutions.manage' => ['تكليف البدلاء بمحاضرات المدرسين الغائبين وتأكيدهم', 'Assign and confirm substitutes for absent teachers\' lectures'],
        'substitutions.view' => ['عرض المحاضرات التي تحتاج بديلاً ومن يغطيها', 'View the lectures that need a substitute, and who covers them'],
        // The teaching staff's weekly hours against their limits (Phase 6, step 10).
        'teaching_load.view' => ['الأعباء التدريسية: ساعات المدرسين الأسبوعية مقابل حدودها', 'Teaching loads: weekly hours of the teaching staff against their limits'],
        'hr.self' => ['طلب إجازة ومتابعة إجازاتي', 'Ask for leave and follow one\'s own leave'],
        'hr.leaves.approve_team' => ['الموافقة على إجازات مدرسي القسم أو الكلية ورفضها', 'Approve or refuse the leave of one\'s department or faculty teachers'],
        // The timetable's workflow (Phase 6, step 5).
        'schedules.submit' => ['إرسال الجدول للاعتماد وسحبه', 'Submit the timetable for approval, and withdraw it'],
        'schedules.review' => ['مراجعة الجداول المرسلة وإرجاعها بملاحظات', 'Review submitted timetables, and return them with comments'],
        'schedules.approve' => ['اعتماد الجدول الدراسي', 'Approve the timetable'],
        'study_plans.activate' => ['اعتماد الخطط الدراسية وأرشفتها', 'Approve and archive study plans'],
        'faculties.appoint' => ['تسمية عميد الكلية أو إعفاؤه', "Appoint or remove a faculty's dean"],
        'departments.appoint' => ['تسمية رئيس القسم أو إعفاؤه', "Appoint or remove a department's head"],
        'administrative_units.appoint' => ['تسمية مدير الوحدة الإدارية أو إعفاؤه', "Appoint or remove an administrative unit's manager"],
        // Equipment handed to somebody and taken back, and the stock-take: apart from editing it.
        'resources.lend' => ['إعارة الأجهزة والمعدات واستلامها', 'Lend equipment out and take it back'],
        'resources.count' => ['جرد الأجهزة والمعدات', 'Run stock-takes of equipment'],
        'maintenance_logs.view' => ['عرض بلاغات الصيانة', 'View maintenance reports'],
        'maintenance_logs.create' => ['الإبلاغ عن عطل في قاعة أو جهاز', 'Report a fault in a room or on equipment'],
        'maintenance_logs.update' => ['متابعة بلاغات الصيانة وإغلاقها', 'Work on and close maintenance reports'],
        'resource_requests.view' => ['عرض طلبات الموارد', 'View resource requests'],
        'resource_requests.review' => ['البت في طلبات الموارد', 'Review resource requests'],
        'rooms.occupancy' => ['إشغال القاعات: البحث عن قاعة شاغرة ومتابعة الاستخدام', 'Room occupancy: find free rooms and follow their use'],
        'room_reservations.view' => ['عرض حجوزات القاعات', 'View room bookings'],
        'room_reservations.create' => ['حجز قاعة', 'Book a room'],
        'room_reservations.manage' => ['تأكيد حجوزات القاعات وإدارتها والحجز للمؤسسة وللزملاء', 'Confirm and manage room bookings, and reserve rooms for the institution or a colleague'],
        'semesters.transition' => ['نقل الفصل الدراسي بين مراحله', 'Move a semester from one phase to another'],
        'semester_windows.create' => ['إضافة نافذة زمنية لفصل', 'Add a semester window'],
        'semester_windows.update' => ['تعديل النوافذ الزمنية', 'Edit semester windows'],
        'semester_windows.delete' => ['حذف نافذة زمنية', 'Delete a semester window'],
        'priority_groups.update' => ['ترتيب أدوار الطلبة في التسجيل', 'Set the order students register in'],
        'schedule.generate' => ['توليد الجدول آلياً', 'Generate the timetable'],
        'instructor.schedule.view' => ['عرض جدولي التدريسي', 'View my teaching timetable'],
        'instructor.schedule.export' => ['تصدير جدولي التدريسي', 'Export my teaching timetable'],
        'instructor.requests.view' => ['عرض طلباتي على المحاضرات', 'View my lecture requests'],
        'instructor.requests.create' => ['تقديم طلب على محاضرة', 'Submit a lecture request'],
        'instructor.requests.update' => ['تعديل طلباتي على المحاضرات', 'Edit my lecture requests'],
        'instructor.requests.delete' => ['سحب طلباتي على المحاضرات', 'Withdraw my lecture requests'],
        'instructor.room_reports.view' => ['عرض بلاغاتي عن قاعات محاضراتي', 'View my reports on the rooms I teach in'],
        'instructor.room_reports.create' => ['الإبلاغ عن مشكلة في قاعة محاضرتي', 'Report a problem with the room of my lecture'],
        'instructor.resource_requests.view' => ['عرض طلباتي للموارد', 'View my resource requests'],
        'instructor.resource_requests.create' => ['طلب موارد لمحاضراتي', 'Request resources for my lectures'],
        'instructor.resource_requests.update' => ['تعديل طلباتي للموارد وسحبها', 'Edit and withdraw my resource requests'],
        'instructor.profile.update' => ['ساعاتي المكتبية ورغبتي في المقررات', 'My office hours and how much I would like each course'],
        'instructors.manage' => ['الملف التدريسي: الرتبة وحدود العبء والمقررات المؤهَّل لها', 'Teaching profile: rank, load limits and the courses each can teach'],
        'instructors.degrees' => ['شهادات المدرّسين: إدخالها وتعديلها في ملف المدرّس', "Teachers' degrees: enter and change them in a teacher's file"],
        'instructor_availability.overview' => ['متابعة أوقات تفرّغ المدرّسين لكل فصل', "Follow the teachers' availability for each term"],
        'instructor_availability.remind' => ['تذكير المدرّسين الذين لم يسلّموا أوقات تفرّغهم', 'Remind teachers who have not handed in their availability'],
        'offerings.view' => ['الاطلاع على طرح المقررات لكل فصل والطلب المتوقع', "View each term's course offerings and their expected demand"],
        'offerings.manage' => ['إعداد الطرح: تقدير الطلب وإضافة المقررات وتعديلها وإلغاؤها', 'Prepare the offerings: estimate the demand, add, adjust and cancel'],
        'offerings.confirm' => ['اعتماد أرقام الطرح وإعادة فتحها', "Confirm the offerings' figures, and reopen them"],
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
        'campuses' => ['الفروع', 'campuses'],
        'buildings' => ['المباني', 'buildings'],
        'faculties' => ['الكليات', 'faculties'],
        'departments' => ['الأقسام', 'departments'],
        'programs' => ['البرامج الأكاديمية', 'academic programmes'],
        'administrative_units' => ['الوحدات الإدارية', 'administrative units'],
        'specializations' => ['الاختصاصات', 'specialisations'],
        'courses' => ['المقررات', 'courses'],
        'sections' => ['الشعب', 'sections'],
        'semesters' => ['الفصول الدراسية', 'semesters'],
        'academic_years' => ['السنوات الدراسية', 'academic years'],
        'semester_windows' => ['النوافذ الزمنية للفصول', 'semester windows'],
        'holidays' => ['العطل', 'holidays'],
        'grading_schemes' => ['سلالم الدرجات', 'grading schemes'],
        'study_plans' => ['الخطط الدراسية', 'study plans'],
        'priority_groups' => ['مجموعات أولوية التسجيل', 'registration priority groups'],
        'rooms' => ['القاعات', 'rooms'],
        // v1's counted kit; since Phase 5, step 2, equipment unit by unit.
        'resources' => ['الأجهزة والمعدات', 'equipment'],
        'schedule_settings' => ['إعدادات الجدولة', 'scheduling settings'],
        'schedules' => ['الجداول الدراسية', 'timetables'],
        'lecture_requests' => ['طلبات المحاضرات', 'lecture requests'],
        'instructor_availability' => ['أوقات التفرغ', 'availability'],
        'exam_sessions' => ['جلسات رصد العلامات', 'mark-entry sittings'],
        'exam_grades' => ['العلامات', 'marks'],
        'assessment_components' => ['مكوّنات العلامة', 'grade components'],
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

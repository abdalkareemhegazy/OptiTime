<?php

namespace App\Authorization;

/**
 * The one place that says what the system can do and who may do it.
 *
 * Every permission code below is enforced by `EnsurePermission` on a route; a
 * code here that no route asks for can never be exercised, and a route asking
 * for a code that is not here can never be granted to anybody. `RbacCatalogueTest`
 * holds the two sides together, so this file cannot drift from the router.
 *
 * There is one code per thing, not one per role. A `coordinator_rooms` family
 * once sat beside `rooms` over the same unscoped tables; granting it told the
 * roles screen the coordinator managed rooms while no screen in their
 * navigation could open one. A second family is only worth having when it
 * guards genuinely different data.
 *
 * The migrations that grant new codes, and the screens that list them, read
 * it from here. Writing it to the database is a seeder's job; until the new
 * seeders are written, the tests' own `Tests\Seeders\RbacSeeder` does it.
 */
final class RbacCatalogue
{
    /**
     * Names and colours a system role starts life with: code => [ar, en, colour].
     *
     * The sixteen roles of the v2 plan. `management` became `executive` and
     * `exams` became `exam_officer` (a migration renames them in place).
     */
    public const PRESENTATION = [
        'admin' => ['مدير النظام', 'System admin', '#5a43f0'],
        'executive' => ['الإدارة العليا', 'Executive management', '#db2777'],
        'dean' => ['عميد الكلية', 'Dean', '#9333ea'],
        'department_head' => ['رئيس القسم', 'Head of department', '#2563eb'],
        'coordinator' => ['منسق الموارد', 'Resource coordinator', '#0891b2'],
        'academics_officer' => ['موظف الشؤون الأكاديمية', 'Academic affairs officer', '#4f46e5'],
        'exam_officer' => ['مديرية الامتحانات', 'Exams office', '#7c3aed'],
        'admission_officer' => ['موظف القبول والتسجيل', 'Admissions officer', '#0d9488'],
        'advisor' => ['المرشد الأكاديمي', 'Academic advisor', '#16a34a'],
        'instructor' => ['عضو هيئة تدريسية', 'Instructor', '#059669'],
        'student' => ['طالب', 'Student', '#d97706'],
        'applicant' => ['متقدم للقبول', 'Applicant', '#ca8a04'],
        'finance_officer' => ['موظف الشؤون المالية', 'Finance officer', '#15803d'],
        'hr_officer' => ['موظف شؤون العاملين', 'HR officer', '#be185d'],
        'librarian' => ['أمين المكتبة', 'Librarian', '#b45309'],
        'employee' => ['موظف', 'Employee', '#475569'],
    ];

    /**
     * The narrowest reach each role is meant for. An assignment may be that
     * narrow or wider: a dean can be given one faculty or all of them.
     */
    public const SCOPE_LEVELS = [
        'admin' => 'global',
        'executive' => 'global',
        'dean' => 'faculty',
        'department_head' => 'department',
        'coordinator' => 'faculty',
        'academics_officer' => 'global',
        'exam_officer' => 'global',
        'admission_officer' => 'global',
        'advisor' => 'department',
        'instructor' => 'self',
        'student' => 'self',
        'applicant' => 'self',
        'finance_officer' => 'global',
        'hr_officer' => 'global',
        'librarian' => 'global',
        'employee' => 'self',
    ];

    /**
     * Permissions whose use is sensitive enough that the roles screen marks
     * them, and whose routes ask the person to confirm who they are.
     */
    public const SENSITIVE = [
        'roles.update', 'roles.delete',
        'users.delete', 'users.impersonate',
        'system_backups.create', 'system_backups.restore', 'system_backups.delete',
        'settings.manage',
        'schedules.publish',
        // Naming a dean or a head gives them that role over the faculty or department.
        'faculties.appoint', 'departments.appoint',
        // The AI provider's key and what each role may use.
        'ai.settings.manage',
    ];

    /**
     * Codes a migration replaced, still accepted on their routes beside the
     * codes that replaced them, so the screens keep working on a database not
     * migrated yet. The migration deletes them, so once it has run nobody
     * holds them and they open nothing.
     *
     * - `ai.knowledge.manage`: split into `regulations.create`, `.update` and
     *   `.delete` (migration 2026_11_24_000100).
     */
    public const RETIRED = ['ai.knowledge.manage'];

    /**
     * Every permission the system enforces, grouped by the part it belongs to.
     *
     * @var array<string, array<int, string>>
     */
    public const CATALOGUE = [
        'core' => [
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
        ],
        'administration' => [
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'users.view', 'users.create', 'users.update', 'users.delete',
            'users.impersonate',
            'audit_logs.view',
        ],
        'system' => [
            'settings.view', 'settings.manage',
            'system.health',
            'system_backups.view', 'system_backups.create', 'system_backups.restore', 'system_backups.delete',
            'imports.manage',
            'integrations.manage',
        ],
        // The AI layer (phase PAI): its provider, key, switches by role and
        // quotas; and what it is used for and costs.
        'intelligence' => [
            'ai.settings.manage', 'ai.usage.view',
            // The regulations knowledge base (UC-106), on the roles screen as
            // any other thing: uploading a new regulation; editing one (its
            // details, a new version, a version retired or restored); deleting
            // one or a version. Reading them is everyone's (`regulations.view`).
            'regulations.create', 'regulations.update', 'regulations.delete',
        ],
        'organisation' => [
            'campuses.view', 'campuses.create', 'campuses.update', 'campuses.delete',
            'buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete',
            'faculties.view', 'faculties.create', 'faculties.update', 'faculties.delete',
            'departments.view', 'departments.create', 'departments.update', 'departments.delete',
            'programs.view', 'programs.create', 'programs.update', 'programs.delete',
            'administrative_units.view', 'administrative_units.create', 'administrative_units.update', 'administrative_units.delete',
            // Who leads each: a faculty's dean, a department's head, a unit's
            // manager. Apart from editing them, so the roles screen can give
            // one without the other.
            'faculties.appoint', 'departments.appoint', 'administrative_units.appoint',
            'specializations.view', 'specializations.create', 'specializations.update', 'specializations.delete',
        ],
        'catalogue' => [
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update', 'grading_schemes.delete',
            'study_plans.view', 'study_plans.create', 'study_plans.update', 'study_plans.delete', 'study_plans.activate',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'semesters.view', 'semesters.create', 'semesters.update', 'semesters.delete',
            'semesters.transition',
            'academic_years.view', 'academic_years.create', 'academic_years.update', 'academic_years.delete',
            'semester_windows.create', 'semester_windows.update', 'semester_windows.delete',
            'priority_groups.update',
            'holidays.create', 'holidays.update', 'holidays.delete',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete', 'rooms.occupancy',
            'resources.view', 'resources.create', 'resources.update', 'resources.delete', 'resources.lend', 'resources.count',
            'maintenance_logs.view', 'maintenance_logs.create', 'maintenance_logs.update',
            'resource_requests.view', 'resource_requests.review',
            'room_reservations.view', 'room_reservations.create', 'room_reservations.manage',
        ],
        'scheduling' => [
            // A term's offerings, with the students expected and the sections that takes (Phase 6, step 3).
            'offerings.view', 'offerings.manage', 'offerings.confirm',
            'schedule_settings.view', 'schedule_settings.update',
            'schedules.view', 'schedules.create', 'schedules.update', 'schedules.delete', 'schedules.publish',
            // The timetable's workflow (Phase 6, step 5): submitted after its
            // checklist, reviewed and returned with comments, approved.
            'schedules.submit', 'schedules.review', 'schedules.approve',
            'schedule.generate',
            'lecture_requests.view', 'lecture_requests.update',
            // A lecture changed on its date: called off, moved, another room, made up (Phase 6, step 9).
            'class_sessions.manage',
            // Each teacher's weekly hours against their limits, to balance the sections (step 10).
            'teaching_load.view',
            // Someone else teaching a lecture on its date: for a teacher on leave, or one who cannot come (step 9, part 3).
            'substitutions.view', 'substitutions.manage',
        ],
        // A person's own leave, and their manager's decision on it (the plan's HR,
        // grown in P17: leave types, balances and HR's own approval).
        'staff' => [
            'hr.self', 'hr.leaves.approve_team',
        ],
        'teaching' => [
            // Reading the teaching roster is not the same as reading the
            // account directory: a coordinator has to know who teaches what to
            // build a timetable, and has no business browsing students' and
            // administrators' accounts to find out.
            'instructors.view',
            // The teaching profile and the courses each can teach (Phase 6, step 1).
            'instructors.manage',
            // A teacher's degrees, entered as they are added or later.
            'instructors.degrees',
            // A week for a term is saved whole, so saving it is the one change (Phase 6, step 2).
            'instructor_availability.view', 'instructor_availability.update',
            // Who has given their availability for a term, and reminding who has not (Phase 6, step 2).
            'instructor_availability.overview', 'instructor_availability.remind',
            'instructor.schedule.view', 'instructor.schedule.export',
            'instructor.profile.update',
            'instructor.requests.view', 'instructor.requests.create', 'instructor.requests.update', 'instructor.requests.delete',
            'instructor.room_reports.view', 'instructor.room_reports.create',
            'instructor.resource_requests.view', 'instructor.resource_requests.create', 'instructor.resource_requests.update',
        ],
        'learning' => [
            'student.schedule.view', 'student.schedule.export',
            'student.grades.view', 'student.grades.export',
        ],
        'examinations' => [
            'exam_sessions.view', 'exam_sessions.update',
            'exam_grades.view', 'exam_grades.update', 'exam_grades.export',
            'assessment_components.update',
        ],
        'reporting' => [
            'reports.classroom_occupancy', 'reports.lab_utilization', 'reports.study_hours',
            'reports.peak_periods', 'reports.resource_utilization', 'reports.compliance',
        ],
    ];

    /**
     * What each role may do, written out rather than assumed.
     *
     * The administrator used to be handed every code there is, which put the
     * whole product in one account's sidebar: "my weekly schedule", "my lecture
     * requests", the exam mark sheets, the coordinator's board. Those endpoints
     * resolve the signed-in person's own instructor or student record and
     * `abort(403)` without one, so an administrator following those links
     * reached a forbidden page — a switch in the navigation that could only
     * fail. The rest belonged to somebody else's job.
     *
     * What is left is what an administrator actually operates: accounts and
     * roles, the organisation, the catalogue, the scheduling rules, the trail
     * and the backups. An administrator who needs one of the others can grant
     * it on the roles screen — they keep `roles.update`, and the grant is
     * recorded in the audit trail.
     *
     * @var array<string, array<int, string>>
     */
    public const GRANTS = [
        'admin' => [
            // The system administrator's own screens.
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            // Who may sign in, and what they may do.
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'users.view', 'users.create', 'users.update', 'users.delete',
            // To see a screen exactly as the person reporting a problem sees
            // it; every such session is marked and written to the trail.
            'users.impersonate',
            // The teachers, and the degrees of each, entered as they are added.
            'instructors.view', 'instructors.degrees',
            'audit_logs.view',
            // Running the installation: its settings, maintenance, health,
            // background work and backups, and bulk imports.
            'settings.view', 'settings.manage',
            'system.health',
            'system_backups.view', 'system_backups.create', 'system_backups.restore', 'system_backups.delete',
            'imports.manage',
            // Keys for the systems outside this one, and what this one talks to.
            'integrations.manage',
            // The AI layer: its provider and key, what each role may use, and what it costs.
            'ai.settings.manage', 'ai.usage.view',
            // The shape of the institution, and where it stands.
            'campuses.view', 'campuses.create', 'campuses.update', 'campuses.delete',
            'buildings.view', 'buildings.create', 'buildings.update', 'buildings.delete',
            'faculties.view', 'faculties.create', 'faculties.update', 'faculties.delete',
            'departments.view', 'departments.create', 'departments.update', 'departments.delete',
            // The degrees each department awards, and what each one takes.
            'programs.view', 'programs.create', 'programs.update', 'programs.delete',
            // The administrative side: the offices, who manages each, who works there.
            'administrative_units.view', 'administrative_units.create', 'administrative_units.update', 'administrative_units.delete',
            // Who leads each faculty, department and office.
            'faculties.appoint', 'departments.appoint', 'administrative_units.appoint',
            'specializations.view', 'specializations.create', 'specializations.update', 'specializations.delete',
            // What is taught, where, and when, and the calendar it happens in.
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update', 'grading_schemes.delete',
            // A programme's study plans are academic affairs' to write; the
            // administrator, who founds the programme, reads them.
            'study_plans.view',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'semesters.view', 'semesters.create', 'semesters.update', 'semesters.delete',
            'semesters.transition',
            'academic_years.view', 'academic_years.create', 'academic_years.update', 'academic_years.delete',
            'semester_windows.create', 'semester_windows.update', 'semester_windows.delete',
            'priority_groups.update',
            'holidays.create', 'holidays.update', 'holidays.delete',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete',
            // How hard the rooms are worked: occupancy, free rooms, the what-if.
            'rooms.occupancy',
            'resources.view', 'resources.create', 'resources.update', 'resources.delete', 'resources.lend', 'resources.count',
            // Which rooms and units are out of use, and why; the work itself is
            // the coordinator's.
            'maintenance_logs.view',
            // What teachers ask for, to read; answering is the coordinator's.
            'resource_requests.view',
            // Who has booked which room, to read; the coordinator manages them.
            'room_reservations.view',
            // The rules a timetable is generated under; building one is the
            // coordinator's work, not the administrator's.
            'schedule_settings.view', 'schedule_settings.update',
        ],
        'coordinator' => [
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'semesters.view', 'academic_years.view',
            // A timetable cannot be built, or even checked, without knowing
            // who teaches and what the institution is made of. Both are read
            // only: the coordinator schedules people, they do not hire them or
            // found departments. Without the roster the board could not resolve
            // a single session's instructor and reported every lecture in the
            // generated week as a conflict.
            'instructors.view',
            // When each teacher can teach this term, who has said so, and a
            // reminder to those who have not: the timetable is built from it.
            'instructor_availability.overview', 'instructor_availability.remind',
            // The term's offerings: the demand estimated from the study plans
            // and the earlier failures, adjusted; academic affairs confirms.
            'offerings.view', 'offerings.manage',
            'faculties.view',
            'departments.view',
            // Who a course is taught to: the offerings follow the programmes.
            'programs.view',
            'specializations.view',
            // A room is placed in a building, so the rooms screen needs the
            // list of them; which buildings exist is not the coordinator's call.
            'campuses.view', 'buildings.view',
            // The things a timetable is built out of. These used to be a
            // parallel coordinator_* family over the very same tables, which
            // meant the roles screen promised the coordinator rooms and courses
            // while nothing in their navigation could reach either.
            'resources.view', 'resources.create', 'resources.update', 'resources.delete', 'resources.lend', 'resources.count',
            // Faults in the rooms and equipment they keep: reported, worked on, closed.
            'maintenance_logs.view', 'maintenance_logs.create', 'maintenance_logs.update',
            // Labs, rooms and devices teachers ask for: approved, refused, handed over.
            'resource_requests.view', 'resource_requests.review',
            // Room bookings: approving and managing everyone's, and reserving
            // rooms for the institution or on a colleague's behalf (not in
            // their own name: booking for oneself is the staff's self-service).
            'room_reservations.view', 'room_reservations.manage',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete',
            // The rooms' occupancy, the free-room search, what closing a building would do.
            'rooms.occupancy',
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            // The plans their timetables will follow, to read.
            'study_plans.view',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            // They build a timetable's versions and submit them; approving and
            // publishing is academic affairs' (proposal: R/A academics officer).
            'schedules.view', 'schedules.create', 'schedules.update', 'schedules.delete', 'schedules.submit',
            'schedule.generate',
            'lecture_requests.view', 'lecture_requests.update',
            // The term lived through: a lecture called off, moved, put in another
            // room or made up on its date (Phase 6, step 9).
            'class_sessions.manage',
            // …or given by a substitute while its teacher is on leave (step 9, part 3).
            'substitutions.view', 'substitutions.manage',
            // Each teacher's weekly hours against their limits, to share the sections out
            // (step 10; the grant migration gave it to installations already running).
            'teaching_load.view',
            // Rooms and courses arrive in spreadsheets at the start of a term;
            // the import centre offers only the kinds this role may create.
            'imports.manage',
        ],
        'instructor' => [
            ...self::BOOKING,
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'instructor_availability.view', 'instructor_availability.update',
            'instructor.schedule.view', 'instructor.schedule.export',
            'instructor.requests.view', 'instructor.requests.create', 'instructor.requests.update', 'instructor.requests.delete',
            // The teacher standing in a room that fails reports it on the
            // lecture, and reads what the coordinator decided.
            'instructor.room_reports.view', 'instructor.room_reports.create',
            // What a lecture needs beyond its room: a lab, laptops, a microphone.
            'instructor.resource_requests.view', 'instructor.resource_requests.create', 'instructor.resource_requests.update',
            // Their office hours, and how much they would like each course they can teach.
            'instructor.profile.update',
            // Their own leave: asked for, followed, withdrawn (step 9, part 3).
            'hr.self',
        ],
        'student' => [
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'student.schedule.view', 'student.schedule.export',
            'student.grades.view', 'student.grades.export',
        ],
        // Senior management reads the institution and changes none of it, so
        // it books no rooms either (ManagementAccountTest).
        'executive' => [
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'courses.view', 'study_plans.view',
            'semesters.view', 'academic_years.view',
            'reports.classroom_occupancy', 'reports.lab_utilization', 'reports.study_hours',
            'reports.peak_periods', 'reports.resource_utilization', 'reports.compliance',
            // How hard the rooms are worked, read from the occupancy ledger.
            'rooms.occupancy',
            // How the teaching is shared among the staff (step 10).
            'teaching_load.view',
            // What the AI layer is used for, and what it costs.
            'ai.usage.view',
        ],
        'exam_officer' => [
            ...self::BOOKING,
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'exam_sessions.view', 'exam_sessions.update',
            'exam_grades.view', 'exam_grades.update', 'exam_grades.export',
            // What each subject's grade is made of, and the scale the letters
            // they enter come from.
            'assessment_components.update',
            'grading_schemes.view',
            // The calendar they work in: the exams phase is theirs.
            'semesters.view', 'academic_years.view',
        ],
        // The roles below arrived with the v2 plan. Each starts with what
        // every account has; its own screens are granted in the phase that
        // builds them, scoped to its faculty or department, so that no grant
        // points at a screen that does not exist yet or that would show it
        // another faculty's data.
        'academics_officer' => [
            ...self::BOOKING,
            'dashboard.view', 'calendar.view', 'regulations.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            // Institution-wide by definition, so the unscoped read-only
            // screens are already the right ones.
            'campuses.view', 'buildings.view',
            'faculties.view', 'departments.view',
            // They keep each programme's regulations — hours, length, the
            // hours each year begins at — which its study plans hang from.
            // Founding or closing a programme stays with the administrator.
            'programs.view', 'programs.update',
            // The university's regulations in the knowledge base the assistant
            // answers from: uploading, editing (details, versions, effective
            // dates, retirement) and deleting them (UC-106).
            'regulations.create', 'regulations.update', 'regulations.delete',
            // The courses themselves (proposal: "managing the courses and
            // their prerequisites"): what each is, its credit and category,
            // and its archiving. The coordinator keeps them for the sections.
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            // Each programme's study plans (proposal: "define the study plans
            // of each programme"): drafted, approved and retired here.
            'study_plans.view', 'study_plans.create', 'study_plans.update', 'study_plans.delete', 'study_plans.activate',
            'sections.view',
            // The course catalogue and equivalency tables from a spreadsheet;
            // each kind of import still needs its own permission.
            'imports.manage',
            // They run the academic year: its years and semesters, their
            // days, and each semester's move from one phase to the next.
            // Removing a year or a semester stays with the administrator.
            'semesters.view', 'semesters.create', 'semesters.update', 'semesters.transition',
            // The grading scales, per programme (proposal: academics officer),
            // and what each course's grade is made of.
            'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update', 'grading_schemes.delete',
            'assessment_components.update',
            'academic_years.view', 'academic_years.create', 'academic_years.update',
            // The windows each kind of work opens in, the order students
            // register in within the registration window, and the holidays.
            'semester_windows.create', 'semester_windows.update', 'semester_windows.delete',
            'priority_groups.update',
            'holidays.create', 'holidays.update', 'holidays.delete',
            // The timetables the coordinators submit: reviewed and returned
            // with comments on their lectures, approved and published
            // (proposal: "reviewing the timetables coming from the
            // coordinators, approving and publishing them").
            'schedules.view', 'schedules.review', 'schedules.approve', 'schedules.publish',
            // The teaching staff's academic profile — rank, degree, the hour
            // limits, the office — and the courses each can teach.
            'instructors.view', 'instructors.manage', 'instructors.degrees', 'specializations.view',
            // Who has given their availability for the term being planned.
            'instructor_availability.overview',
            // The offerings the coordinator prepares, and confirming their figures.
            'offerings.view', 'offerings.confirm',
            // Who stands in for the teachers on leave, institution-wide (step 9, part 3).
            'substitutions.view',
            // The teaching staff's weekly hours against their limits, institution-wide (step 10).
            'teaching_load.view',
        ],
        // A dean and a head are given their role over one faculty or one
        // department, and every permission below reaches only that far: the
        // lists they open show their own faculty or department and nothing
        // else, and a change outside it is refused (GEN_FORBIDDEN_SCOPE).
        // They oversee; the coordinator still builds the timetable and
        // decides the lecture requests.
        'dean' => [
            ...self::BOOKING,
            ...self::BASE,
            // Their faculty and its departments; they run the departments
            // (their details, and naming each one's head).
            'faculties.view', 'departments.view', 'departments.update', 'departments.appoint',
            // The degrees their departments award, to read: a programme's
            // regulations are set above the faculty.
            'programs.view', 'grading_schemes.view', 'study_plans.view',
            // The terms and the specializations are the whole institution's
            // reference data; the course screens read them to make sense.
            'semesters.view', 'academic_years.view', 'specializations.view',
            // What their faculty teaches, who teaches it, and when; and what
            // each of their teachers can teach.
            'courses.view', 'sections.view', 'instructors.view', 'schedules.view',
            'instructors.manage', 'instructors.degrees',
            // Their teachers' availability for a term, and reminding them.
            'instructor_availability.overview', 'instructor_availability.remind',
            // What their faculty offers in a term, and the demand behind it.
            'offerings.view',
            // What their teachers ask about their lectures, to follow; the
            // coordinator decides.
            'lecture_requests.view',
            // Their teachers' leave (a head's, too), decided; and who covers
            // their lectures meanwhile, which the coordinator arranges.
            'hr.leaves.approve_team', 'substitutions.view',
            // Their teachers' weekly hours against their limits (step 10).
            'teaching_load.view',
        ],
        'department_head' => [
            ...self::BOOKING,
            ...self::BASE,
            'faculties.view', 'departments.view', 'programs.view', 'grading_schemes.view', 'study_plans.view',
            'semesters.view', 'academic_years.view', 'specializations.view',
            'courses.view', 'sections.view', 'instructors.view', 'schedules.view',
            // What each teacher of the department can teach, and their profile.
            'instructors.manage', 'instructors.degrees',
            // Their teachers' availability for a term, and reminding them.
            'instructor_availability.overview', 'instructor_availability.remind',
            // What their department offers in a term, and the demand behind it.
            'offerings.view',
            'lecture_requests.view',
            // Their teachers' leave, decided; who covers their lectures meanwhile.
            'hr.leaves.approve_team', 'substitutions.view',
            // Their teachers' weekly hours against their limits (step 10).
            'teaching_load.view',
        ],
        'admission_officer' => [...self::BASE, ...self::BOOKING],
        'advisor' => [...self::BASE, ...self::BOOKING],
        'applicant' => self::BASE,
        'finance_officer' => [...self::BASE, ...self::BOOKING],
        // Staff are hired into units, and their leave goes to a unit's
        // manager; the rest of human resources arrives with its phase.
        'hr_officer' => [...self::BASE, 'administrative_units.view', ...self::BOOKING],
        'librarian' => [...self::BASE, ...self::BOOKING],
        'employee' => [...self::BASE, ...self::BOOKING],
    ];

    /**
     * Booking a room in one's own name: staff self-service (the proposal's
     * employee role "books rooms"), for the roles whose people teach or run
     * meetings. Students and applicants do not; the coordinator also manages.
     */
    public const BOOKING = ['room_reservations.create'];

    /** What every account holds: its home page, the calendar and the regulations, its profile, its notifications. */
    public const BASE = [
        'dashboard.view', 'calendar.view', 'regulations.view',
        'profile.view', 'profile.update',
        'notifications.view', 'notifications.update',
    ];

    /**
     * Every permission code, flat.
     *
     * @return array<int, string>
     */
    public static function codes(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::CATALOGUE))));
    }
}

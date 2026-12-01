<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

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
 * Re-seeding is safe and repeatable: permissions are matched by code, and a
 * role keeps the name, colour and active flag an administrator gave it. Only
 * the grants are brought back into line.
 */
class RbacSeeder extends Seeder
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
    ];

    /**
     * Every permission the system enforces, grouped by the part it belongs to.
     *
     * @var array<string, array<int, string>>
     */
    public const CATALOGUE = [
        'core' => [
            'dashboard.view',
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
        'organisation' => [
            'faculties.view', 'faculties.create', 'faculties.update', 'faculties.delete',
            'departments.view', 'departments.create', 'departments.update', 'departments.delete',
            'specializations.view', 'specializations.create', 'specializations.update', 'specializations.delete',
        ],
        'catalogue' => [
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'semesters.view', 'semesters.create', 'semesters.update', 'semesters.delete',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete',
            'resources.view', 'resources.create', 'resources.update', 'resources.delete',
        ],
        'scheduling' => [
            'schedule_settings.view', 'schedule_settings.create', 'schedule_settings.update', 'schedule_settings.delete',
            'schedules.view', 'schedules.create', 'schedules.update', 'schedules.delete', 'schedules.publish',
            'schedule.generate',
            'lecture_requests.view', 'lecture_requests.update',
        ],
        'teaching' => [
            // Reading the teaching roster is not the same as reading the
            // account directory: a coordinator has to know who teaches what to
            // build a timetable, and has no business browsing students' and
            // administrators' accounts to find out.
            'instructors.view',
            'instructor_availability.view', 'instructor_availability.create', 'instructor_availability.update', 'instructor_availability.delete',
            'instructor.schedule.view', 'instructor.schedule.export',
            'instructor.requests.view', 'instructor.requests.create', 'instructor.requests.update', 'instructor.requests.delete',
        ],
        'learning' => [
            'student.schedule.view', 'student.schedule.export',
            'student.grades.view', 'student.grades.export',
        ],
        'examinations' => [
            'exam_sessions.view', 'exam_sessions.update',
            'exam_grades.view', 'exam_grades.update', 'exam_grades.export',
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
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            // Who may sign in, and what they may do.
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'users.view', 'users.create', 'users.update', 'users.delete',
            // To see a screen exactly as the person reporting a problem sees
            // it; every such session is marked and written to the trail.
            'users.impersonate',
            'instructors.view',
            'audit_logs.view',
            // Running the installation: its settings, maintenance, health,
            // background work and backups, and bulk imports.
            'settings.view', 'settings.manage',
            'system.health',
            'system_backups.view', 'system_backups.create', 'system_backups.restore', 'system_backups.delete',
            'imports.manage',
            // Keys for the systems outside this one, and what this one talks to.
            'integrations.manage',
            // The shape of the institution.
            'faculties.view', 'faculties.create', 'faculties.update', 'faculties.delete',
            'departments.view', 'departments.create', 'departments.update', 'departments.delete',
            'specializations.view', 'specializations.create', 'specializations.update', 'specializations.delete',
            // What is taught, where, and when.
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'semesters.view', 'semesters.create', 'semesters.update', 'semesters.delete',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete',
            'resources.view', 'resources.create', 'resources.update', 'resources.delete',
            // The rules a timetable is generated under; building one is the
            // coordinator's work, not the administrator's.
            'schedule_settings.view', 'schedule_settings.create', 'schedule_settings.update', 'schedule_settings.delete',
        ],
        'coordinator' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'semesters.view',
            // A timetable cannot be built, or even checked, without knowing
            // who teaches and what the institution is made of. Both are read
            // only: the coordinator schedules people, they do not hire them or
            // found departments. Without the roster the board could not resolve
            // a single session's instructor and reported every lecture in the
            // generated week as a conflict.
            'instructors.view',
            'faculties.view',
            'departments.view',
            'specializations.view',
            // The things a timetable is built out of. These used to be a
            // parallel coordinator_* family over the very same tables, which
            // meant the roles screen promised the coordinator rooms and courses
            // while nothing in their navigation could reach either.
            'resources.view', 'resources.create', 'resources.update', 'resources.delete',
            'rooms.view', 'rooms.create', 'rooms.update', 'rooms.delete',
            'courses.view', 'courses.create', 'courses.update', 'courses.delete',
            'sections.view', 'sections.create', 'sections.update', 'sections.delete',
            'schedules.view', 'schedules.create', 'schedules.update', 'schedules.delete', 'schedules.publish',
            'schedule.generate',
            'lecture_requests.view', 'lecture_requests.update',
            // Rooms and courses arrive in spreadsheets at the start of a term;
            // the import centre offers only the kinds this role may create.
            'imports.manage',
        ],
        'instructor' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'instructor_availability.view', 'instructor_availability.create', 'instructor_availability.update', 'instructor_availability.delete',
            'instructor.schedule.view', 'instructor.schedule.export',
            'instructor.requests.view', 'instructor.requests.create', 'instructor.requests.update', 'instructor.requests.delete',
        ],
        'student' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'student.schedule.view', 'student.schedule.export',
            'student.grades.view', 'student.grades.export',
        ],
        'executive' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'courses.view',
            'semesters.view',
            'reports.classroom_occupancy', 'reports.lab_utilization', 'reports.study_hours',
            'reports.peak_periods', 'reports.resource_utilization', 'reports.compliance',
        ],
        'exam_officer' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            'exam_sessions.view', 'exam_sessions.update',
            'exam_grades.view', 'exam_grades.update', 'exam_grades.export',
        ],
        // The roles below arrived with the v2 plan. Each starts with what
        // every account has; its own screens are granted in the phase that
        // builds them, scoped to its faculty or department, so that no grant
        // points at a screen that does not exist yet or that would show it
        // another faculty's data.
        'academics_officer' => [
            'dashboard.view',
            'profile.view', 'profile.update',
            'notifications.view', 'notifications.update',
            // Institution-wide by definition, so the unscoped read-only
            // screens are already the right ones.
            'faculties.view', 'departments.view',
            'courses.view', 'sections.view', 'semesters.view',
            'schedules.view',
        ],
        'dean' => self::BASE,
        'department_head' => self::BASE,
        'admission_officer' => self::BASE,
        'advisor' => self::BASE,
        'applicant' => self::BASE,
        'finance_officer' => self::BASE,
        'hr_officer' => self::BASE,
        'librarian' => self::BASE,
        'employee' => self::BASE,
    ];

    /** What every account holds: its home page, its profile, its notifications. */
    public const BASE = [
        'dashboard.view',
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

    public function run(): void
    {
        $this->seedPermissions();
        $this->retireWithdrawnPermissions();
        $this->seedRoles();
    }

    /**
     * Removes system permissions the catalogue no longer has.
     *
     * Seeding only ever created and updated, so a code that was withdrawn stayed
     * in the table for good: still listed on the roles screen, still tickable,
     * and guarding nothing at all — a switch that silently does nothing is worse
     * than no switch. Anything an administrator created by hand is left alone.
     */
    private function retireWithdrawnPermissions(): void
    {
        $withdrawn = Permission::query()
            ->where('is_system', true)
            ->whereNotIn('code', self::codes())
            ->get();

        if ($withdrawn->isEmpty()) {
            return;
        }

        Permission::query()->whereIn('id', $withdrawn->pluck('id'))->delete();
        $this->command?->info(
            'Retired '.$withdrawn->count().' permission(s) the catalogue no longer has: '
            .$withdrawn->pluck('code')->implode(', ')
        );
    }

    private function seedPermissions(): void
    {
        foreach (self::CATALOGUE as $group => $codes) {
            foreach ($codes as $code) {
                [$module, $action] = $this->split($code);
                [$nameAr, $nameEn] = PermissionNames::for($code);
                Permission::query()->updateOrCreate(
                    ['code' => $code],
                    [
                        'module' => $module,
                        'action' => $action,
                        'name_ar' => $nameAr,
                        'name_en' => $nameEn,
                        // The group is what a person reading a role sees this
                        // permission filed under.
                        'description' => $group.': '.$code,
                        'is_system' => true,
                        'is_sensitive' => in_array($code, self::SENSITIVE, true),
                    ],
                );
            }
        }
    }

    private function seedRoles(): void
    {
        foreach (self::PRESENTATION as $code => [$nameAr, $nameEn, $colour]) {
            $role = Role::query()->firstOrNew(['code' => $code]);

            // Re-seeding keeps the name, colour and active flag an administrator
            // changed; only a role being created takes the defaults.
            if (! $role->exists) {
                $role->fill([
                    'name_ar' => $nameAr,
                    'name_en' => $nameEn,
                    'sidebar_color' => $colour,
                    'is_active' => true,
                ]);
            }
            $role->is_system = true;
            // How far a system role reaches is part of what the role is, not
            // a preference, so it is brought back into line on every seed.
            $role->scope_level = self::SCOPE_LEVELS[$code] ?? 'global';
            $role->save();

            $role->permissions()->sync($this->idsFor(self::GRANTS[$code] ?? []));
        }
    }

    /** @param array<int, string> $codes @return array<int, string> */
    private function idsFor(array $codes): array
    {
        return Permission::query()->whereIn('code', $codes)->pluck('id')->all();
    }

    /** @return array{0: string, 1: string} */
    private function split(string $code): array
    {
        $parts = explode('.', $code, 2);

        return [$parts[0], $parts[1] ?? 'view'];
    }
}

import { MANAGEMENT_REPORT_PERMISSIONS } from '@/features/management-reports/model/constants/reportPermissions'
import ConnectionErrorPage from '@/features/errors/ui/pages/ConnectionErrorPage.vue'

export const loginRoute = {
  path: '/login',
  name: 'login',
  component: () => import('@/features/auth/ui/pages/LoginPage.vue'),
  meta: { guestOnly: true, titleKey: 'routes.login' },
}

export const forgotPasswordEmailRoute = {
  path: '/forgot-password',
  name: 'forgot-password-email',
  component: () => import('@/features/auth/ui/pages/ForgotPasswordPage.vue'),
  props: { step: 'email' },
  meta: { guestOnly: true, titleKey: 'routes.forgotPasswordEmail' },
}

export const forgotPasswordCodeRoute = {
  path: '/forgot-password/code',
  name: 'forgot-password-code',
  component: () => import('@/features/auth/ui/pages/ForgotPasswordPage.vue'),
  props: { step: 'code' },
  meta: { guestOnly: true, titleKey: 'routes.forgotPasswordCode' },
}

export const forgotPasswordResetRoute = {
  path: '/forgot-password/reset',
  name: 'forgot-password-reset',
  component: () => import('@/features/auth/ui/pages/ForgotPasswordPage.vue'),
  props: { step: 'reset' },
  meta: { guestOnly: true, titleKey: 'routes.forgotPasswordReset' },
}

/**
 * The two steps an account can be held at after signing in. Both are open to
 * a signed-in account whether or not it is held, so a person can also change
 * their password or turn on two-factor sign-in here of their own accord.
 */
export const changePasswordRoute = {
  path: '/change-password',
  name: 'change-password',
  component: () => import('@/features/account/ui/pages/ChangePasswordPage.vue'),
  meta: { requiresAuth: true, securityStep: true, titleKey: 'routes.changePassword' },
}

export const twoFactorSetupRoute = {
  path: '/two-factor/setup',
  name: 'two-factor-setup',
  component: () => import('@/features/account/ui/pages/TwoFactorSetupPage.vue'),
  meta: { requiresAuth: true, securityStep: true, titleKey: 'routes.twoFactorSetup' },
}

export const dashboardRoute = {
  path: '/dashboard',
  name: 'dashboard',
  component: () => import('@/features/dashboard/ui/pages/DashboardPage.vue'),
  meta: { requiresAuth: true, titleKey: 'routes.dashboard' },
}

export const managementReportsRoute = {
  path: '/management/reports',
  name: 'management-reports',
  component: () => import('@/features/management-reports/ui/pages/ManagementReportsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: [...MANAGEMENT_REPORT_PERMISSIONS],
    titleKey: 'routes.managementReports',
  },
}

export const rolesManagementRoute = {
  path: '/admin/roles',
  name: 'roles-management',
  component: () => import('@/features/roles/ui/pages/RolesManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['roles.view'],
    titleKey: 'routes.rolesManagement',
  },
}

export const organizationManagementRoute = {
  path: '/admin/organization',
  name: 'organization-management',
  component: () => import('@/features/organization/ui/pages/AdminOrganizationPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['faculties.view'],
    titleKey: 'routes.organizationManagement',
  },
}

export const usersManagementRoute = {
  path: '/admin/users',
  name: 'users-management',
  component: () => import('@/features/users/ui/pages/UsersManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['users.view'],
    titleKey: 'routes.usersManagement',
  },
}

export const instructorsManagementRoute = {
  path: '/admin/instructors',
  name: 'instructors-management',
  component: () => import('@/features/instructors/ui/pages/InstructorsManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['users.view'],
    titleKey: 'routes.instructorsManagement',
  },
}

export const instructorSelfAvailabilityRoute = {
  path: '/instructor/availability',
  name: 'instructor-self-availability',
  component: () =>
    import('@/features/instructor-preferences/ui/pages/InstructorSelfAvailabilityPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['instructor_availability.view'],
    titleKey: 'routes.instructorSelfAvailability',
  },
}

export const instructorWeeklyScheduleRoute = {
  path: '/instructor/weekly-schedule',
  name: 'instructor-weekly-schedule',
  component: () =>
    import('@/features/coordinator-schedule/ui/pages/InstructorWeeklySchedulePage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['instructor.schedule.view'],
    titleKey: 'routes.instructorWeeklySchedule',
  },
}

export const instructorLectureRequestsRoute = {
  path: '/instructor/lecture-requests',
  name: 'instructor-lecture-requests',
  component: () => import('@/features/lecture-requests/ui/pages/InstructorLectureRequestsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: [
      'instructor.requests.view',
      'instructor.requests.create',
      'instructor.requests.update',
      'instructor.requests.delete',
    ],
    titleKey: 'routes.instructorLectureRequests',
  },
}

export const studentWeeklyScheduleRoute = {
  path: '/student/weekly-schedule',
  name: 'student-weekly-schedule',
  component: () => import('@/features/coordinator-schedule/ui/pages/StudentWeeklySchedulePage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['student.schedule.view'],
    titleKey: 'routes.studentWeeklySchedule',
  },
}

export const studentGradesRoute = {
  path: '/student/grades',
  name: 'student-grades',
  component: () => import('@/features/session-grades/ui/pages/StudentGradesPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['student.grades.view'],
    titleKey: 'routes.studentGrades',
  },
}

export const examsDashboardRoute = {
  path: '/exams',
  name: 'exams-dashboard',
  component: () => import('@/features/exams/ui/pages/ExamsDashboardPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['exam_sessions.view'],
    titleKey: 'routes.examsDashboard',
  },
}

export const examsSessionGradesRoute = {
  path: '/exams/session-grades',
  name: 'exams-session-grades',
  component: () => import('@/features/exams/ui/pages/ExamGradesPage.vue'),
  meta: {
    requiresAuth: true,
    // Reading a closed sheet needs only the viewing right; entering marks is
    // gated inside the page.
    requiredPermissions: ['exam_grades.view', 'exam_grades.update'],
    titleKey: 'routes.examsSessionGrades',
  },
}

export const coordinatorWeeklyScheduleRoute = {
  path: '/coordinator/weekly-schedule',
  name: 'coordinator-weekly-schedule',
  component: () =>
    import('@/features/coordinator-schedule/ui/pages/CoordinatorWeeklySchedulePage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['schedules.view'],
    titleKey: 'routes.coordinatorWeeklySchedule',
  },
}

export const coordinatorLectureRequestsRoute = {
  path: '/coordinator/lecture-requests',
  name: 'coordinator-lecture-requests',
  component: () =>
    import('@/features/lecture-requests/ui/pages/CoordinatorLectureRequestsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['lecture_requests.view'],
    titleKey: 'routes.coordinatorLectureRequests',
  },
}

export const studentsManagementRoute = {
  path: '/admin/students',
  name: 'students-management',
  component: () => import('@/features/students/ui/pages/StudentsManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['users.view'],
    titleKey: 'routes.studentsManagement',
  },
}

export const resourcesManagementRoute = {
  path: '/admin/resources',
  name: 'resources-management',
  component: () => import('@/features/resources/ui/pages/ResourcesManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['resources.view'],
    titleKey: 'routes.resourcesManagement',
  },
}

export const roomsManagementRoute = {
  path: '/admin/rooms',
  name: 'rooms-management',
  component: () => import('@/features/rooms/ui/pages/RoomsManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['rooms.view'],
    titleKey: 'routes.roomsManagement',
  },
}

export const coursesManagementRoute = {
  path: '/admin/courses',
  name: 'courses-management',
  component: () => import('@/features/courses/ui/pages/CoursesManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['courses.view'],
    titleKey: 'routes.coursesManagement',
  },
}

export const specialitiesManagementRoute = {
  path: '/admin/specialities',
  name: 'specialities-management',
  component: () => import('@/features/specialities/ui/pages/SpecialitiesManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['specializations.view'],
    titleKey: 'routes.specialitiesManagement',
  },
}

export const semestersManagementRoute = {
  path: '/admin/semesters',
  name: 'semesters-management',
  component: () => import('@/features/semesters/ui/pages/SemestersManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['semesters.view'],
    titleKey: 'routes.semestersManagement',
  },
}

export const constraintsManagementRoute = {
  path: '/admin/constraints',
  name: 'constraints-management',
  component: () => import('@/features/constraints/ui/pages/ConstraintsManagementPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['schedule_settings.view'],
    titleKey: 'routes.constraintsManagement',
  },
}

export const userSettingsRoute = {
  path: '/settings',
  name: 'user-settings',
  component: () => import('@/features/user-settings/ui/pages/UserSettingsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['profile.view'],
    titleKey: 'routes.userSettings',
  },
}

export const notificationsRoute = {
  path: '/notifications',
  name: 'notifications',
  component: () => import('@/features/notifications/ui/pages/NotificationsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['notifications.view'],
    titleKey: 'routes.notifications',
  },
}

export const auditLogsRoute = {
  path: '/admin/audit-logs',
  name: 'audit-logs',
  component: () => import('@/features/audit-logs/ui/pages/AuditLogsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['audit_logs.view'],
    titleKey: 'routes.auditLogs',
  },
}

/** Shown when the server turns requests away for maintenance; open to anyone. */
export const maintenanceRoute = {
  path: '/maintenance',
  name: 'maintenance',
  component: () => import('@/features/system/ui/pages/MaintenancePage.vue'),
  meta: { titleKey: 'routes.maintenance' },
}

export const systemSettingsRoute = {
  path: '/admin/system/settings',
  name: 'system-settings',
  component: () => import('@/features/system/ui/pages/SystemSettingsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['settings.view'],
    titleKey: 'routes.systemSettings',
  },
}

export const systemHealthRoute = {
  path: '/admin/system/health',
  name: 'system-health',
  component: () => import('@/features/system/ui/pages/SystemHealthPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['system.health'],
    titleKey: 'routes.systemHealth',
  },
}

export const systemBackupsRoute = {
  path: '/admin/system/backups',
  name: 'system-backups',
  component: () => import('@/features/system/ui/pages/BackupsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['system_backups.view'],
    titleKey: 'routes.systemBackups',
  },
}

export const integrationsRoute = {
  path: '/admin/system/integrations',
  name: 'integrations',
  component: () => import('@/features/system/ui/pages/IntegrationsPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['integrations.manage'],
    titleKey: 'routes.integrations',
  },
}

export const importCenterRoute = {
  path: '/admin/imports',
  name: 'import-center',
  component: () => import('@/features/system/ui/pages/ImportCenterPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: ['imports.manage'],
    titleKey: 'routes.importCenter',
  },
}

/** Anyone who can see one of the lists the centre exports. */
export const EXPORT_PERMISSIONS = [
  'users.view',
  'instructors.view',
  'courses.view',
  'rooms.view',
  'audit_logs.view',
]

export const exportCenterRoute = {
  path: '/exports',
  name: 'export-center',
  component: () => import('@/features/system/ui/pages/ExportCenterPage.vue'),
  meta: {
    requiresAuth: true,
    requiredPermissions: EXPORT_PERMISSIONS,
    titleKey: 'routes.exportCenter',
  },
}

/** The error pages. Open to anyone; each offers the way back that fits. */
export const forbiddenRoute = {
  path: '/403',
  name: 'forbidden',
  component: () => import('@/features/errors/ui/pages/ForbiddenPage.vue'),
  meta: { titleKey: 'routes.forbidden', errorPage: true },
}

export const notFoundRoute = {
  path: '/404',
  name: 'not-found',
  component: () => import('@/features/errors/ui/pages/NotFoundPage.vue'),
  meta: { titleKey: 'routes.notFound', errorPage: true },
}

export const serverErrorRoute = {
  path: '/500',
  name: 'server-error',
  component: () => import('@/features/errors/ui/pages/ServerErrorPage.vue'),
  meta: { titleKey: 'routes.serverError', errorPage: true },
}

export const connectionErrorRoute = {
  path: '/offline',
  name: 'connection-error',
  component: ConnectionErrorPage,
  meta: { titleKey: 'routes.connectionError', errorPage: true },
}

export const fallbackRoutes = [
  // The dashboard sends anyone not signed in on to the sign-in page.
  { path: '/', redirect: '/dashboard' },
  // An address that leads nowhere says so, and keeps the address in the bar.
  {
    path: '/:pathMatch(.*)*',
    name: 'unknown-path',
    component: () => import('@/features/errors/ui/pages/NotFoundPage.vue'),
    meta: { titleKey: 'routes.notFound', errorPage: true },
  },
]

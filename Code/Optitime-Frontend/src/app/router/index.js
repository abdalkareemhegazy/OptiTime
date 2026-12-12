import { createRouter, createWebHistory } from 'vue-router'
import i18n from '@/i18n'
import { useAuthStore } from '@/store/auth.store'
import { landingAfterSignIn } from '@/lib/authLanding'
import { useLoadingStore } from '@/store/loading.store'
import {
  changePasswordRoute,
  twoFactorSetupRoute,
  coursesManagementRoute,
  coordinatorLectureRequestsRoute,
  constraintsManagementRoute,
  coordinatorWeeklyScheduleRoute,
  dashboardRoute,
  auditLogsRoute,
  fallbackRoutes,
  forgotPasswordCodeRoute,
  forgotPasswordEmailRoute,
  forgotPasswordResetRoute,
  instructorLectureRequestsRoute,
  instructorSelfAvailabilityRoute,
  instructorWeeklyScheduleRoute,
  instructorsManagementRoute,
  loginRoute,
  maintenanceRoute,
  forbiddenRoute,
  notFoundRoute,
  serverErrorRoute,
  connectionErrorRoute,
  managementReportsRoute,
  notificationsRoute,
  organizationManagementRoute,
  resourcesManagementRoute,
  roomsManagementRoute,
  rolesManagementRoute,
  semestersManagementRoute,
  studentWeeklyScheduleRoute,
  specialitiesManagementRoute,
  studentsManagementRoute,
  studentGradesRoute,
  examsDashboardRoute,
  examsSessionGradesRoute,
  userSettingsRoute,
  usersManagementRoute,
  systemSettingsRoute,
  systemHealthRoute,
  systemBackupsRoute,
  integrationsRoute,
  importCenterRoute,
  exportCenterRoute,
} from './routes/public.routes'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    loginRoute,
    forgotPasswordEmailRoute,
    forgotPasswordCodeRoute,
    forgotPasswordResetRoute,
    changePasswordRoute,
    twoFactorSetupRoute,
    dashboardRoute,
    managementReportsRoute,
    rolesManagementRoute,
    organizationManagementRoute,
    usersManagementRoute,
    instructorsManagementRoute,
    instructorSelfAvailabilityRoute,
    instructorWeeklyScheduleRoute,
    instructorLectureRequestsRoute,
    coordinatorWeeklyScheduleRoute,
    coordinatorLectureRequestsRoute,
    studentWeeklyScheduleRoute,
    studentGradesRoute,
    examsDashboardRoute,
    examsSessionGradesRoute,
    studentsManagementRoute,
    resourcesManagementRoute,
    roomsManagementRoute,
    coursesManagementRoute,
    specialitiesManagementRoute,
    semestersManagementRoute,
    constraintsManagementRoute,
    auditLogsRoute,
    systemSettingsRoute,
    systemHealthRoute,
    systemBackupsRoute,
    integrationsRoute,
    importCenterRoute,
    exportCenterRoute,
    maintenanceRoute,
    forbiddenRoute,
    notFoundRoute,
    serverErrorRoute,
    connectionErrorRoute,
    userSettingsRoute,
    notificationsRoute,
    ...fallbackRoutes,
  ],
})

router.beforeEach((to, from) => {
  const loadingStore = useLoadingStore()
  if (
    loadingStore.shouldBlockLeaving &&
    to.fullPath !== from.fullPath &&
    typeof window !== 'undefined'
  ) {
    const confirmed = window.confirm(
      i18n.global.t('pages.coordinatorWeeklySchedule.generation.leaveConfirm'),
    )
    if (!confirmed) return false
  }

  const authStore = useAuthStore()

  if (to.meta?.requiresAuth && !authStore.user) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta?.guestOnly && authStore.user) {
    const redirect =
      typeof to.query.redirect === 'string' && to.query.redirect.startsWith('/')
        ? to.query.redirect
        : '/dashboard'

    const landing = landingAfterSignIn(authStore, redirect === '/login' ? '/dashboard' : redirect)
    return typeof landing === 'string' ? { path: landing } : landing
  }

  // An account told to change its password, or to turn on two-factor
  // sign-in, is held at that step: the server refuses everything else anyway.
  // An administrator viewing it as that person is not held.
  if (to.meta?.requiresAuth && authStore.user && !authStore.isImpersonating) {
    if (authStore.mustChangePassword && to.name !== 'change-password') {
      return { name: 'change-password', query: { redirect: to.fullPath } }
    }
    if (
      !authStore.mustChangePassword &&
      authStore.twoFactorSetupRequired &&
      to.name !== 'two-factor-setup'
    ) {
      return { name: 'two-factor-setup', query: { redirect: to.fullPath } }
    }
  }

  // A page the active role cannot open says so, rather than quietly landing
  // somewhere else; the page offers another role that can, if there is one.
  if (
    to.meta?.requiredPermissions?.length &&
    !authStore.hasAnyPermission(to.meta.requiredPermissions)
  ) {
    return { name: 'forbidden', query: { from: to.fullPath } }
  }

  return true
})

export default router

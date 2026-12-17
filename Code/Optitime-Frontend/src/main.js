import { createApp, watch } from 'vue'
import { createPinia } from 'pinia'
import Toast from 'vue-toastification'
import router from '@/app/router'
import { setupBrandIcon } from '@/app/plugins/brandIcon'
import { setupDocumentTitle } from '@/app/plugins/documentTitle'
import { setupLocaleEffects } from '@/app/plugins/localeEffects'
import { setupMotionEffects } from '@/app/plugins/motionEffects'
import { setupPageUse } from '@/app/plugins/pageUse'
import { setupPushNavigation } from '@/app/plugins/pushNavigation'
import { setupSecurityHandlers } from '@/app/plugins/securityHandlers'
import { setupErrorPages } from '@/app/plugins/errorPages'
import i18n, { haveWords } from '@/i18n'
import { authService } from '@/features/auth/api/auth.service'
import { useAuthStore } from '@/store/auth.store'
import {
  setupAuditAlerts,
  teardownAuditAlerts,
} from '@/features/audit-logs/model/composables/useAuditAlertsRealtime'
import {
  setupNotificationsRealtime,
  teardownNotificationsRealtime,
} from '@/features/notifications/model/composables/useNotificationsRealtime'
import { useGenerationStore } from '@/store/generation.store'
import { useUiStore } from '@/store/ui.store'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import App from './App.vue'
import 'vue-toastification/dist/index.css'
import '@/assets/main.css'
import '@/assets/toast.css'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)
app.use(i18n)
app.use(Toast, {
  position: 'top-right',
  timeout: 4000,
  maxToasts: 4,
  newestOnTop: true,
  hideProgressBar: false,
  closeOnClick: true,
  pauseOnFocusLoss: true,
  pauseOnHover: true,
  draggable: true,
  draggablePercent: 0.5,
  // Skin and motion live in assets/toast.css; `top-right` is mirrored to
  // the left for RTL there, since plugin options are fixed at install time.
  transition: 'ot-toast',
  filterBeforeCreate: (toast, toasts) =>
    toasts.some((existing) => existing.content === toast.content) ? false : toast,
})

const uiStore = useUiStore(pinia)
setupLocaleEffects({ i18n, uiStore })
setupMotionEffects({ uiStore })
setupBrandIcon()
setupPageUse({ router })
setupPushNavigation({ router })
setupSecurityHandlers({ router, pinia })
setupErrorPages({ app, router })
;(async () => {
  const authStore = useAuthStore()
  // What the server tells anyone: institution name, password rule, and
  // whether it is closed for maintenance. Read alongside the session.
  const statusStore = useSystemStatusStore(pinia)
  await Promise.all([authStore.restoreSession(), statusStore.refresh(), haveWords(uiStore.locale)])
  statusStore.startPolling()
  setupDocumentTitle({ router, i18n })

  // The interface language is kept on the account, so the server answers in
  // it (e-mails included) and it follows the person to their other devices.
  // An administrator viewing the system as somebody else changes nothing.
  watch(
    () => [uiStore.locale, authStore.user?.id],
    async ([locale, userId]) => {
      if (!userId || authStore.isImpersonating) return
      if (authStore.user?.locale === locale) return
      try {
        await authService.savePreferences({ locale })
        authStore.patchCurrentUser({ locale })
      } catch {
        // The choice still holds on this device.
      }
    },
    { immediate: true },
  )
  watch(
    () => authStore.isAuthenticated,
    async (isAuthenticated) => {
      if (isAuthenticated) {
        // A generation started earlier in this browser is picked up again, so
        // its progress (and result) follow the user after a reload.
        if (
          authStore.hasPermission('schedule.generate') &&
          useGenerationStore(pinia).remembered(authStore.user.id)
        ) {
          const { useCoordinatorScheduleStore } =
            await import('@/features/coordinator-schedule/model/stores/coordinatorSchedule.store')
          useCoordinatorScheduleStore(pinia).resumeGeneration()
        }
        await setupNotificationsRealtime()
        await setupAuditAlerts()
      } else {
        await teardownNotificationsRealtime()
        teardownAuditAlerts()
      }
    },
    { immediate: true },
  )
  app.mount('#app')

  // The system's own lists and calendars, for every <select> and date field: needed from the first touch, not for the first sight.
  const [{ setupSelectMenus }, { setupDatePickers }] = await Promise.all([
    import('@/app/plugins/selectMenus'),
    import('@/app/plugins/datePickers'),
  ])
  setupSelectMenus({ i18n })
  setupDatePickers({ i18n })

  // A server that does not answer at all gets its own page, which comes back by itself.
  if (!statusStore.reachable) {
    await router.isReady()
    const current = router.currentRoute.value
    if (!current.meta?.errorPage && current.name !== 'maintenance') {
      router.replace({ name: 'connection-error', query: { redirect: current.fullPath } })
    }
  }
})()

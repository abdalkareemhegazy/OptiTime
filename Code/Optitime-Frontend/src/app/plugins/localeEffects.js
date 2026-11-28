import { watch } from 'vue'
import { applyBootstrapCss } from '@/utils/bootstrapCss'

// Read by public/firebase-messaging-sw.js, which cannot see localStorage, so
// background notifications appear in the language the app is using.
const PREFS_CACHE = 'optitime-prefs'
const LOCALE_KEY = '/__optitime/locale'

function applyDocumentLocale(locale) {
  const lang = locale === 'en' ? 'en' : 'ar'
  const dir = lang === 'ar' ? 'rtl' : 'ltr'
  document.documentElement.lang = lang
  document.documentElement.dir = dir
}

async function shareLocaleWithServiceWorker(locale) {
  try {
    if (typeof caches === 'undefined') return
    const cache = await caches.open(PREFS_CACHE)
    await cache.put(LOCALE_KEY, new Response(locale === 'en' ? 'en' : 'ar'))
  } catch {
    // Storage can be unavailable (private mode); notifications then default to Arabic.
  }
}

export function setupLocaleEffects({ i18n, uiStore }) {
  function applyLocale(locale) {
    i18n.global.locale.value = locale
    applyDocumentLocale(locale)
    applyBootstrapCss(locale)
    shareLocaleWithServiceWorker(locale)
  }

  applyLocale(uiStore.locale)
  watch(
    () => uiStore.locale,
    (locale) => applyLocale(locale),
  )
}

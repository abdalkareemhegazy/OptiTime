import { createI18n } from 'vue-i18n'
import { LOCALE_STORAGE_KEY } from '@/constants/storageKeys'

/** Each language's words are a file of their own: only the one in use is loaded. */
const WORDS = {
  ar: () => import('./locales/ar'),
  en: () => import('./locales/en'),
}

/** The language last chosen in this browser; Arabic until one is. */
export function savedLocale() {
  try {
    return window.localStorage.getItem(LOCALE_STORAGE_KEY) === 'en' ? 'en' : 'ar'
  } catch {
    return 'ar'
  }
}

const i18n = createI18n({
  legacy: false,
  globalInjection: true,
  locale: savedLocale(),
  // Both languages say the same things, so neither stands in for the other.
  fallbackLocale: false,
  messages: {},
  missing: (locale, key) => {
    if (import.meta.env.DEV) console.warn(`[words] nothing says "${key}" in ${locale}`)
  },
})

/** Has a language's words at hand; asked for again, they are. */
export async function haveWords(locale) {
  if (i18n.global.availableLocales.includes(locale)) return
  const { default: words } = await WORDS[locale]()
  i18n.global.setLocaleMessage(locale, words)
}

export default i18n

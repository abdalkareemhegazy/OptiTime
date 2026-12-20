import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { isBirthday } from '@/features/celebrations/lib/birthday'
import { useAuthStore } from '@/store/auth.store'
import { toYmd } from '@/lib/clock'

const STORAGE_KEY = 'optitime.birthday.greeted'

/**
 * The birthday greeting: shown once on a student's birthday, the first time
 * they open the app that day on this device, and again whenever they press
 * the cake in the top bar. Never while an administrator is signed in as them.
 *
 * What was shown is remembered in this browser only (a convenience); where
 * storage is unavailable it is remembered until the page is reloaded.
 */
export const useCelebrationsStore = defineStore('celebrations', () => {
  const auth = useAuthStore()
  const open = ref(false)
  /** The device's day, refreshed whenever a greeting is considered. */
  const today = ref(new Date())
  let greetedInMemory = ''

  const isBirthdayToday = computed(
    () =>
      Boolean(auth.user?.id) &&
      !auth.isImpersonating &&
      isBirthday(auth.user?.birthday, today.value),
  )

  function keyFor() {
    return `${STORAGE_KEY}.${auth.user?.id ?? ''}`
  }

  function greetedToday() {
    const day = toYmd(today.value)
    try {
      return window.localStorage.getItem(keyFor()) === day || greetedInMemory === day
    } catch {
      return greetedInMemory === day
    }
  }

  function rememberGreeted() {
    const day = toYmd(today.value)
    greetedInMemory = day
    try {
      window.localStorage.setItem(keyFor(), day)
    } catch {
      // Remembered in memory only.
    }
  }

  /** Opens the greeting if today is the day and it has not been shown on this device yet. */
  function greetIfDue() {
    today.value = new Date()
    if (isBirthdayToday.value && !greetedToday()) open.value = true
  }

  /** The cake in the top bar: the greeting again, as often as wanted. */
  function replay() {
    today.value = new Date()
    if (isBirthdayToday.value) open.value = true
  }

  function close() {
    open.value = false
    rememberGreeted()
  }

  return { open, isBirthdayToday, greetIfDue, replay, close }
})

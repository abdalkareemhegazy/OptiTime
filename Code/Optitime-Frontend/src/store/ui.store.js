import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import {
  LOCALE_STORAGE_KEY,
  MOTION_STORAGE_KEY,
  SIDEBAR_STORAGE_KEY,
} from '@/constants/storageKeys'

function normalizeLocale(locale) {
  return locale === 'en' ? 'en' : 'ar'
}

function loadSavedLocale() {
  if (typeof window === 'undefined') return 'ar'

  try {
    return normalizeLocale(window.localStorage.getItem(LOCALE_STORAGE_KEY))
  } catch {
    return 'ar'
  }
}

function loadSavedCollapsed() {
  if (typeof window === 'undefined') return false

  try {
    return window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

function loadSavedMotion() {
  if (typeof window === 'undefined') return 'full'

  try {
    const saved = window.localStorage.getItem(MOTION_STORAGE_KEY)
    if (saved === 'reduced' || saved === 'full') return saved
  } catch {
    // ignore storage errors
  }

  // No explicit choice yet: honour the operating system setting.
  try {
    return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'reduced' : 'full'
  } catch {
    return 'full'
  }
}

export const useUiStore = defineStore('ui', () => {
  const locale = ref(loadSavedLocale())
  const dir = computed(() => (locale.value === 'ar' ? 'rtl' : 'ltr'))
  const isRtl = computed(() => dir.value === 'rtl')

  /**
   * Sidebar state lives here rather than in the layout composable: AppShell
   * mounts a fresh composable on every route, so a local ref would reset the
   * collapse on each navigation.
   */
  const isSidebarCollapsed = ref(loadSavedCollapsed())

  /** 'full' | 'reduced' — user-chosen animation level, applied to <html>. */
  const motion = ref(loadSavedMotion())
  const isMotionReduced = computed(() => motion.value === 'reduced')

  function setLocale(nextLocale) {
    const normalized = normalizeLocale(nextLocale)
    locale.value = normalized

    if (typeof window === 'undefined') return

    try {
      window.localStorage.setItem(LOCALE_STORAGE_KEY, normalized)
    } catch {
      // ignore storage errors
    }
  }

  function setSidebarCollapsed(collapsed) {
    isSidebarCollapsed.value = Boolean(collapsed)

    if (typeof window === 'undefined') return

    try {
      window.localStorage.setItem(SIDEBAR_STORAGE_KEY, isSidebarCollapsed.value ? '1' : '0')
    } catch {
      // ignore storage errors
    }
  }

  function toggleSidebar() {
    setSidebarCollapsed(!isSidebarCollapsed.value)
  }

  function setMotion(next) {
    motion.value = next === 'reduced' ? 'reduced' : 'full'

    if (typeof window === 'undefined') return

    try {
      window.localStorage.setItem(MOTION_STORAGE_KEY, motion.value)
    } catch {
      // ignore storage errors
    }
  }

  return {
    locale,
    dir,
    isRtl,
    setLocale,
    isSidebarCollapsed,
    setSidebarCollapsed,
    toggleSidebar,
    motion,
    isMotionReduced,
    setMotion,
  }
})

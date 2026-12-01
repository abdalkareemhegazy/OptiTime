export const LOGIN_FEATURES = [
  {
    key: 'autoScheduling',
    icon: 'bi bi-lightning-charge-fill',
  },
  {
    key: 'zeroConflicts',
    icon: 'bi bi-shield-check-fill',
  },
  {
    key: 'instantNotifications',
    icon: 'bi bi-bell-fill',
  },
]

export const LOGIN_STATS = [
  { key: 'generationTime' },
  { key: 'conflictFree' },
  { key: 'concurrentUsers' },
]

/**
 * `tint` is a design token reference, so demo chips restyle themselves
 * with the rest of the system instead of carrying their own hex values.
 */
export const DEMO_ROLE_META = [
  { value: 'admin', icon: 'bi bi-shield-fill', tint: 'var(--ot-danger)' },
  { value: 'coordinator', icon: 'bi bi-calendar-check-fill', tint: 'var(--ot-brand-400)' },
  { value: 'instructor', icon: 'bi bi-person-badge-fill', tint: 'var(--ot-emerald)' },
  { value: 'student', icon: 'bi bi-mortarboard-fill', tint: 'var(--ot-amber)' },
  { value: 'executive', icon: 'bi bi-briefcase-fill', tint: 'var(--ot-cyan)' },
  { value: 'exam_officer', icon: 'bi bi-journal-check', tint: 'var(--ot-pink)' },
]

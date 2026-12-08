/**
 * Turning a stored entry into something a person can read.
 *
 * The server records a stable action key ("courses.create"), the area it
 * belongs to, how serious it is, and a subject naming the row that changed.
 * None of that is a sentence, and it must read in both languages, so the
 * sentence is built here from the verb and the kind of row it touched —
 * "أنشأ مقرّراً" / "Created a course" — with the subject shown beside it.
 *
 * The page used to print the raw action key next to the PHP class name of the
 * row ("courses.create" / "App\Models\Course"), which said nothing to anybody
 * who had not read the code.
 */

/** The areas the trail is grouped by; the same list the server files under. */
export const MODULES = Object.freeze([
  'access',
  'auth',
  'backups',
  'courses',
  'exams',
  'notifications',
  'organization',
  'profile',
  'requests',
  'resources',
  'rooms',
  'schedules',
  'semesters',
  'settings',
  'system',
  'users',
])

export const MODULE_ICONS = Object.freeze({
  access: 'bi bi-shield-lock',
  auth: 'bi bi-box-arrow-in-right',
  backups: 'bi bi-hdd',
  courses: 'bi bi-journal-bookmark',
  exams: 'bi bi-pencil-square',
  notifications: 'bi bi-bell',
  organization: 'bi bi-diagram-3',
  profile: 'bi bi-person-gear',
  requests: 'bi bi-inbox',
  resources: 'bi bi-tools',
  rooms: 'bi bi-door-open',
  schedules: 'bi bi-calendar-week',
  semesters: 'bi bi-calendar-range',
  settings: 'bi bi-sliders',
  system: 'bi bi-cpu',
  users: 'bi bi-people',
})

/** How serious an entry is, in the order the page counts them. */
export const EVENT_TYPES = Object.freeze(['success', 'info', 'warning', 'error'])

export const EVENT_ICONS = Object.freeze({
  success: 'bi bi-check2-circle',
  info: 'bi bi-info-circle',
  warning: 'bi bi-exclamation-triangle',
  error: 'bi bi-x-octagon',
})

/**
 * Verbs that read the same whatever they were done to, so one sentence covers
 * every area: "أنشأ {entity}" works for a room, a course and a term alike.
 */
export const VERBS = Object.freeze([
  'create',
  'update',
  'delete',
  'sync',
  'publish',
  'make_current',
  'read',
  'done',
  'export',
  'restore',
])

/**
 * Actions that are about nothing but themselves — signing in, being refused,
 * a timetable finishing — and so carry their own sentence rather than a verb
 * and a kind of row.
 */
export const ACTION_SENTENCES = Object.freeze([
  'auth.login',
  'auth.logout',
  'auth.login_failed',
  'auth.password_changed',
  'auth.password_reset',
  'auth.registered',
  'access.denied',
  'access.blocked',
  'schedule.queued',
  'schedule.completed',
  'schedule.failed',
  'notifications.read_all',
  'notifications.delete',
  'notifications.device_registered',
  'notifications.device_removed',
  'course_offering.sync',
  'sections.instructors.sync',
  'profile.update',
  'user_settings.update',
  // The stored key, not the tidied verb: the sentence is looked up by what the
  // server actually wrote.
  'schedule_settings.update_current',
  'semesters.make_current',
  'system_backups.create_full',
  // Running the system (settings, maintenance, health, backups, imports, exports).
  'settings.update',
  'settings.reset',
  'maintenance.on',
  'maintenance.window',
  'maintenance.off',
  'health.run',
  'queues.retry',
  'queues.forget',
  'backups.create',
  'backups.download',
  'backups.delete',
  'backups.restore',
  'imports.upload',
  'imports.commit',
  'exports.create',
  'files.upload',
  'files.delete',
])

export const DEFAULT_PER_PAGE = 25

export const PER_PAGE_OPTIONS = Object.freeze([25, 50, 100])

/** The filters the page starts with, and what "nothing chosen" looks like. */
export function emptyFilters() {
  return { eventType: 'all', module: 'all', actorId: 'all', from: '', to: '', search: '' }
}

export function filtersAreEmpty(filters) {
  const empty = emptyFilters()
  return Object.keys(empty).every((key) => String(filters[key] ?? '') === String(empty[key]))
}

/**
 * One row as the page works with it: never undefined, and with the pieces the
 * sentence is built from already picked out.
 */
export function decorateRow(raw) {
  const action = String(raw?.action ?? '')
  const eventType = EVENT_TYPES.includes(raw?.event_type) ? raw.event_type : 'info'
  const module = MODULES.includes(raw?.module) ? raw.module : 'system'

  return {
    id: String(raw?.id ?? ''),
    createdAt: raw?.created_at ?? '',
    eventType,
    module,
    action,
    // The server names the verb; an older row without one still yields it.
    verb: String(raw?.verb || action.split('.').pop() || ''),
    subject: typeof raw?.subject === 'string' ? raw.subject.trim() : '',
    entity: raw?.target_table ? String(raw.target_table) : '',
    targetId: raw?.target_id ? String(raw.target_id) : '',
    requestId: raw?.request_id ? String(raw.request_id) : '',
    ip: raw?.ip_address ? String(raw.ip_address) : '',
    userAgent: raw?.user_agent ? String(raw.user_agent) : '',
    metadata: isPlainObject(raw?.metadata) ? raw.metadata : null,
    before: isPlainObject(raw?.before_data) ? raw.before_data : null,
    after: isPlainObject(raw?.after_data) ? raw.after_data : null,
    actor: raw?.actor
      ? {
          id: String(raw.actor.id ?? ''),
          name: String(raw.actor.name ?? '').trim(),
          email: String(raw.actor.email ?? '').trim(),
          roleCode: raw.actor.role_code ? String(raw.actor.role_code) : '',
          roleNameAr: raw.actor.role_name_ar ? String(raw.actor.role_name_ar) : '',
          roleNameEn: raw.actor.role_name_en ? String(raw.actor.role_name_en) : '',
        }
      : null,
  }
}

function isPlainObject(value) {
  return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

const KEY = 'pages.auditLogs'

/**
 * The sentence for one entry.
 *
 * `t` and `te` are passed in rather than imported so this can be read and
 * tested without a running app.
 *
 * @param {object} row a decorated row
 * @param {(key: string, values?: object) => string} t
 * @param {(key: string) => boolean} te
 */
export function auditSentence(row, t, te) {
  const own = `${KEY}.sentences.${row.action}`
  if (te(own)) return t(own)

  const entity = entityLabel(row, t, te)
  const verbKey = `${KEY}.verbs.${row.verb}`
  if (te(verbKey)) return t(verbKey, { entity })

  // An action nobody has written a sentence for still reads as something.
  return t(`${KEY}.verbs.unknown`, { entity, action: row.action })
}

/**
 * What kind of row was touched, in words.
 *
 * Every sentence names something, so an entry that never said which table it
 * touched still reads as a sentence rather than trailing off.
 */
export function entityLabel(row, t, te) {
  if (!row.entity) return t(`${KEY}.entities.record`)
  const key = `${KEY}.entities.${row.entity}`
  return te(key) ? t(key) : humanize(row.entity)
}

/** A table name nobody has translated still reads better than "course_sections". */
export function humanize(value) {
  return String(value ?? '')
    .replace(/_/g, ' ')
    .trim()
}

/** The actor's name, or the words for work the system did by itself. */
export function actorName(row, t) {
  if (!row.actor) return t(`${KEY}.system`)
  return row.actor.name || row.actor.email || t(`${KEY}.system`)
}

/** Two initials for the avatar, taken from the person rather than the address. */
export function actorInitials(row) {
  const raw = row.actor?.name || row.actor?.email || ''
  // An email names the person before the @; everything after it is the
  // university's domain, and taking a letter from that named nobody.
  const name = raw.includes('@') ? raw.slice(0, raw.indexOf('@')) : raw
  const parts = name
    .replace(/[^\p{L}\s]/gu, ' ')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
  if (!parts.length) return '·'
  const initials =
    parts.length === 1 ? parts[0].slice(0, 1) : parts[0].slice(0, 1) + parts[1].slice(0, 1)

  return initials.toUpperCase()
}

/**
 * The rows split into the days they happened on, newest day first, so the page
 * reads as a diary rather than as one endless list.
 */
export function groupByDay(rows) {
  const days = []
  let current = null

  for (const row of rows) {
    const day = String(row.createdAt ?? '').slice(0, 10)
    if (!current || current.day !== day) {
      current = { day, rows: [] }
      days.push(current)
    }
    current.rows.push(row)
  }

  return days
}

/**
 * The detail worth showing beside an entry, as label/value pairs.
 *
 * Nested values are flattened one level so a saved payload reads as a list
 * rather than as a wall of JSON.
 */
export function detailPairs(value, prefix = '') {
  if (!isPlainObject(value)) return []

  const pairs = []
  for (const [field, raw] of Object.entries(value)) {
    const label = prefix ? `${prefix}.${field}` : field
    if (isPlainObject(raw)) {
      pairs.push(...detailPairs(raw, label))
    } else if (Array.isArray(raw)) {
      pairs.push({ label, value: raw.length ? raw.map(readable).join('، ') : '—' })
    } else {
      pairs.push({ label, value: readable(raw) })
    }
  }

  return pairs
}

function readable(value) {
  if (value === null || value === undefined || value === '') return '—'
  if (typeof value === 'boolean') return value ? '✓' : '✕'
  return String(value)
}

/** The fields an update changed, as before → after. */
export function changedFields(row) {
  if (!row.before && !row.after) return []
  const fields = new Set([...Object.keys(row.before ?? {}), ...Object.keys(row.after ?? {})])

  return [...fields].map((field) => ({
    field,
    from: readable(row.before?.[field]),
    to: readable(row.after?.[field]),
  }))
}

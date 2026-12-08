/**
 * Turns a stored notification into what the UI shows.
 *
 * The backend writes titles and messages in English only, so known types are
 * re-worded from their type and payload through i18n. Unknown types fall back
 * to the stored text rather than showing nothing.
 *
 * Interpolated values (course names, rooms, people, times) are wrapped in
 * Unicode isolates so an English name or "10:00–11:30" inside an Arabic
 * sentence cannot reorder the text around it.
 */

const KEY = 'pages.notifications'

const TYPE_META = {
  schedule: { icon: 'bi bi-calendar2-week', tone: 'brand', category: 'schedule' },
  schedule_published: { icon: 'bi bi-calendar2-check', tone: 'brand', category: 'schedule' },
  schedule_updated: { icon: 'bi bi-calendar2-range', tone: 'violet', category: 'schedule' },
  schedule_generation_completed: { icon: 'bi bi-stars', tone: 'emerald', category: 'schedule' },
  schedule_generation_failed: {
    icon: 'bi bi-exclamation-octagon',
    tone: 'danger',
    category: 'schedule',
  },
  schedule_settings_updated: { icon: 'bi bi-sliders', tone: 'violet', category: 'schedule' },
  section_assigned: { icon: 'bi bi-journal-plus', tone: 'brand', category: 'schedule' },
  room_unavailable: { icon: 'bi bi-door-closed', tone: 'amber', category: 'schedule' },
  lecture_request_submitted: { icon: 'bi bi-send', tone: 'amber', category: 'requests' },
  lecture_request_reviewed: {
    icon: 'bi bi-clipboard-check',
    tone: 'emerald',
    category: 'requests',
  },
  availability_updated: { icon: 'bi bi-calendar2-heart', tone: 'violet', category: 'requests' },
  grade_posted: { icon: 'bi bi-mortarboard', tone: 'cyan', category: 'grades' },
  account_created: { icon: 'bi bi-person-check', tone: 'brand', category: 'account' },
  role_changed: { icon: 'bi bi-person-badge', tone: 'violet', category: 'account' },
  password_changed: { icon: 'bi bi-shield-lock', tone: 'danger', category: 'account' },
  semester_activated: { icon: 'bi bi-calendar-range', tone: 'cyan', category: 'announcements' },
  announcement: { icon: 'bi bi-megaphone', tone: 'pink', category: 'announcements' },
  reminder: { icon: 'bi bi-alarm', tone: 'amber', category: 'announcements' },
}

const FALLBACK_META = { icon: 'bi bi-bell', tone: 'brand', category: 'other' }

// A reviewed request reads very differently depending on the outcome.
const REVIEW_META = {
  approved: { icon: 'bi bi-check2-circle', tone: 'emerald' },
  accepted: { icon: 'bi bi-check2-circle', tone: 'emerald' },
  rejected: { icon: 'bi bi-x-octagon', tone: 'danger' },
  pending: { icon: 'bi bi-hourglass-split', tone: 'amber' },
}

/** Types whose title and message need no values. */
const PLAIN_TYPES = new Set([
  'schedule_published',
  'schedule_updated',
  'lecture_request_submitted',
  'grade_posted',
  'schedule_generation_completed',
  'schedule_generation_failed',
  'account_created',
  'password_changed',
  'schedule_settings_updated',
])

const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday']

function asObject(value) {
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {}
}

function asText(value) {
  return value === null || value === undefined ? '' : String(value).trim()
}

const FSI = String.fromCharCode(0x2068) // FIRST STRONG ISOLATE
const PDI = String.fromCharCode(0x2069) // POP DIRECTIONAL ISOLATE

/** The value keeps its own direction inside any sentence. */
function isolate(value) {
  const text = asText(value)
  return text ? `${FSI}${text}${PDI}` : ''
}

function intlLocale(locale) {
  // Latin digits keep numbers consistent with the rest of the Arabic UI.
  return locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'
}

function weekdayName(day, locale) {
  const value = asText(day).toLowerCase()
  const index = WEEKDAYS.findIndex((name) => name === value || name.startsWith(value.slice(0, 3)))
  if (!value || index < 0) return asText(day)
  // 7 January 2024 was a Sunday, so adding the index lands on the right weekday.
  return new Intl.DateTimeFormat(intlLocale(locale), { weekday: 'long', timeZone: 'UTC' }).format(
    new Date(Date.UTC(2024, 0, 7 + index)),
  )
}

function calendarDate(value, locale) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(asText(value))
  if (!match) return asText(value)
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])))
  return new Intl.DateTimeFormat(intlLocale(locale), {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(date)
}

function seconds(value, locale) {
  const n = Number(value)
  if (!Number.isFinite(n) || n < 0) return ''
  return new Intl.NumberFormat(intlLocale(locale), {
    style: 'unit',
    unit: 'second',
    unitDisplay: 'short',
  }).format(n)
}

/** Only in-app paths are followed, never external URLs. */
function safeRoute(payload) {
  const route = asText(payload.route || payload.link)
  return route.startsWith('/') && !route.startsWith('//') ? route : ''
}

function statusOf(payload) {
  return asText(payload.status || asObject(payload.lecture_request).status).toLowerCase()
}

/** Payloads may carry an Arabic variant as "<key>_ar"; each language prefers its own. */
function localized(payload, key, locale) {
  const plain = asText(payload[key])
  const arabic = asText(payload[`${key}_ar`])
  return locale === 'ar' ? arabic || plain : plain || arabic
}

function courseLabel(source, t, locale) {
  const course = asObject(source.course)
  const code = asText(course.code || source.course_code)
  const name = asText(course.name) || localized(source, 'course_name', locale)
  const label = [code, name].filter(Boolean).join(' — ')
  return label || t(`${KEY}.content.yourLecture`)
}

function roleLabel(payload, { t, te, locale }) {
  const code = asText(payload.role_code)
  if (code && te(`roles.${code}`)) return t(`roles.${code}`)
  return (
    asText(locale === 'ar' ? payload.role_name_ar || payload.role_name_en : payload.role_name_en) ||
    code
  )
}

function localizedContent(type, payload, status, i18n) {
  const { t, te, locale } = i18n
  const text = (name, params) => ({
    title: t(`${KEY}.content.${name}.title`),
    message: t(`${KEY}.content.${name}.message`, params),
  })

  if (PLAIN_TYPES.has(type)) return text(type)

  switch (type) {
    case 'lecture_request_reviewed': {
      // Students get the session details; the requesting instructor gets the status.
      const session = asObject(payload.schedule_session)
      if (Object.keys(session).length || Object.keys(asObject(payload.lecture_request)).length) {
        return text('lecture_change_reviewed', { course: isolate(courseLabel(session, t, locale)) })
      }
      const statusLabel = te(`${KEY}.status.${status}`) ? t(`${KEY}.status.${status}`) : status
      return text('lecture_request_reviewed', { status: isolate(statusLabel) })
    }
    case 'availability_updated':
      return text(type, {
        name: isolate(payload.instructor_name) || t(`${KEY}.content.anInstructor`),
      })
    case 'role_changed':
      return text(type, { role: isolate(roleLabel(payload, i18n)) })
    case 'semester_activated':
      return text(type, { semester: isolate(payload.semester_name) })
    case 'section_assigned':
      return text(type, { course: isolate(courseLabel(payload, t, locale)) })
    case 'room_unavailable':
      return text(type, {
        room: isolate(localized(payload, 'room_name', locale)) || t(`${KEY}.content.aRoom`),
      })
    default:
      return null
  }
}

function detailsFor(type, payload, { t, locale }) {
  if (type === 'schedule_generation_completed') {
    const details = []
    if (Number(payload.sessions) > 0) {
      details.push({
        key: 'sessions',
        icon: 'bi bi-grid-3x3-gap',
        label: t(`${KEY}.details.sessions`),
        value: new Intl.NumberFormat(intlLocale(locale)).format(Number(payload.sessions)),
      })
    }
    const duration = seconds(payload.duration_seconds, locale)
    if (duration) {
      details.push({
        key: 'duration',
        icon: 'bi bi-stopwatch',
        label: t(`${KEY}.details.duration`),
        value: duration,
      })
    }
    return details
  }

  if (type === 'section_assigned' && asText(payload.section_name)) {
    return [
      {
        key: 'section',
        icon: 'bi bi-collection',
        label: t(`${KEY}.details.section`),
        value: isolate(payload.section_name),
      },
    ]
  }

  const session = asObject(payload.schedule_session)
  if (!Object.keys(session).length) return []

  const details = []
  const section = asText(asObject(session.section).section_name)
  const course = courseLabel(session, t, locale)
  details.push({
    key: 'lecture',
    icon: 'bi bi-journal-bookmark',
    label: t(`${KEY}.details.lecture`),
    value: isolate(section ? `${course} (${section})` : course),
  })

  const requested = asText(asObject(payload.lecture_request).requested_date)
  if (requested) {
    details.push({
      key: 'date',
      icon: 'bi bi-calendar-event',
      label: t(`${KEY}.details.date`),
      value: calendarDate(requested, locale),
    })
  }

  const start = asText(session.start_time)
  const end = asText(session.end_time)
  if (start && end) {
    const day = weekdayName(session.day_of_week || session.day_value, locale)
    details.push({
      key: 'time',
      icon: 'bi bi-clock',
      label: t(`${KEY}.details.time`),
      // Isolated so the range never flips to "11:30–10:00" in right-to-left text.
      value: [day, isolate(`${start}–${end}`)].filter(Boolean).join(' · '),
    })
  }

  const room = asText(asObject(session.room).name)
  if (room) {
    details.push({
      key: 'room',
      icon: 'bi bi-door-open',
      label: t(`${KEY}.details.room`),
      value: isolate(room),
    })
  }

  return details
}

/**
 * @param {object} notification  row from the API or a realtime push
 * @param {{ t: Function, te: Function, locale: string }} i18n
 */
export function presentNotification(notification, i18n) {
  const { t, te } = i18n
  const type = asText(notification?.type).toLowerCase()
  const payload = asObject(notification?.payload)
  const status = statusOf(payload)

  let meta = TYPE_META[type] ?? FALLBACK_META
  if (type === 'lecture_request_reviewed' && REVIEW_META[status]) {
    meta = { ...meta, ...REVIEW_META[status] }
  }

  const content = localizedContent(type, payload, status, i18n)

  return {
    ...meta,
    type,
    typeLabel: te(`${KEY}.types.${type}`)
      ? t(`${KEY}.types.${type}`)
      : t(`${KEY}.content.fallbackTitle`),
    title: content?.title || asText(notification?.title) || t(`${KEY}.content.fallbackTitle`),
    message: content ? content.message : asText(notification?.message),
    details: detailsFor(type, payload, i18n),
    route: safeRoute(payload),
  }
}

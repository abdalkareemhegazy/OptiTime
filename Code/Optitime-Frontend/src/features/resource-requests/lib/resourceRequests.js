/**
 * Resource requests as the screens read them (Phase 5, step 4).
 *
 * A teacher asks, for one of their lectures, for a room of a kind (a lab for
 * three practical weeks), portable equipment (ten laptops), or anything else,
 * over one sitting or a run of weeks. The coordinator approves it with a room
 * or units free at every sitting, refuses it, or cancels it; once its
 * sittings are over it is fulfilled.
 */
import { iconForCategory } from '@/features/equipment/lib/equipment'
import { addDays } from '@/lib/clock'
import { sayDate } from '@/lib/formats'
import { localName, text } from '@/lib/names'

export const KEY = 'pages.resourceRequests'

export const TYPES = ['room', 'equipment', 'other']

export const TYPE_ICONS = {
  room: 'bi bi-door-open',
  equipment: 'bi bi-laptop',
  other: 'bi bi-box-seam',
}

const STATUSES = ['pending', 'approved', 'rejected', 'cancelled', 'fulfilled']

export const STATUS_ICONS = {
  pending: 'bi bi-hourglass-split',
  approved: 'bi bi-check2-circle',
  rejected: 'bi bi-x-octagon',
  cancelled: 'bi bi-slash-circle',
  fulfilled: 'bi bi-check2-all',
}

const OPEN = ['pending', 'approved']

/** The kinds of room a teacher asks for, broadest first. */
export const ROOM_FAMILIES = ['lab', 'hall', 'class']

/** How close a first sitting makes a waiting request pressing. */
const SOON_DAYS = 3

/** What was asked for: an icon, a name and a line of detail. */
function describeWhat(row, { t, locale }) {
  if (row.request_type === 'room') {
    const title = row.room_type
      ? t(`pages.roomsManagement.types.${row.room_type}`)
      : row.room_family
        ? t(`${KEY}.what.family.${row.room_family}`)
        : t(`${KEY}.what.anyRoom`)
    const detail = [
      ...row.feature_list.map((feature) => localName(feature, locale)),
      row.min_seats ? t(`${KEY}.what.seats`, { count: row.min_seats }) : '',
    ]
      .filter(Boolean)
      .join(' · ')
    return { icon: TYPE_ICONS.room, title, detail }
  }
  if (row.request_type === 'equipment') {
    return {
      icon: iconForCategory(row.equipment_category) || TYPE_ICONS.equipment,
      title: localName({ name_ar: row.equipment_name_ar, name_en: row.equipment_name_en }, locale),
      detail: t(`${KEY}.what.quantity`, { count: row.quantity }),
    }
  }
  return { icon: TYPE_ICONS.other, title: text(row.item), detail: '' }
}

/** The dates in a line: one sitting, or a run of weeks with how many. */
function datesLine(row, { t, locale }) {
  const { count = 0 } = row.sittings ?? {}
  if (count <= 1 || row.first_date === row.last_date) {
    return sayDate(row.sittings?.next || row.first_date, locale)
  }
  return t(`${KEY}.dates.series`, {
    from: sayDate(row.first_date, locale, { weekday: false }),
    to: sayDate(row.last_date, locale, { weekday: false }),
    count,
  })
}

/** Everything a card, the review panel and the filters read. */
export function decorateRequest(row, { t, locale, today }) {
  const lecture = row.lecture ?? {}
  const sittings = row.sittings ?? {}
  const open = OPEN.includes(row.status)
  return {
    id: row.id,
    row,
    reference: row.reference,
    type: row.request_type,
    status: STATUSES.includes(row.status) ? row.status : 'pending',
    open,
    what: describeWhat(row, { t, locale }),
    lecture: {
      gone: Boolean(lecture.gone),
      label: text(lecture.label),
      code: text(lecture.course?.code),
      name: localName(lecture.course, locale),
      section: text(lecture.section),
      day: lecture.day || '',
      start: lecture.start || '',
      end: lecture.end || '',
      seats: lecture.seats || 0,
      roomCode: text(lecture.room?.code),
      roomName: localName(lecture.room, locale),
      teacher: localName(lecture.instructor, locale),
    },
    firstDate: row.first_date || '',
    lastDate: row.last_date || '',
    count: sittings.count ?? 0,
    coming: sittings.coming ?? 0,
    next: sittings.next || '',
    datesLine: datesLine(row, { t, locale }),
    // A waiting request whose first sitting is days away.
    soon:
      row.status === 'pending' &&
      Boolean(sittings.next) &&
      sittings.next <= addDays(today, SOON_DAYS),
    over: open && (sittings.coming ?? 0) === 0,
    givenRoom: row.room,
    units: row.units,
    notes: text(row.review_notes),
    reason: text(row.reason),
    requester: localName(row.requester, locale),
    reviewer: localName(row.reviewed_by, locale),
    reviewedAt: row.reviewed_at || '',
    closedAt: row.closed_at || '',
    createdAt: row.created_at || '',
    attention: row.attention,
    allowed: row.allowed,
  }
}

/** The filters' chips on the coordinator's list. */
export const FOCUS_FILTERS = {
  all: () => true,
  soon: (view) => view.soon,
  attention: (view) => view.attention.length > 0,
  room: (view) => view.type === 'room',
  equipment: (view) => view.type === 'equipment',
  other: (view) => view.type === 'other',
}

const SORTERS = {
  // The sooner its sittings, the sooner it wants an answer.
  next: (a, b) =>
    (a.next || '9999').localeCompare(b.next || '9999') || a.createdAt.localeCompare(b.createdAt),
  newest: (a, b) => b.createdAt.localeCompare(a.createdAt),
  closed: (a, b) => (b.closedAt || '').localeCompare(a.closedAt || ''),
}

export function filterRequests(
  views,
  { query = '', focus = 'all', status = '', sort = 'next' } = {},
) {
  const needle = query.trim().toLowerCase()
  const keep = FOCUS_FILTERS[focus] ?? FOCUS_FILTERS.all
  return views
    .filter((view) => {
      if (!keep(view)) return false
      if (status && view.status !== status) return false
      if (!needle) return true
      return [
        view.reference,
        view.what.title,
        view.lecture.code,
        view.lecture.name,
        view.lecture.label,
        view.lecture.teacher,
        view.requester,
        view.givenRoom?.code,
        ...view.units.map((unit) => unit.asset_tag),
      ].some((value) =>
        String(value || '')
          .toLowerCase()
          .includes(needle),
      )
    })
    .sort(SORTERS[sort] || SORTERS.next)
}

export function focusCounts(views) {
  return Object.fromEntries(
    Object.entries(FOCUS_FILTERS).map(([key, keep]) => [key, views.filter(keep).length]),
  )
}

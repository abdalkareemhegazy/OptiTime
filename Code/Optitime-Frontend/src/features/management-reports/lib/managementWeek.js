/**
 * Reading a management report, with nothing left to chance at the edges.
 *
 * All of this is pure so it can be tested without a browser, and so the home
 * screen and the reports page shape the same payload the same way — the two
 * used to read different endpoints and could disagree about the same term.
 */

export const DAY_ORDER = Object.freeze([
  'saturday',
  'sunday',
  'monday',
  'tuesday',
  'wednesday',
  'thursday',
  'friday',
])

/** Readings the screen shows as a proportion, not a raw rate. */
export const TONES = Object.freeze(['idle', 'light', 'healthy', 'tight'])

const num = (value, fallback = 0) => {
  const parsed = typeof value === 'number' ? value : Number(value)
  return Number.isFinite(parsed) ? parsed : fallback
}

const text = (value) => `${value ?? ''}`.trim()

/** A rate on the wire is 0..1; a reader wants 0..100 with no decimal noise. */
export function percent(rate) {
  return Math.max(0, Math.min(100, Math.round(num(rate) * 100)))
}

/** Hours, to one place, without a trailing `.0` on a whole number. */
export function hours(value) {
  const parsed = Math.round(num(value) * 10) / 10
  return Number.isInteger(parsed) ? `${parsed}` : parsed.toFixed(1)
}

/**
 * How a utilisation reading should be read.
 *
 * A room at 4% and a room at 96% are both "not normal", and a single colour
 * ramp would paint them the same shade of pale. They are different problems.
 */
export function toneFor(rate) {
  const value = percent(rate)
  if (value >= 85) return 'tight'
  if (value >= 45) return 'healthy'
  if (value > 0) return 'light'
  return 'idle'
}

/** Whether a finding is worth colouring as a problem. */
export function alertTone(code) {
  if (code === 'conflicts' || code === 'overloaded') return 'warn'
  if (code === 'idle_rooms' || code === 'idle_instructors' || code === 'underloaded') return 'info'
  return 'note'
}

/**
 * The overview, with every field the screen reads guaranteed to exist.
 *
 * A dashboard that reads `payload.occupancy.occupancy_rate` off a failed
 * request is one optional chain away from a blank screen, so the shape is
 * settled here once.
 */
export function normalizeOverview(raw) {
  const source = raw && typeof raw === 'object' ? raw : {}
  const totals = source.totals ?? {}
  const occupancy = source.occupancy ?? {}
  const labs = source.labs ?? {}
  const compliance = source.compliance ?? {}
  const grading = source.grading ?? {}
  const instructors = source.instructors ?? {}
  const requests = source.requests ?? {}
  const catalogue = source.catalogue ?? {}

  return {
    state: text(source.state) || 'no_semester',
    semester: source.semester ?? null,
    plan: source.plan ?? null,
    frame: {
      days: Array.isArray(source.frame?.days) ? source.frame.days : [],
      dayStart: text(source.frame?.day_start),
      dayEnd: text(source.frame?.day_end),
      hoursPerDay: num(source.frame?.teaching_hours_per_day),
      hoursPerWeek: num(source.frame?.teaching_hours_per_week),
    },
    catalogue: {
      courses: num(catalogue.courses),
      offerings: num(catalogue.offerings),
      rooms: num(catalogue.rooms),
      labs: num(catalogue.labs),
      resources: num(catalogue.resources),
      instructors: num(catalogue.instructors),
      students: num(catalogue.students),
    },
    totals: {
      sessions: num(totals.sessions),
      weeklyHours: num(totals.weekly_hours),
      rooms: num(totals.rooms),
      roomsUsed: num(totals.rooms_used),
      labRooms: num(totals.lab_rooms),
      instructors: num(totals.instructors),
      sections: num(totals.sections),
      seats: num(totals.seats),
      students: num(totals.students),
    },
    occupancy: {
      bookedHours: num(occupancy.booked_hours),
      availableHours: num(occupancy.available_hours),
      rate: num(occupancy.occupancy_rate),
      usedRooms: num(occupancy.used_rooms),
      totalRooms: num(occupancy.total_rooms),
      idleRooms: num(occupancy.idle_rooms),
    },
    labs: {
      rooms: num(labs.lab_rooms),
      hours: num(labs.lab_hours),
      availableHours: num(labs.lab_available_hours),
      rate: num(labs.lab_rate),
    },
    week: Array.isArray(source.week) ? source.week.map(normalizeDay) : [],
    busiestDay: source.busiest_day ? normalizeDay(source.busiest_day) : null,
    quietestDay: source.quietest_day ? normalizeDay(source.quietest_day) : null,
    peak: source.peak ? normalizeWindow(source.peak) : null,
    compliance: {
      ok: compliance.ok !== false,
      total: num(compliance.total),
      byType:
        compliance.by_type && typeof compliance.by_type === 'object' ? compliance.by_type : {},
    },
    grading: {
      students: num(grading.students),
      seats: num(grading.seats),
      graded: num(grading.graded),
      remaining: num(grading.remaining),
      progress: num(grading.progress),
      closed: num(grading.closed),
      open: num(grading.open),
    },
    instructors: {
      total: num(instructors.total),
      teaching: num(instructors.teaching),
      idle: num(instructors.idle),
      over: num(instructors.over),
      under: num(instructors.under),
      ok: num(instructors.ok),
      averageHours: num(instructors.average_hours),
      busiest: Array.isArray(instructors.busiest)
        ? instructors.busiest.map((row) => ({
            id: text(row?.id),
            name: text(row?.name),
            hours: num(row?.hours),
            min: num(row?.min),
            max: num(row?.max),
            sessions: num(row?.sessions),
            state: text(row?.state) || 'ok',
          }))
        : [],
    },
    requests: {
      pending: num(requests.pending),
      approved: num(requests.approved),
      rejected: num(requests.rejected),
      total: num(requests.total),
    },
    alerts: Array.isArray(source.alerts)
      ? source.alerts
          .filter((row) => text(row?.code) && num(row?.count) > 0)
          .map((row) => ({
            code: text(row.code),
            count: num(row.count),
            tone: alertTone(text(row.code)),
          }))
      : [],
  }
}

export function normalizeDay(raw) {
  const source = raw && typeof raw === 'object' ? raw : {}
  return {
    day: text(source.day),
    scheduled: source.scheduled !== false,
    sessions: num(source.sessions),
    hours: num(source.hours),
    rooms: num(source.rooms),
    instructors: num(source.instructors),
    share: num(source.share),
  }
}

export function normalizeWindow(raw) {
  const source = raw && typeof raw === 'object' ? raw : {}
  return {
    day: text(source.day),
    start: text(source.start),
    end: text(source.end),
    minutes: num(source.minutes),
    concurrent: num(source.concurrent),
    roomsUsed: num(source.rooms_used),
    roomsTotal: num(source.rooms_total),
    instructors: num(source.instructors),
    seats: num(source.seats),
    loadRate: num(source.load_rate),
  }
}

/**
 * The reader's own language first, the other as a fallback.
 *
 * Both names are on the wire for every named thing, and the server resolves a
 * `name` of its own Arabic-first. Reading that field would hand an English
 * reader Arabic room names — the mirror of the defect fixed on the timetables,
 * where an Arabic reader was handed English ones.
 */
export function pickName(source, base, arabicFirst) {
  const ar = text(source?.[`${base}_ar`])
  const en = text(source?.[`${base}_en`])
  const first = arabicFirst ? ar : en
  const second = arabicFirst ? en : ar
  return first || second || text(source?.[base])
}

export function normalizeRoom(raw, arabicFirst = true) {
  const source = raw && typeof raw === 'object' ? raw : {}
  return {
    id: text(source.id),
    name: pickName(source, 'name', arabicFirst),
    nameEn: text(source.name_en),
    type: text(source.type),
    status: text(source.status),
    capacity: num(source.capacity),
    sessions: num(source.sessions),
    hours: num(source.hours),
    availableHours: num(source.available_hours),
    rate: num(source.rate),
    busiestDay: text(source.busiest_day),
    daysUsed: num(source.days_used),
    daysOpen: num(source.days_open),
    overCapacity: num(source.over_capacity),
    nonLabSessions: num(source.non_lab_sessions),
    tone: toneFor(source.rate),
  }
}

export function normalizeResource(raw, arabicFirst = true) {
  const source = raw && typeof raw === 'object' ? raw : {}
  return {
    id: text(source.id),
    name: pickName(source, 'name', arabicFirst),
    type: text(source.type),
    status: text(source.status),
    quantity: num(source.quantity),
    location: pickName(source, 'location', arabicFirst),
    rooms: num(source.rooms),
    hours: num(source.hours),
    share: num(source.share),
  }
}

export function normalizeViolation(raw, arabicFirst = true) {
  const source = raw && typeof raw === 'object' ? raw : {}
  const subject = source.subject ?? {}
  return {
    type: text(source.type) || 'unknown',
    day: text(source.day),
    start: text(source.start),
    end: text(source.end),
    subject: {
      kind: text(subject.kind),
      // A capacity or a time frame is the same in either language.
      name: subject.kind === 'room' ? pickName(subject, 'name', arabicFirst) : text(subject.name),
      needed: subject.needed == null ? null : num(subject.needed),
      available: subject.available == null ? null : num(subject.available),
    },
    sessions: Array.isArray(source.sessions)
      ? source.sessions.map((row) => normalizeSessionRow(row, arabicFirst))
      : [],
  }
}

/** One timetabled lecture, as the reports name it. */
export function normalizeSessionRow(raw, arabicFirst = true) {
  const source = raw && typeof raw === 'object' ? raw : {}
  return {
    id: text(source.id),
    code: text(source.code),
    course: pickName(source, 'course', arabicFirst),
    section: text(source.section),
    room: pickName(source, 'room', arabicFirst),
    instructor: text(source.instructor),
    day: text(source.day),
    start: text(source.start),
    end: text(source.end),
  }
}

/**
 * The week in day order, with every open day present even if nothing runs on it.
 *
 * A day missing from the payload used to vanish from the chart, which reads as
 * "there is no Wednesday" rather than "nothing is timetabled on Wednesday".
 */
export function fillWeek(days, openDays) {
  const byDay = new Map((days ?? []).map((row) => [row.day, row]))
  const names = [...new Set([...(openDays ?? []), ...byDay.keys()])]
  names.sort((a, b) => dayIndex(a) - dayIndex(b))
  return names.map(
    (day) =>
      byDay.get(day) ?? {
        day,
        scheduled: (openDays ?? []).includes(day),
        sessions: 0,
        hours: 0,
        rooms: 0,
        instructors: 0,
        share: 0,
      },
  )
}

/**
 * The wording key for a day.
 *
 * The API names days in full (`sunday`) because that is unambiguous, while the
 * wording files have carried short keys (`sun`) since the first timetable, so
 * the two are joined here rather than by duplicating seven strings.
 */
const SHORT_DAYS = Object.freeze({
  saturday: 'sat',
  sunday: 'sun',
  monday: 'mon',
  tuesday: 'tue',
  wednesday: 'wed',
  thursday: 'thu',
  friday: 'fri',
})

export function dayKey(day) {
  const name = `${day ?? ''}`.toLowerCase()
  return SHORT_DAYS[name] ?? name
}

export function dayIndex(day) {
  const index = DAY_ORDER.indexOf(`${day ?? ''}`.toLowerCase())
  return index < 0 ? DAY_ORDER.length : index
}

/** The tallest bar, so a chart of one day is not a full-height block. */
export function peakOf(rows, key = 'hours') {
  return (rows ?? []).reduce((top, row) => Math.max(top, num(row?.[key])), 0)
}

/** A bar's height as a share of the tallest, never zero-width when non-zero. */
export function barHeight(value, top) {
  const amount = num(value)
  const ceiling = num(top)
  if (amount <= 0 || ceiling <= 0) return 0
  return Math.max(4, Math.round((amount / ceiling) * 100))
}

/** Findings grouped for reading: the commonest kind first. */
export function violationGroups(violations) {
  const groups = new Map()
  for (const row of violations ?? []) {
    const list = groups.get(row.type) ?? []
    list.push(row)
    groups.set(row.type, list)
  }
  return [...groups.entries()]
    .map(([type, rows]) => ({ type, count: rows.length, rows }))
    .sort((a, b) => b.count - a.count || a.type.localeCompare(b.type))
}

/**
 * A refusal turned into something the reader's own language can answer.
 *
 * The panels used to print `error.message` — an English sentence from the HTTP
 * layer — into an Arabic page.
 */
export function reportErrorKey(error) {
  const status = Number(error?.status ?? error?.response?.status ?? 0)
  if (status === 403) return 'forbidden'
  if (status === 404) return 'missing'
  if (status >= 500) return 'server'
  if (status === 0) return 'offline'
  return 'failed'
}

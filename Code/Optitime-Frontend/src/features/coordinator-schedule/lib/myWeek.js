/**
 * One person's week, as their own timetable page reads it: their subjects
 * with the hours they actually have in each, and the week on its dates.
 *
 * Hours are counted from the person's own lectures only — the sections they
 * sit or teach, each lecture as long as it runs — never from a course's
 * credit hours or the hours it carries on paper: a course of four credit
 * hours may be a three-hour lecture and a two-hour lab for one student. A
 * lecture held every other week counts for half a week on average.
 *
 * The week on its dates comes from the calendar (App\Services\Calendar\
 * LectureOccurrences): each lecture on the dates it is held this term, with
 * what changed it — called off, moved to another date or here from one, in
 * another room, a make-up.
 */

import { courseHue } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks, weeklyShare } from '@/features/coordinator-schedule/lib/weekPattern'
import { localText } from '@/lib/names'
import { addDays, fromYmd, hoursOf, toMinutes, toYmd, weekStartOf } from '@/lib/clock'

const WEEKDAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']

export function minutesOf(item) {
  const span = toMinutes(item?.end) - toMinutes(item?.start)
  return Number.isFinite(span) && span > 0 ? span : 0
}

/** The short weekday ("sun") a date falls on. */
export function weekdayOf(key) {
  const date = fromYmd(key)
  return date ? WEEKDAYS[date.getDay()] : ''
}

/** A lecture's kind: its section's, a lab or the lectures' part. */
function kindOf(session) {
  return `${session?.section_type || session?.type || ''}` === 'lab' ? 'lab' : 'theory'
}

/**
 * The person's subjects, each once, with the hours they have in it a week:
 * its lectures and its lab apart, the sections they are in, who teaches it
 * (a student's view) or how many sit it (a teacher's), and its share of
 * the week. Heaviest first.
 *
 * @param {Array<object>} sessions the person's lectures (board sessions)
 */
export function subjectsOf(sessions) {
  const map = new Map()
  for (const session of sessions) {
    const key = `${session.course_id || session.course_code || session.course_name || session.id}`
    const subject = map.get(key) ?? {
      key,
      code: `${session.course_code || ''}`,
      name: `${session.course_name || ''}`,
      nameAr: `${session.course_name_ar || session.course_name || ''}`,
      nameEn: `${session.course_name_en || session.course_name || ''}`,
      hue: courseHue(session.course_code || session.course_id || key),
      minutes: 0,
      lectures: 0,
      alternates: false,
      parts: { theory: null, lab: null },
      teachers: new Set(),
      students: new Set(),
      sessionIds: new Set(),
    }
    const kind = kindOf(session)
    const part = subject.parts[kind] ?? {
      kind,
      minutes: 0,
      lectures: 0,
      sections: new Set(),
      alternates: false,
    }
    const share = weeklyShare(session.week_pattern)
    const minutes = minutesOf(session) * share
    part.minutes += minutes
    part.lectures += 1
    if (session.section_name) part.sections.add(session.section_name)
    if (share < 1) {
      part.alternates = true
      subject.alternates = true
    }
    subject.parts[kind] = part
    subject.minutes += minutes
    subject.lectures += 1
    if (session.instructor_name) subject.teachers.add(session.instructor_name)
    for (const student of session.students ?? []) if (student?.id) subject.students.add(student.id)
    subject.sessionIds.add(`${session.id}`)
    map.set(key, subject)
  }
  const total = [...map.values()].reduce((sum, subject) => sum + subject.minutes, 0)
  return [...map.values()]
    .map((subject) => ({
      ...subject,
      hours: hoursOf(subject.minutes),
      share: total > 0 ? Math.round((subject.minutes / total) * 100) : 0,
      parts: ['theory', 'lab']
        .map((kind) => subject.parts[kind])
        .filter(Boolean)
        .map((part) => ({ ...part, hours: hoursOf(part.minutes), sections: [...part.sections] })),
      teachers: [...subject.teachers],
      students: subject.students.size,
    }))
    .sort((a, b) => b.minutes - a.minutes || a.code.localeCompare(b.code))
}

/** The week's hours as the person's lectures give them, on average (an alternating lecture counts half). */
export function usualMinutes(sessions) {
  return sessions.reduce(
    (sum, session) => sum + minutesOf(session) * weeklyShare(session.week_pattern),
    0,
  )
}

/* ---- The week on its dates ------------------------------------------------------- */

/** The Saturday a week starts on, and its seven days. */
export function weekOf(anchor = toYmd()) {
  const start = weekStartOf(anchor)
  return {
    start,
    end: addDays(start, 6),
    days: Array.from({ length: 7 }, (_, i) => addDays(start, i)),
  }
}

/**
 * The lectures of the calendar between two dates, each as one sitting: held,
 * called off, moved away or here, in another room, a make-up. The person's
 * own lecture (from their timetable) travels with it, for its details.
 *
 * @param {Array<object>} events mapped calendar events (mapCalendar)
 * @param {Map<string, object>} sessionsById the person's lectures by id
 * @param {string} locale
 */
export function sittingsOf(events, sessionsById, locale) {
  const ar = locale !== 'en'
  return events
    .filter((event) => event.kind === 'lecture')
    .map((event) => {
      const details = event.details ?? {}
      const session = sessionsById.get(`${details.session_id}`) ?? null
      const code = `${details.course_code || session?.course_code || ''}`
      const title = localText(event, 'title', ar ? 'ar' : 'en')
      const name =
        session?.course_name ||
        title
          .replace(/^(تعويض: |Make-up: )/, '')
          .replace(code, '')
          .trim() ||
        code
      const cancelled = Boolean(details.cancelled)
      // A teacher's own lecture someone else teaches that day is not theirs to give (step 9, part 3).
      const covered = Boolean(details.covered)
      const named = (person) =>
        person ? `${ar ? person.name || person.name_en : person.name_en || person.name || ''}` : ''
      return {
        id: `${event.id}`,
        sessionId: `${details.session_id || ''}`,
        session,
        date: event.date,
        day: weekdayOf(event.date),
        start: `${event.from || ''}`.slice(0, 5),
        end: `${event.to || ''}`.slice(0, 5),
        code,
        name,
        kind: `${event.type || ''}` === 'lab' ? 'lab' : 'theory',
        section: `${details.section || session?.section_name || ''}`,
        room: `${ar ? details.room_ar || details.room_en : details.room_en || details.room_ar || ''}`,
        roomBefore: details.moved
          ? `${ar ? details.moved_from_ar || details.moved_from_en : details.moved_from_en || details.moved_from_ar || ''}`
          : '',
        teacher: `${details.teacher || session?.instructor_name || ''}`,
        weeks: normalizeWeeks(details.weeks || session?.week_pattern),
        hue: courseHue(code || details.session_id || event.id),
        cancelled,
        // Moved to another date: not held here; where it went.
        rescheduled: Boolean(details.rescheduled),
        movedTo: details.moved_to ?? null,
        movedIn: Boolean(details.moved_in),
        movedFrom: details.moved_from ?? null,
        makeup: Boolean(details.makeup),
        roomChanged: Boolean(details.moved),
        byCoordinator: Boolean(details.by_coordinator),
        roomProblem: Boolean(details.room_problem),
        // Someone standing in for its teacher: who, and instead of whom; the reader standing in.
        substitute: Boolean(details.substitute),
        covering: Boolean(details.covering),
        covered,
        taughtBy: named(details.taught_by),
        insteadOf: named(details.instead_of),
        held: !cancelled && !covered,
        minutes: minutesOf({ start: event.from, end: event.to }),
      }
    })
    .sort((a, b) => a.date.localeCompare(b.date) || toMinutes(a.start) - toMinutes(b.start))
}

/** Days off and exam pauses in the week, by date: what the calendar says stops classes. */
export function pausesOf(events, days, locale) {
  const ar = locale !== 'en'
  const out = {}
  for (const event of events) {
    if (event.kind !== 'holiday' && event.kind !== 'exam_period') continue
    // A holiday that stops classes, or an exam period that pauses them; the
    // others are said too, without hiding the day's lectures.
    const stops =
      event.kind === 'holiday'
        ? event.details?.affects_classes !== false
        : Boolean(event.details?.suspends_classes)
    for (const key of days) {
      if (event.first <= key && event.last >= key && !out[key]) {
        out[key] = {
          kind: event.kind,
          stops,
          name: localText(event, 'title', ar ? 'ar' : 'en'),
          look: event.look,
        }
      }
    }
  }
  return out
}

/**
 * What is on now, and what is next, from the sittings held: called-off ones
 * skipped. Only today and the days after it in the week shown.
 */
export function liveOf(sittings, now = new Date()) {
  const today = toYmd(now)
  const minutes = now.getHours() * 60 + now.getMinutes()
  const held = sittings.filter((s) => s.held && s.date >= today)
  const current =
    held.find(
      (s) => s.date === today && toMinutes(s.start) <= minutes && toMinutes(s.end) > minutes,
    ) ?? null
  const next =
    held.find((s) => s.date > today || (s.date === today && toMinutes(s.start) > minutes)) ?? null
  const progress = current
    ? Math.round(((minutes - toMinutes(current.start)) / Math.max(1, minutesOf(current))) * 100)
    : 0
  const wait = next ? untilOf(next, now) : null
  return { current, next, progress, wait }
}

/** How long until a sitting starts, in minutes from now. */
function untilOf(sitting, now = new Date()) {
  const date = fromYmd(sitting.date)
  if (!date) return null
  const start = toMinutes(sitting.start)
  date.setHours(Math.floor(start / 60), start % 60, 0, 0)
  return Math.max(0, Math.round((date.getTime() - now.getTime()) / 60000))
}

/** The hours the grid spans: from the first lecture's hour to the last one's, eight to four at least. */
export function spanOf(items, { from = 8 * 60, to = 16 * 60 } = {}) {
  let first = from
  let last = to
  for (const item of items) {
    const start = toMinutes(item.start)
    const end = toMinutes(item.end)
    if (Number.isFinite(start)) first = Math.min(first, start)
    if (Number.isFinite(end)) last = Math.max(last, end)
  }
  return { from: Math.floor(first / 60) * 60, to: Math.ceil(last / 60) * 60 }
}

/**
 * Lectures that run at the same time on a day, side by side: each gets a
 * lane and how many lanes its cluster has.
 */
export function lanesOf(items) {
  const sorted = [...items].sort(
    (a, b) => toMinutes(a.start) - toMinutes(b.start) || toMinutes(b.end) - toMinutes(a.end),
  )
  const out = new Map()
  let cluster = []
  let clusterEnd = -1
  const close = () => {
    const lanes = []
    for (const item of cluster) {
      let lane = lanes.findIndex((end) => end <= toMinutes(item.start))
      if (lane < 0) {
        lane = lanes.length
        lanes.push(0)
      }
      lanes[lane] = toMinutes(item.end)
      out.set(item.id, { lane, of: 0 })
    }
    for (const item of cluster) out.get(item.id).of = lanes.length
    cluster = []
  }
  for (const item of sorted) {
    if (cluster.length && toMinutes(item.start) >= clusterEnd) close()
    cluster.push(item)
    clusterEnd = Math.max(clusterEnd, toMinutes(item.end))
  }
  if (cluster.length) close()
  return out
}

/**
 * Words for the term's dated sittings (Phase 6, step 9), shared by the page,
 * its day list, a section's sittings and a sitting's panel.
 */

import { localName } from '@/lib/names'
import { sayDate } from '@/lib/formats'

export const KEY = 'pages.termSessions'

const LRI = String.fromCharCode(0x2066)
const PDI = String.fromCharCode(0x2069)

/** «08:00–10:00», kept in that order inside Arabic text. */
function timeRange(start, end) {
  return start && end ? `${LRI}${start}–${end}${PDI}` : ''
}

/** A room as people say it: its name, else its code. */
export function roomName(room, locale) {
  if (!room) return ''
  return localName(room, locale) || String(room.code ?? '')
}

/** "CS101 · S1": a sitting's course and section, short. */
export function sittingLabel(sitting) {
  return [sitting?.course?.code, sitting?.section?.name].filter(Boolean).join(' · ')
}

/** «Tuesday 20 October, 08:00–10:00»: where a sitting stands in time. */
export function whenText(place, locale) {
  if (!place?.date) return ''
  const day = sayDate(place.date, locale)
  const time = timeRange(place.start, place.end)
  return time ? `${day}${locale === 'en' ? ',' : '،'} ${time}` : day
}

/** Whether a sitting was changed in any way: called off, moved, made up. */
export function isChanged(sitting) {
  return (
    sitting?.status === 'cancelled' ||
    sitting?.status === 'rescheduled' ||
    sitting?.kind === 'makeup' ||
    sitting?.kind === 'moved' ||
    Boolean(sitting?.planned_room) ||
    // Taught by a substitute, or waiting for one (step 9, part 3).
    Boolean(sitting?.planned_teacher) ||
    Boolean(sitting?.substitution)
  )
}

/**
 * What a sitting's state says in a chip: called off and why, moved to
 * another date (where to) or here from one (where from), moved to another
 * room and why, a make-up; null for a sitting held as planned.
 *
 * @returns {{ tone: string, icon: string, text: string } | null}
 */
export function changeNote(sitting, t, locale) {
  const source = sitting?.change?.source ?? ''
  const reference = sitting?.change?.reference ?? ''
  // A room report or a request is named by its reference, to look it up.
  const cite = (text) => (reference ? `${text} · ${LRI}${reference}${PDI}` : text)
  if (sitting?.status === 'rescheduled') {
    const to = sitting.moved_to
    return {
      tone: 'moved',
      icon: 'bi bi-calendar-event',
      text: to
        ? t(`${KEY}.change.rescheduled`, { when: whenText(to, locale) })
        : t(`${KEY}.change.rescheduledAway`),
    }
  }
  if (sitting?.status === 'cancelled') {
    const known = ['apology', 'room_problem', 'coordinator'].includes(source) ? source : 'other'
    const makeup = (sitting.makeups ?? []).find((item) => item.status !== 'cancelled')
    const text = cite(t(`${KEY}.change.cancelled.${known}`))
    return {
      tone: 'bad',
      icon: 'bi bi-x-octagon',
      text: makeup
        ? `${text} · ${t(`${KEY}.change.madeUpOn`, { when: whenText(makeup, locale) })}`
        : text,
    }
  }
  if (sitting?.kind === 'moved') {
    const from = sitting.original
    return {
      tone: 'moved',
      icon: 'bi bi-calendar-event',
      text: from
        ? t(`${KEY}.change.movedIn`, { when: whenText(from, locale) })
        : t(`${KEY}.change.movedInAway`),
    }
  }
  if (sitting?.kind === 'makeup') {
    const of = sitting.original
    return {
      tone: 'makeup',
      icon: 'bi bi-arrow-repeat',
      text: of
        ? t(`${KEY}.change.makeupOf`, { date: sayDate(of.date, locale) })
        : t(`${KEY}.change.makeup`),
    }
  }
  // Someone standing in for its teacher, proposed, or awaited (step 9, part 3).
  if (sitting?.planned_teacher) {
    return {
      tone: 'covered',
      icon: 'bi bi-person-check',
      text: t(`${KEY}.change.substitute`, {
        name: localName(sitting.teacher, locale),
        instead: localName(sitting.planned_teacher, locale),
      }),
    }
  }
  if (sitting?.substitution?.state === 'proposed' && sitting.substitution.substitute) {
    return {
      tone: 'info',
      icon: 'bi bi-person-plus',
      text: t(`${KEY}.change.substituteProposed`, {
        name: localName(sitting.substitution.substitute, locale),
      }),
    }
  }
  if (sitting?.substitution?.state === 'needed') {
    return {
      tone: 'needs',
      icon: 'bi bi-person-exclamation',
      text: t(`${KEY}.change.needsSubstitute`),
    }
  }
  if (sitting?.planned_room) {
    const known = ['room_problem', 'resource_request', 'coordinator'].includes(source)
      ? source
      : 'other'
    return {
      tone: 'moved',
      icon: 'bi bi-signpost-split',
      text: cite(
        t(`${KEY}.change.moved.${known}`, { room: roomName(sitting.planned_room, locale) }),
      ),
    }
  }
  return null
}

/** The sittings of a day, under the time they start at. */
export function bySlot(sittings) {
  const slots = new Map()
  for (const sitting of sittings ?? []) {
    const key = sitting.start || '—'
    if (!slots.has(key)) slots.set(key, [])
    slots.get(key).push(sitting)
  }
  return [...slots.entries()].map(([start, items]) => ({ start, items }))
}

/** What stands in the way of a place, in words. */
export function problemText(problem, t, locale) {
  const code = `${problem?.code || ''}`
  const name =
    locale === 'en' ? problem?.name_en || problem?.name_ar : problem?.name_ar || problem?.name_en
  const params = {
    course: problem?.course ? `${LRI}${problem.course}${PDI}` : t(`${KEY}.problems.aLecture`),
    time: timeRange(problem?.start, problem?.end),
    name: name || '',
    from: problem?.from ? sayDate(problem.from, locale, { weekday: false }) : '',
    to: problem?.to ? sayDate(problem.to, locale, { weekday: false }) : '',
    capacity: problem?.capacity ?? '',
    size: problem?.size ?? '',
    title: problem?.title || '',
    count: Number(problem?.count) || 0,
  }
  const known = [
    'bad_time',
    'past',
    'outside_teaching',
    'being_laid',
    'holiday',
    'exam_pause',
    'outside_hours',
    'room_out_of_service',
    'room_too_small',
    'room_not_lab',
    'room_taken',
    'teacher_busy',
    'section_busy',
    'room_booked',
    'room_maintenance',
    'students_busy',
  ]
  return t(`${KEY}.problems.${known.includes(code) ? code : 'other'}`, params)
}

const HISTORY_ICONS = {
  cancellation: 'bi bi-x-octagon',
  time_change: 'bi bi-calendar-event',
  room_change: 'bi bi-signpost-split',
  makeup_created: 'bi bi-arrow-repeat',
  reinstated: 'bi bi-arrow-counterclockwise',
  instructor_change: 'bi bi-person-check',
}

/**
 * One line of a sitting's history: what happened, where it came from and who
 * decided it.
 *
 * @returns {{ icon: string, tone: string, title: string, by: string }}
 */
export function historyItem(change, t, locale) {
  const type = `${change?.type || ''}`
  const after = change?.new ?? {}
  const before = change?.old ?? {}
  let title
  if (type === 'time_change') {
    title = t(`${KEY}.history.time_change`, { when: whenText(after, locale) })
  } else if (type === 'room_change') {
    title = t(`${KEY}.history.room_change`, {
      from: roomName(before.room, locale) || '—',
      to: roomName(after.room, locale) || '—',
    })
  } else if (type === 'makeup_created') {
    const moved = change?.sitting?.kind === 'moved'
    title = t(`${KEY}.history.${moved ? 'moved_here' : 'makeup_created'}`, {
      when: whenText(after.date ? after : change?.sitting, locale),
      room: roomName(after.room, locale) || '—',
    })
  } else if (type === 'reinstated') {
    title = t(`${KEY}.history.reinstated`)
  } else if (type === 'instructor_change') {
    title = t(`${KEY}.history.instructor_change`, {
      to: localName(after.teacher, locale) || '—',
      from: localName(before.teacher, locale) || '—',
    })
  } else {
    title = t(`${KEY}.history.cancellation`)
  }
  const source = `${change?.source || ''}`
  const person = change?.by
    ? locale === 'en'
      ? change.by.name_en || change.by.name
      : change.by.name || change.by.name_en
    : ''
  const knownSource = [
    'coordinator',
    'apology',
    'makeup',
    'room_problem',
    'resource_request',
    'substitution',
  ].includes(source)
    ? source
    : 'other'
  const from = t(`${KEY}.history.sources.${knownSource}`)
  const by = [person ? t(`${KEY}.history.by`, { name: person }) : from, change?.reference]
    .filter(Boolean)
    .join(' · ')
  return {
    icon: HISTORY_ICONS[type] || 'bi bi-dot',
    tone:
      type === 'cancellation'
        ? 'bad'
        : type === 'reinstated' || type === 'instructor_change'
          ? 'good'
          : 'info',
    title,
    by,
  }
}

import { dateFormat, numberFormat, sayDate } from '@/lib/formats'
import { fromYmd } from '@/lib/clock'

export const KEY = 'pages.emergency'

/** What becomes of a lecture: another room at its time, another time, called off, or left. */
export const OUTCOMES = ['room', 'move', 'off', 'skip']

export const OUTCOME_ICONS = {
  room: 'bi bi-door-open',
  move: 'bi bi-calendar-event',
  off: 'bi bi-x-octagon',
  skip: 'bi bi-dash-circle',
  nowhere: 'bi bi-exclamation-triangle',
}

/** A fit below this reads as weak and asks for a second look. */
const WEAK_FIT = 50

/** The decision a lecture starts with: its proposed place, else called off. */
export function defaultChoice(row) {
  return row?.options?.length ? 'p0' : 'call_off'
}

/** What a decision makes of a lecture. */
export function outcomeOf(row, choice) {
  if (choice === 'call_off') return 'off'
  if (choice === 'skip' || !choice) return 'skip'
  const place = row?.options?.[Number(`${choice}`.slice(1))]
  return place?.kind === 'move' ? 'move' : place ? 'room' : 'skip'
}

/** The place a decision picks, or null. */
export function placeOf(row, choice) {
  if (!`${choice || ''}`.startsWith('p')) return null
  return row?.options?.[Number(`${choice}`.slice(1))] ?? null
}

/**
 * Whether a lecture asks for a second look: nowhere to go, students busy at
 * the time it moves to, or a weak fit.
 */
export function needsAttention(row, choice) {
  if (!row?.options?.length) return true
  const place = placeOf(row, choice)
  if (!place) return false
  if (place.kind === 'move' && place.impact?.students_busy) return true
  return Number(place.score) < WEAK_FIT
}

/** A decision as a plan keeps it: the move itself, so a plan read again finds it among new places. */
export function serializeChoice(row, choice) {
  if (choice === 'call_off' || choice === 'skip') return { action: choice }
  const place = placeOf(row, choice)
  if (!place) return { action: 'skip' }
  return {
    action: place.kind,
    date: place.date,
    start: place.start,
    end: place.end,
    room_id: place.room?.id ?? null,
  }
}

/** A kept decision found again among a lecture's places; the proposed one when it is gone. */
export function deserializeChoice(row, kept) {
  if (!kept || typeof kept !== 'object') return defaultChoice(row)
  if (kept.action === 'call_off' || kept.action === 'skip') return kept.action
  const index = (row?.options ?? []).findIndex(
    (place) =>
      place.kind === kept.action &&
      place.date === kept.date &&
      place.start === kept.start &&
      (place.room?.id ?? null) === (kept.room_id ?? null),
  )
  return index >= 0 ? `p${index}` : defaultChoice(row)
}

/** The move a decision makes when applied, or null when the lecture is left. */
export function moveOf(row, choice) {
  if (choice === 'skip' || !choice) return null
  if (choice === 'call_off') return { session_id: row.sitting.id, action: 'call_off' }
  const place = placeOf(row, choice)
  if (!place) return null
  return {
    session_id: row.sitting.id,
    action: place.kind,
    date: place.date,
    start: place.start,
    end: place.end,
    room_id: place.room?.id ?? null,
  }
}

/** A date in a few words: "Wed 25 Nov" / «الأربعاء 25 تشرين الثاني». */
export function shortDate(value, locale) {
  const date = fromYmd(value)
  if (!date) return ''
  return dateFormat(locale, {
    weekday: locale === 'ar' ? 'long' : 'short',
    day: 'numeric',
    month: 'short',
  })
    .format(date)
    .replace('،', '')
}

/**
 * Hours as "start–end", kept left to right inside any text: in Arabic a bare
 * "10:00–12:00" would otherwise read "12:00–10:00".
 */
export function hoursText(start, end) {
  return `⁦${start}–${end}⁩`
}

/** A place in a few words: another room at its time, or a date, a time and a room. */
export function placeText(place, t, locale) {
  if (!place) return ''
  if (place.kind === 'room') {
    return t(`${KEY}.place.room`, { room: place.room?.code ?? '' })
  }
  return t(`${KEY}.place.move`, {
    date: sayDate(place.date, locale, { weekday: true }),
    time: hoursText(place.start, place.end),
    room: place.room?.code ?? '',
  })
}

/**
 * Where a decision sends a lecture, as the table shows it: a main line (the
 * room, or the new day with its hours apart) and a quieter one under it.
 */
export function destinationOf(row, choice, t, locale) {
  const outcome = outcomeOf(row, choice)
  const place = placeOf(row, choice)
  if (place?.kind === 'room') {
    return {
      outcome,
      place,
      main: place.room?.code ?? '',
      hours: '',
      sub: t(`${KEY}.dest.sameTime`),
    }
  }
  if (place?.kind === 'move') {
    return {
      outcome,
      place,
      main: shortDate(place.date, locale),
      hours: `${place.start}–${place.end}`,
      sub: t(`${KEY}.dest.inRoom`, { room: place.room?.code ?? '' }),
    }
  }
  if (outcome === 'off') {
    return {
      outcome,
      place: null,
      main: t(`${KEY}.dest.off`),
      hours: '',
      sub: t(`${KEY}.dest.offSub`),
    }
  }
  return {
    outcome,
    place: null,
    main: t(`${KEY}.dest.skip`),
    hours: '',
    sub: t(`${KEY}.dest.skipSub`),
  }
}

/** A fit score's band, for its colour. */
export function fitBand(score) {
  if (score >= 75) return 'high'
  if (score >= WEAK_FIT) return 'mid'
  return 'low'
}

export function number(value, locale) {
  return numberFormat(locale).format(Number(value) || 0)
}

import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { list, object } from '@/api/shapes'

export const classSessionsService = {
  /** A term's figures, each of its days and weeks, the filters' choices, and where its sittings stand. */
  async overview(scope = {}, get = read) {
    const answer = object(await get(`/class-sessions/overview${queryOf(scope)}`))
    return {
      today: answer.today || '',
      terms: list(answer.terms),
      term: answer.term ? object(answer.term) : null,
      inForce: Boolean(answer.in_force),
      build: answer.build ? object(answer.build) : null,
      totals: {
        sittings: 0,
        held: 0,
        upcoming: 0,
        cancelled: 0,
        makeups: 0,
        moved: 0,
        rescheduled: 0,
        weeks: 0,
        ...object(answer.totals),
      },
      days: list(answer.days),
      weeks: list(answer.weeks),
      units: list(answer.units),
      rooms: list(answer.rooms),
      teachers: list(answer.teachers),
      can: { build: false, manage: false, ...object(answer.can) },
    }
  },

  /** The sittings of a date, with why it holds none when it holds none for a reason. */
  async day(asked, get = read) {
    const answer = object(await get(`/class-sessions${queryOf(asked)}`))
    return {
      day: answer.day ? object(answer.day) : null,
      sittings: list(answer.sittings),
    }
  },

  /** A section's sittings across its term, numbered, with the syllabus' topic for each week. */
  async section(sectionId) {
    const answer = object(await read(`/sections/${encodeURIComponent(sectionId)}/sessions`))
    return {
      section: answer.section ? object(answer.section) : null,
      sittings: list(answer.sittings),
    }
  },

  /** Lays a term again now: from today, or the whole term the first time. */
  async build(semesterId) {
    const { data } = await apiJson('/class-sessions/build', {
      method: 'POST',
      json: { semester_id: semesterId },
      skipLoading: true,
    })
    return object(object(data).built)
  },

  /**
   * The best places for one sitting, the rest of the timetable kept (step 9,
   * part 4): `{ alternatives, searched, took_ms }`; nothing is changed.
   */
  async alternatives(id, { scope = 'any' } = {}) {
    const { data } = await apiJson(
      `/class-sessions/${encodeURIComponent(id)}/alternatives?scope=${encodeURIComponent(scope)}`,
      { skipLoading: true },
    )
    return object(data)
  },

  /** One sitting: where it is held, its history, and what may be done with it (step 9, part 2). */
  async show(id) {
    const { data } = await apiJson(`/class-sessions/${encodeURIComponent(id)}`, {
      skipLoading: true,
    })
    return sittingDetails(data)
  },

  /**
   * A change looked at before it is made: what stands in its way, what is
   * worth knowing, and the rooms free for it.
   *
   * @param {{ action: 'room'|'makeup'|'reschedule', date?: string, start?: string, end?: string, room_id?: string }} params
   */
  async check(id, params, { signal } = {}) {
    const { data } = await apiJson(
      `/class-sessions/${encodeURIComponent(id)}/check${queryOf(params)}`,
      {
        skipLoading: true,
        signal,
      },
    )
    const answer = object(data)
    return {
      problems: list(answer.problems),
      warnings: list(answer.warnings),
      rooms: list(answer.rooms),
    }
  },

  /** Calls a sitting off, with a make-up when one is given (or gives one called off its make-up). */
  async cancel(id, body) {
    return change(id, 'cancel', body)
  },

  /** Moves a sitting to another date, time or room. */
  async reschedule(id, body) {
    return change(id, 'reschedule', body)
  },

  /** Puts a sitting in another room at its own time. */
  async changeRoom(id, body) {
    return change(id, 'room', body)
  },

  /** Gives a sitting back what the coordinator took from it. */
  async restore(id, body = {}) {
    return change(id, 'restore', body)
  },
}

async function change(id, action, body) {
  const { data } = await apiJson(`/class-sessions/${encodeURIComponent(id)}/${action}`, {
    method: 'POST',
    json: body,
    skipLoading: true,
  })
  return { change: object(data).change || '', ...sittingDetails(data) }
}

function sittingDetails(data) {
  const answer = object(data)
  return {
    sitting: answer.sitting ? object(answer.sitting) : null,
    history: list(answer.history),
    term: answer.term ? object(answer.term) : null,
    starts: answer.starts ? { length: 0, days: {}, ...object(answer.starts) } : null,
    // Who teaches it while its teacher is away, and whether one may arrange that (step 9, part 3).
    substitution: answer.substitution ? object(answer.substitution) : null,
    can_substitute: Boolean(answer.can_substitute),
    can: {
      cancel: false,
      makeup: false,
      reschedule: false,
      room: false,
      restore: false,
      locked: null,
      decided_by: null,
      ...object(answer.can),
    },
  }
}

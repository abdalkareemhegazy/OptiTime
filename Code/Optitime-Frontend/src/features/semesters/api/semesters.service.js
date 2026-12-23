import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { examPeriodPayload, mapExamPeriod } from '@/features/semesters/lib/examPeriods'
import { groupPayload, mapPriorityPayload } from '@/features/semesters/lib/priorityGroups'

function toCount(value) {
  return Number(value) || 0
}

/** Laravel casts dates to ISO strings; forms and tables want YYYY-MM-DD. */
function toYmd(value) {
  if (value == null || value === '') return ''
  const text = String(value)
  return /^\d{4}-\d{2}-\d{2}/.test(text) ? text.slice(0, 10) : text
}

function mapTransition(apiRow) {
  if (!apiRow) return null
  return {
    id: apiRow.id ?? '',
    from: apiRow.from ?? null,
    to: apiRow.to ?? '',
    action: apiRow.action ?? '',
    comment: apiRow.comment ?? '',
    warnings: Array.isArray(apiRow.warnings) ? apiRow.warnings : [],
    direction: apiRow.direction ?? null,
    // Out of a midterm, the practicals or make-ups: back where it was, as the way on.
    returning: apiRow.returning === true,
    // The exam period it went into, or came out of.
    examPeriod: apiRow.exam_period ?? null,
    actor: apiRow.actor
      ? { id: apiRow.actor.id, name: apiRow.actor.name ?? '', name_en: apiRow.actor.name_en ?? '' }
      : null,
    at: apiRow.at ?? '',
  }
}

/**
 * One semester row, in the shape the screens use.
 *
 * Besides its days and names it says what stands inside the term — offerings,
 * timetables, lectures, marks and generator runs — because deleting a semester
 * would take every one of them with it, and where it stands: its phase and
 * the moves open from there.
 *
 * @param {Record<string, unknown>} apiRow
 */
function mapApiSemesterToRow(apiRow) {
  return {
    id: apiRow?.id,
    code: apiRow?.code ?? '',
    name: apiRow?.name ?? '',
    name_ar: apiRow?.name_ar ?? '',
    name_en: apiRow?.name_en ?? '',
    type: apiRow?.type ?? '',
    academic_year_id: apiRow?.academic_year_id ?? '',
    academic_year: apiRow?.academic_year ?? '',
    start_date: toYmd(apiRow?.start_date),
    end_date: toYmd(apiRow?.end_date),
    classes_start_date: toYmd(apiRow?.classes_start_date),
    classes_end_date: toYmd(apiRow?.classes_end_date),
    // The finals' days, from its final periods.
    exams_start_date: toYmd(apiRow?.exams_start_date),
    exams_end_date: toYmd(apiRow?.exams_end_date),
    exam_periods: Array.isArray(apiRow?.exam_periods) ? apiRow.exam_periods.map(mapExamPeriod) : [],
    weeks_count: apiRow?.weeks_count == null ? null : Number(apiRow.weeks_count),
    status: apiRow?.status ?? 'planning',
    // In its exams phase, the period it is sitting.
    exam_period_id: apiRow?.exam_period_id ?? null,
    // The move whose day has come, and the period it goes into.
    due: apiRow?.due ?? null,
    due_period_id: apiRow?.due_period_id ?? null,
    windows: Array.isArray(apiRow?.windows) ? apiRow.windows.map(mapWindow) : [],
    lost_teaching_days: toCount(apiRow?.lost_teaching_days),
    exam_pause_days: toCount(apiRow?.exam_pause_days),
    is_active: apiRow?.is_active === true,
    offerings_count: toCount(apiRow?.offerings_count),
    active_offerings_count: toCount(apiRow?.active_offerings_count),
    plans_count: toCount(apiRow?.plans_count),
    published_plans_count: toCount(apiRow?.published_plans_count),
    lectures_count: toCount(apiRow?.lectures_count),
    graded_count: toCount(apiRow?.graded_count),
    jobs_count: toCount(apiRow?.jobs_count),
    overlaps: Array.isArray(apiRow?.overlaps) ? apiRow.overlaps : [],
  }
}

/** The editor's draft as one request body. */
function toApiPayload(draft) {
  const weeks = String(draft?.weeks_count ?? '').trim()
  return {
    academic_year_id: draft?.academic_year_id || null,
    type: draft?.type || 'fall',
    code: String(draft?.code ?? '').trim(),
    name_ar: String(draft?.name_ar ?? '').trim(),
    name_en: String(draft?.name_en ?? '').trim(),
    start_date: toYmd(draft?.start_date),
    end_date: toYmd(draft?.end_date),
    classes_start_date: toYmd(draft?.classes_start_date) || toYmd(draft?.start_date),
    classes_end_date: toYmd(draft?.classes_end_date) || toYmd(draft?.end_date),
    // The whole list: the ones left out are removed.
    exam_periods: (Array.isArray(draft?.exam_periods) ? draft.exam_periods : []).map(
      examPeriodPayload,
    ),
    weeks_count: weeks === '' ? null : Number(weeks),
    is_active: Boolean(draft?.is_active),
  }
}

function mapWindow(apiRow) {
  return {
    id: apiRow?.id ?? '',
    semester_id: apiRow?.semester_id ?? '',
    type: apiRow?.type ?? '',
    starts_at: apiRow?.starts_at ?? '',
    ends_at: apiRow?.ends_at ?? '',
    is_active: apiRow?.is_active !== false,
    notes: apiRow?.notes ?? '',
    state: apiRow?.state ?? 'upcoming',
    enforced: apiRow?.enforced === true,
    semester: apiRow?.semester ?? null,
  }
}

/** A kind of window: its names, what is done in it, whom it concerns and whether they are told. */
function mapWindowKind(apiRow) {
  return {
    id: apiRow?.id ?? '',
    code: apiRow?.code ?? '',
    name_ar: apiRow?.name_ar ?? '',
    name_en: apiRow?.name_en ?? '',
    about_ar: apiRow?.about_ar ?? '',
    about_en: apiRow?.about_en ?? '',
    audiences: Array.isArray(apiRow?.audiences) ? apiRow.audiences : [],
    announces: apiRow?.announces === true,
    is_builtin: apiRow?.is_builtin === true,
    is_active: apiRow?.is_active !== false,
    // enforced (a screen is held to it), later (its screen is to come) or calendar (shown and told only).
    holding: apiRow?.holding ?? 'calendar',
  }
}

function mapHoliday(apiRow) {
  return {
    id: apiRow?.id ?? '',
    name_ar: apiRow?.name_ar ?? '',
    name_en: apiRow?.name_en ?? '',
    category: apiRow?.category ?? 'official',
    starts_on: toYmd(apiRow?.starts_on),
    ends_on: toYmd(apiRow?.ends_on),
    days: toCount(apiRow?.days),
    affects_classes: apiRow?.affects_classes !== false,
    affects_exams: apiRow?.affects_exams !== false,
    affects_staff: apiRow?.affects_staff !== false,
  }
}

/** Where one kind of work stands: guarded (has windows), open, and the windows around now. */
function mapWorkState(apiRow) {
  return {
    type: apiRow?.type ?? '',
    name_ar: apiRow?.name_ar ?? '',
    name_en: apiRow?.name_en ?? '',
    guarded: apiRow?.guarded === true,
    open: apiRow?.open !== false,
    enforced: apiRow?.enforced === true,
    current: apiRow?.current ? mapWindow(apiRow.current) : null,
    next: apiRow?.next ? mapWindow(apiRow.next) : null,
    last: apiRow?.last ? mapWindow(apiRow.last) : null,
  }
}

function mapApiYear(apiRow) {
  return {
    id: apiRow?.id ?? '',
    code: apiRow?.code ?? '',
    starts_on: toYmd(apiRow?.starts_on),
    ends_on: toYmd(apiRow?.ends_on),
    is_current: apiRow?.is_current === true,
    semesters_count: toCount(apiRow?.semesters_count),
  }
}

/**
 * The phase a semester is in and where it can go from there: each move, into
 * the exams phase one for each period it may sit, with its conditions checked
 * now, and every move made so far, newest first.
 */
function mapWorkflow(data) {
  return {
    id: data?.id ?? '',
    status: data?.status ?? 'planning',
    examPeriodId: data?.exam_period_id ?? null,
    due: data?.due ?? null,
    duePeriodId: data?.due_period_id ?? null,
    moves: (Array.isArray(data?.moves) ? data.moves : []).map((move) => ({
      key: `${move.to}:${move.exam_period?.id ?? ''}`,
      to: move.to,
      examPeriod: move.exam_period ? mapExamPeriod(move.exam_period) : null,
      direction: move.direction === 'back' ? 'back' : 'forward',
      returning: move.returning === true,
      needsReason: move.needs_reason === true,
      blocked: move.blocked === true,
      checks: (Array.isArray(move.checks) ? move.checks : []).map((check) => ({
        key: check.key,
        level: check.level === 'blocking' ? 'blocking' : 'warning',
        passed: check.passed === true,
        count: check.count ?? null,
        date: check.date ?? null,
      })),
    })),
    history: (Array.isArray(data?.history) ? data.history : []).map(mapTransition),
  }
}

export const semestersService = {
  /**
   * The years and terms page in one answer: every term, the years with their
   * terms counted (none to whoever does not read the years), every holiday,
   * and the kinds of window a term can be given.
   */
  async register(get = read) {
    const data = await get('/semesters/register')
    return {
      semesters: (data?.semesters ?? []).map(mapApiSemesterToRow),
      years: (data?.years ?? []).map(mapApiYear),
      holidays: (data?.holidays ?? []).map(mapHoliday),
      windowKinds: (data?.window_kinds ?? []).map(mapWindowKind),
    }
  },

  /** @returns {Promise<object>} the saved row, counts included */
  async saveSemester(id, draft) {
    const { data } = await apiJson(id ? `/semesters/${id}` : '/semesters', {
      method: id ? 'PATCH' : 'POST',
      json: toApiPayload(draft),
    })
    return mapApiSemesterToRow(data)
  },

  /**
   * Makes one semester the current one, and its year the current year; the
   * server switches every other one off.
   *
   * @returns {Promise<{ semester: object, switchedOff: number }>}
   */
  async makeCurrent(id) {
    const { data } = await apiJson(`/semesters/${id}/set-current`, { method: 'POST' })
    return {
      semester: mapApiSemesterToRow(data?.semester),
      switchedOff: toCount(data?.switched_off),
    }
  },

  async deleteSemester(id) {
    await apiJson(`/semesters/${id}`, { method: 'DELETE' })
    return true
  },

  async getWorkflow(id, get = read) {
    return mapWorkflow(await get(`/semesters/${id}/transitions`))
  },

  /** @returns {Promise<object>} the semester in its new phase; into its exams, for `periodId` */
  async transition(id, to, comment, periodId = null) {
    const { data } = await apiJson(`/semesters/${id}/transition`, {
      method: 'POST',
      json: {
        to,
        comment: String(comment ?? '').trim() || null,
        exam_period_id: periodId || null,
      },
    })
    return mapApiSemesterToRow(data)
  },

  /** A semester's windows, and where each kind of work stands for it. */
  async getWindows(semesterId, get = read) {
    const data = await get(`/semesters/${semesterId}/windows`)
    return {
      windows: (Array.isArray(data?.windows) ? data.windows : []).map(mapWindow),
      states: Object.fromEntries(
        Object.entries(data?.states ?? {}).map(([type, state]) => [type, mapWorkState(state)]),
      ),
    }
  },

  async saveWindow(semesterId, id, draft) {
    const { data } = await apiJson(id ? `/windows/${id}` : `/semesters/${semesterId}/windows`, {
      method: id ? 'PATCH' : 'POST',
      json: {
        type: draft.type,
        starts_at: draft.starts_at,
        ends_at: draft.ends_at,
        is_active: draft.is_active !== false,
        notes: String(draft.notes ?? '').trim(),
      },
    })
    return mapWindow(data)
  },

  async deleteWindow(id) {
    await apiJson(`/windows/${id}`, { method: 'DELETE' })
    return true
  },

  async saveWindowKind(id, draft) {
    const { data } = await apiJson(id ? `/window-kinds/${id}` : '/window-kinds', {
      method: id ? 'PATCH' : 'POST',
      json: {
        name_ar: String(draft.name_ar ?? '').trim(),
        name_en: String(draft.name_en ?? '').trim(),
        about_ar: String(draft.about_ar ?? '').trim() || null,
        about_en: String(draft.about_en ?? '').trim() || null,
        audiences: [...draft.audiences],
        announces: Boolean(draft.announces),
        ...(id ? { is_active: Boolean(draft.is_active) } : {}),
      },
    })
    return mapWindowKind(data)
  },

  async deleteWindowKind(id) {
    await apiJson(`/window-kinds/${id}`, { method: 'DELETE' })
    return true
  },

  /**
   * Where each kind of work stands now: for one semester, or across the ones
   * not yet closed. Anyone signed in may ask.
   */
  async getWorkStates(semesterId = '', get = read) {
    const data = await get(`/calendar/windows${queryOf({ semester_id: semesterId })}`)
    return Object.fromEntries(
      Object.entries(data?.states ?? {}).map(([type, state]) => [type, mapWorkState(state)]),
    )
  },

  /* ---- Registration turns ------------------------------------------------------- */

  async getPriorityGroups(semesterId, get = read) {
    return mapPriorityPayload(await get(`/semesters/${semesterId}/priority-groups`))
  },

  async savePriorityGroups(semesterId, groups) {
    const { data } = await apiJson(`/semesters/${semesterId}/priority-groups`, {
      method: 'PUT',
      json: { groups: groups.map((group) => groupPayload(group)) },
    })
    return mapPriorityPayload(data)
  },

  /** How many students a list would place, without saving it; read quietly as it is edited. */
  async previewPriorityGroups(semesterId, groups, fallbackOpens) {
    const { data } = await apiJson(`/semesters/${semesterId}/priority-groups/preview`, {
      method: 'POST',
      skipLoading: true,
      json: {
        groups: groups.map((group) => groupPayload(group, { forPreview: true, fallbackOpens })),
      },
    })
    return mapPriorityPayload(data)
  },

  /** The signed-in student's registration turn, or null. */
  async getMyRegistration() {
    const { data } = await apiJson('/calendar/my-registration', { skipLoading: true })
    return data?.registration ?? null
  },

  async saveHoliday(id, draft) {
    const { data } = await apiJson(id ? `/holidays/${id}` : '/holidays', {
      method: id ? 'PATCH' : 'POST',
      json: {
        name_ar: String(draft.name_ar ?? '').trim(),
        name_en: String(draft.name_en ?? '').trim(),
        category: draft.category || 'official',
        starts_on: toYmd(draft.starts_on),
        ends_on: toYmd(draft.ends_on),
        affects_classes: Boolean(draft.affects_classes),
        affects_exams: Boolean(draft.affects_exams),
        affects_staff: Boolean(draft.affects_staff),
      },
    })
    return mapHoliday(data)
  },

  async deleteHoliday(id) {
    await apiJson(`/holidays/${id}`, { method: 'DELETE' })
    return true
  },

  async saveYear(id, draft) {
    const { data } = await apiJson(id ? `/academic-years/${id}` : '/academic-years', {
      method: id ? 'PATCH' : 'POST',
      json: {
        code: String(draft?.code ?? '').trim(),
        starts_on: toYmd(draft?.starts_on),
        ends_on: toYmd(draft?.ends_on),
      },
    })
    return mapApiYear(data)
  },

  async makeYearCurrent(id) {
    const { data } = await apiJson(`/academic-years/${id}/set-current`, { method: 'POST' })
    return mapApiYear(data?.academic_year)
  },

  async deleteYear(id) {
    await apiJson(`/academic-years/${id}`, { method: 'DELETE' })
    return true
  },
}

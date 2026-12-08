import {
  GRADE_COMPONENT_KEYS,
  MAX_COMPONENT_SCORE,
  computeLetterGrade,
  computeTotal,
  normalizeScore,
} from '@/features/session-grades/model/constants/gradeScale'

/**
 * What an exams officer is working through.
 *
 * The screens used to read sittings out of a store that mixed the exam API,
 * the coordinator's draft board, an instructor's own timetable and a seeded
 * table in browser storage, and decided between them by permission. One shape
 * is read here, from one endpoint.
 */

export const STATUSES = Object.freeze(['open', 'closed'])

export {
  GRADE_COMPONENT_KEYS,
  MAX_COMPONENT_SCORE,
  computeLetterGrade,
  computeTotal,
  normalizeScore,
}

function pickName(node, arabicFirst) {
  const ar = `${node?.name_ar || ''}`.trim()
  const en = `${node?.name_en || ''}`.trim()
  const plain = `${node?.name || ''}`.trim()
  return arabicFirst ? ar || en || plain : en || ar || plain
}

/**
 * One sitting as the screens read it.
 *
 * @param {Record<string, unknown>} row
 * @param {boolean} arabicFirst — the language the page is being read in
 */
export function normalizeSession(row, arabicFirst = true) {
  const course = row?.course ?? {}
  const students = Number(row?.students) || 0
  const graded = Number(row?.graded) || 0

  return {
    id: `${row?.schedule_session_id || row?.id || ''}`,
    sessionId: `${row?.schedule_session_id || row?.id || ''}`,
    sectionId: `${row?.section_id || ''}`,
    section: `${row?.section_name || ''}`.trim(),
    day: `${row?.day || ''}`.trim().toLowerCase(),
    start: `${row?.start || ''}`.slice(0, 5),
    end: `${row?.end || ''}`.slice(0, 5),
    code: `${course.code || ''}`.trim(),
    course: pickName(course, arabicFirst),
    room: pickName(row?.room, arabicFirst),
    instructor: `${row?.instructor_name || ''}`.trim(),
    students,
    graded,
    remaining: Math.max(0, Number(row?.remaining ?? students - graded) || 0),
    // How far along, for the meter the officer reads at a glance.
    progress: students > 0 ? Math.round((graded / students) * 100) : 0,
    isDone: Boolean(row?.is_done),
    closedAt: row?.closed_at ?? null,
  }
}

/** What the whole term adds up to. */
export function summarize(sessions) {
  const students = sessions.reduce((sum, row) => sum + row.students, 0)
  const graded = sessions.reduce((sum, row) => sum + row.graded, 0)
  const closed = sessions.filter((row) => row.isDone).length
  // A sitting nobody has started is a different thing from one part-way
  // through, and an officer picking up work wants the part-way ones.
  const started = sessions.filter((row) => !row.isDone && row.graded > 0).length

  return {
    sessions: sessions.length,
    sections: new Set(sessions.map((row) => row.sectionId).filter(Boolean)).size,
    closed,
    open: sessions.length - closed,
    started,
    students,
    graded,
    remaining: Math.max(0, students - graded),
    progress: students > 0 ? Math.round((graded / students) * 100) : 0,
  }
}

/** The sittings that match what has been chosen and typed. */
export function filterSessions(sessions, { status = 'all', search = '' } = {}) {
  const term = `${search ?? ''}`.trim().toLowerCase()

  return sessions.filter((row) => {
    if (status === 'open' && row.isDone) return false
    if (status === 'closed' && !row.isDone) return false
    if (status === 'remaining' && (row.isDone || row.remaining === 0)) return false
    if (!term) return true
    return [row.code, row.course, row.room, row.instructor, row.section].some((field) =>
      `${field ?? ''}`.toLowerCase().includes(term),
    )
  })
}

/** Unfinished first: that is the work, the rest is the record of it. */
export function sortSessions(sessions) {
  const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']
  return [...sessions].sort((a, b) => {
    if (a.isDone !== b.isDone) return a.isDone ? 1 : -1
    if (a.remaining !== b.remaining) return b.remaining - a.remaining
    const day = DAYS.indexOf(a.day) - DAYS.indexOf(b.day)
    if (day !== 0) return day
    return `${a.start}`.localeCompare(`${b.start}`)
  })
}

const KEY = 'pages.examsSessionGrades'

/**
 * Why the server refused, as a key the page can say in its own words.
 *
 * Closing a sitting can fail for reasons an officer can act on — students still
 * unmarked, the sitting already closed by someone else — and all of them used
 * to arrive as one generic failure.
 *
 * @returns {{ key: string, values: Record<string, unknown> }}
 */
export function examErrorKey(error, action = 'save') {
  const data = error?.data && typeof error.data === 'object' ? error.data : {}
  const code = `${data.code || ''}`.trim()
  const plain = (name) => ({ key: `${KEY}.errors.${name}`, values: {} })

  if (code === 'incomplete') {
    return { key: `${KEY}.errors.incomplete`, values: { count: Number(data.remaining) || 0 } }
  }
  if (code === 'already_closed') return plain('alreadyClosed')
  if (code === 'not_closed') return plain('notClosed')
  if (code === 'no_students') return plain('noStudents')
  if (code === 'closed') return plain('closed')
  if (code === 'not_enrolled') return plain('notEnrolled')

  const status = Number(error?.status)
  if (status === 403) return plain('forbidden')
  if (status === 404) return plain('missing')
  if (status === 422) return plain('invalid')
  if (status === 0 || Number.isNaN(status)) return plain('offline')

  return plain(action === 'close' ? 'closeFailed' : 'saveFailed')
}

/**
 * One student's row as the sheet edits it: the marks it holds, and what they
 * come to. The total and the letter follow the parts rather than being typed.
 */
export function toDraft(row) {
  const draft = {
    student_id: `${row?.student_id || ''}`,
    schedule_session_id: `${row?.schedule_session_id || ''}`,
  }
  for (const key of GRADE_COMPONENT_KEYS) draft[key] = normalizeScore(row?.[key])
  const total = computeTotal(draft)
  return { ...draft, total, letter_grade: computeLetterGrade(total) }
}

/** Whether a draft differs from what the server holds. */
export function isDirty(draft, row) {
  return GRADE_COMPONENT_KEYS.some(
    (key) => normalizeScore(row?.[key]) !== normalizeScore(draft?.[key]),
  )
}

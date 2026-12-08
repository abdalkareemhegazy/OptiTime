import {
  LETTER_GRADE_SCALE,
  MAX_COMPONENT_SCORE,
} from '@/features/session-grades/model/constants/gradeScale'

/**
 * What a student's marks add up to.
 *
 * A mark of zero and a mark nobody has entered are different answers, and an
 * average taken over both is simply wrong — an unmarked term would read as a
 * row of failures. Only entered marks count towards an average; the rest are
 * reported as still waiting.
 *
 * Shared by the home screen and the grades page so the two can never disagree
 * about what a student is carrying.
 */

export const COMPONENTS = Object.freeze(['oral', 'lab', 'midterm', 'final'])

/** The course as this reader should see it: Arabic first, code in front. */
export function courseLabel(course) {
  const code = `${course?.code || ''}`.trim()
  const name = `${course?.name_ar || course?.name_en || course?.name || ''}`.trim()
  return [code, name].filter(Boolean).join(' — ')
}

function score(value) {
  const numeric = Number(value)
  return Number.isFinite(numeric) ? numeric : 0
}

/** One row as the screens read it, whatever else the server sent. */
export function normalizeMark(row) {
  const course = row?.section?.course ?? {}
  return {
    id: `${row?.id ?? ''}`,
    sessionId: `${row?.schedule_session_id ?? ''}`,
    code: `${course.code || ''}`.trim(),
    course: courseLabel(course),
    name: `${course.name_ar || course.name_en || course.name || ''}`.trim(),
    section: `${row?.section?.section_name || ''}`.trim(),
    room: `${row?.room?.name_ar || row?.room?.name_en || row?.room?.name || ''}`.trim(),
    day: `${row?.day || ''}`.trim().toLowerCase(),
    start: `${row?.start || ''}`.slice(0, 5),
    end: `${row?.end || ''}`.slice(0, 5),
    oral: score(row?.oral),
    lab: score(row?.lab),
    midterm: score(row?.midterm),
    final: score(row?.final),
    total: Number(row?.total),
    letter: `${row?.letter_grade || ''}`.trim(),
    // The server stamps a mark when somebody enters it; without the stamp a
    // total of zero means nothing has been entered at all.
    graded: Boolean(row?.graded),
    gradedAt: row?.grade_entered_at ?? null,
  }
}

/**
 * @param {Array<Record<string, unknown>>} rows as /student/grades sends them
 */
export function buildMarks(rows) {
  const list = (Array.isArray(rows) ? rows : []).map(normalizeMark)

  const marked = list.filter((row) => row.graded && Number.isFinite(row.total))
  const sum = marked.reduce((total, row) => total + row.total, 0)
  const average = marked.length ? Math.round((sum / marked.length) * 10) / 10 : null
  const best = marked.length
    ? marked.reduce((top, row) => (row.total > top.total ? row : top), marked[0])
    : null
  const weakest = marked.length
    ? marked.reduce((low, row) => (row.total < low.total ? row : low), marked[0])
    : null

  return {
    courses: list.length,
    graded: marked.length,
    waiting: list.length - marked.length,
    average,
    best,
    weakest,
    passed: marked.filter((row) => row.total >= 60).length,
    // Highest first, so the list reads as a standing rather than an order of
    // enrolment; unmarked rows sit at the end where they belong.
    rows: [...list].sort((a, b) => {
      if (a.graded !== b.graded) return a.graded ? -1 : 1
      return (b.total || 0) - (a.total || 0)
    }),
  }
}

/** Where a total sits on the scale, for the colour a screen gives it. */
export function toneFor(total) {
  const value = Number(total)
  if (!Number.isFinite(value)) return 'none'
  if (value >= 85) return 'high'
  if (value >= 70) return 'good'
  if (value >= 60) return 'pass'
  return 'fail'
}

/** The scale itself, for the legend a student can read it against. */
export function scaleRows() {
  return LETTER_GRADE_SCALE.map((row) => ({ ...row, tone: toneFor(row.min) }))
}

export { MAX_COMPONENT_SCORE }

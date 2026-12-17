/**
 * A semester as every screen names and places it.
 *
 * Each semester carries both of its names; the one shown follows the
 * interface's language and changes with it, rather than whichever language
 * the server happened to answer in. Its phase is one of seven, in order
 * (the semesters screen moves it from one to the next).
 */

export const SEMESTER_STATUSES = [
  'planning',
  'scheduling',
  'registration',
  'in_progress',
  'exams',
  'grading',
  'closed',
]

export const SEMESTER_TYPES = ['fall', 'spring', 'summer']

/**
 * A code set apart from the words around it ("2026-2027-f"), so an Arabic
 * sentence does not reverse its parts.
 */
export function isolateCode(code) {
  return `\u2066${String(code ?? '')}\u2069`
}

/** Where a phase stands in the run, from 0; -1 for one this build does not know. */
export function statusIndex(status) {
  return SEMESTER_STATUSES.indexOf(String(status ?? ''))
}

const WEEK_MS = 7 * 24 * 60 * 60 * 1000

/**
 * A term and how far through it today is, for the headers and the ruler of its
 * weeks; null without a term. The figures its dates cannot support are null.
 */
export function termProgress(semester) {
  if (!semester) return null

  const start = new Date(semester.start_date).getTime()
  const end = new Date(semester.end_date).getTime()
  const now = Date.now()
  const dated = Number.isFinite(start) && Number.isFinite(end) && end > start
  const through = dated ? Math.max(0, Math.min(1, (now - start) / (end - start))) : 0
  const totalWeeks = dated ? Math.max(1, Math.round((end - start) / WEEK_MS)) : 0

  return {
    id: semester.id,
    name: semester.name,
    name_ar: semester.name_ar ?? '',
    name_en: semester.name_en ?? '',
    status: semester.status ?? '',
    code: semester.code,
    academicYear: semester.academic_year,
    startDate: semester.start_date,
    endDate: semester.end_date,
    phase: now < start ? 'upcoming' : now > end ? 'ended' : 'active',
    progress: dated ? Math.round(through * 100) : null,
    totalWeeks,
    doneWeeks: Math.round(through * totalWeeks),
  }
}

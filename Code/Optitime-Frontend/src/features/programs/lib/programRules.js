/**
 * What an academic programme may be. It says what its degree takes: the
 * hours, how many terms it normally runs and the most a student may stay, and
 * the hours at which each year of study begins (`level_thresholds`, lowest
 * first, from nought). The same rules as the API's, so a draft is judged
 * before it is sent.
 */
import { codeText, text } from '@/lib/names'

export const DEGREES = ['diploma', 'bachelor', 'master', 'phd']
export const DEGREE_ICONS = {
  diploma: 'bi bi-award',
  bachelor: 'bi bi-mortarboard',
  master: 'bi bi-journal-richtext',
  phd: 'bi bi-stars',
}
/** A code's first letters, by degree: BSC-SE, MSC-SE. */
const PREFIXES = { diploma: 'DIP', bachelor: 'BSC', master: 'MSC', phd: 'PHD' }

export const CODE_PATTERN = /^[A-Z0-9][A-Z0-9-]*$/
export const CODE_MAX = 20
export const MAX_NAME = 200
export const MAX_HOURS = 400
export const MAX_SEMESTERS = 30
export const MAX_YEARS = 12

/**
 * A programme's usual name in both languages, from its degree and the
 * department's name. Names are data, kept in both languages whatever the
 * interface is shown in.
 */
const NAMES = {
  diploma: ['دبلوم {name}', 'Diploma in {name}'],
  bachelor: ['بكالوريوس {name}', 'Bachelor of {name}'],
  master: ['ماجستير {name}', 'Master of {name}'],
  phd: ['دكتوراه {name}', 'Doctorate in {name}'],
}

export function suggestNames(degree, department) {
  const [ar, en] = NAMES[degree]
  const said = (pattern, name) => (name ? pattern.replace('{name}', name) : '')
  return {
    name_ar: said(ar, text(department?.name_ar)),
    name_en: said(en, text(department?.name_en)),
  }
}

/** BSC-SE, numbered when another programme already has it. */
export function suggestCode(degree, department, programs) {
  const letters = codeText(department?.code).replace(/[^A-Z0-9]/g, '') || 'DEPT'
  const base = `${PREFIXES[degree]}-${letters}`.slice(0, CODE_MAX - 2)
  const taken = new Set(programs.map((row) => row.code))
  let code = base
  for (let n = 2; taken.has(code); n += 1) code = `${base}${n}`
  return code
}

/** Half as long again as the programme, as most regulations allow. */
export const suggestLongest = (semesters) =>
  Math.min(MAX_SEMESTERS, Math.ceil((Number(semesters) || 0) * 1.5))

/** The years spread evenly over the hours: 132 hours in four years begin at 0, 33, 66, 99. */
export function evenThresholds(hours, years) {
  const total = Math.max(0, Number(hours) || 0)
  const count = Math.min(MAX_YEARS, Math.max(1, Number(years) || 1))
  return Array.from({ length: count }, (_, year) => Math.round((total * year) / count))
}

/** The year a student with these hours is in. */
export const yearAt = (thresholds, hours) =>
  Math.max(1, (thresholds || []).filter((from) => (Number(hours) || 0) >= Number(from)).length)

/** Each year with the hours it runs from and to. */
export function yearsOf(thresholds, totalHours) {
  const total = Number(totalHours) || 0
  const from = (thresholds || []).map((value) => Number(value) || 0)
  return from.map((start, index) => ({
    year: index + 1,
    from: start,
    to: index + 1 < from.length ? Math.max(start, from[index + 1] - 1) : total,
  }))
}

/** Terms as years, halves kept: 9 terms are 4.5 years. */
export const asYears = (semesters) => Math.round(((Number(semesters) || 0) / 2) * 10) / 10

/**
 * Why a set of thresholds cannot be used, or '' when it can: it starts at
 * nought, rises, and stays below the programme's hours. The same words the
 * API answers with.
 */
export function thresholdsProblem(thresholds, totalHours) {
  if (!thresholds.length) return 'shape'
  if (thresholds.length > MAX_YEARS) return 'too_many'
  let before = null
  for (const [index, raw] of thresholds.entries()) {
    const value = Number(raw)
    if (raw === '' || !Number.isInteger(value) || value < 0) return 'shape'
    if (index === 0 && value !== 0) return 'first_not_zero'
    if (before !== null && value <= before) return 'not_rising'
    if (index > 0 && value >= Number(totalHours)) return 'beyond_total'
    before = value
  }
  return ''
}

/** What a study plan may be, as the server holds it, and what a new one is called until named by hand. */
import { codeText } from '@/lib/names'

export const CODE_MAX = 30
export const CODE_PATTERN = /^[A-Z0-9._-]+$/
export const NAME_MAX = 200
export const NOTES_MAX = 2000
export const MAX_HOURS = 400
export const YEARS = { least: 2000, most: 2100 }

/** The plans of a programme, the newest first, as the server sends them. */
export const plansOf = (plans, programId) => plans.filter((plan) => plan.program_id === programId)

/** The plan a new one is copied from: the newest approved, else the newest of any. */
export const sourceOf = (plans) =>
  plans.find((plan) => plan.status === 'active') ?? plans[0] ?? null

/** The year a new plan of a programme starts at: after its newest, or this one. */
export const nextYear = (plans) =>
  plans.length
    ? Math.max(...plans.map((plan) => plan.effective_from_year)) + 1
    : new Date().getFullYear()

/** A programme's code and the year, with a version after it while that is taken. */
export function suggestCode(program, year, plans, own = '') {
  const base = codeText(`${program.code}-${year}`).slice(0, CODE_MAX - 3)
  const taken = new Set(plans.filter((plan) => plan.id !== own).map((plan) => plan.code))
  let code = base
  for (let version = 2; taken.has(code); version += 1) code = `${base}-V${version}`
  return code
}

export const suggestNames = (program, year) => ({
  name_ar: `خطة ${program.name_ar} ${year}`.slice(0, NAME_MAX),
  name_en: `${program.name_en} study plan ${year}`.slice(0, NAME_MAX),
})

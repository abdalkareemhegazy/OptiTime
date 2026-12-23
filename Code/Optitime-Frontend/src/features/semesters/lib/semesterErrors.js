/**
 * Maps semester and academic-year API failures to i18n keys. The backend's
 * text is never shown: refusal codes and the short reasons it gives for each
 * field are matched to translated messages instead.
 */

const BASE = 'pages.semestersManagement.errors'

/** A field and the reason the server gave → the message it deserves. */
const FIELD_REASONS = {
  code: { taken: 'codeTaken', format: 'yearCodeFormat', default: 'codeInvalid' },
  name_ar: { default: 'nameInvalid' },
  name_en: { default: 'nameInvalid' },
  academic_year_id: { default: 'yearMissing' },
  type: { default: 'typeInvalid' },
  start_date: { outside_year: 'outsideYear', default: 'dateInvalid' },
  end_date: {
    end_before_start: 'endBeforeStart',
    too_long: 'tooLong',
    outside_year: 'outsideYear',
    default: 'dateInvalid',
  },
  classes_start_date: { outside_term: 'classesOutside', default: 'dateInvalid' },
  classes_end_date: {
    outside_term: 'classesOutside',
    end_before_start: 'endBeforeStart',
    default: 'dateInvalid',
  },
  // One exam period's fields, whichever row: exam_periods.2.starts_on.
  'exam_periods.*.starts_on': {
    before_classes: 'examsBeforeClasses',
    outside_term: 'examsOutside',
    overlaps: 'examsOverlap',
    default: 'dateInvalid',
  },
  'exam_periods.*.ends_on': {
    end_before_start: 'endBeforeStart',
    outside_term: 'examsOutside',
    default: 'dateInvalid',
  },
  'exam_periods.*.type': { default: 'examTypeInvalid' },
  'exam_periods.*.name_ar': { default: 'nameInvalid' },
  'exam_periods.*.name_en': { default: 'nameInvalid' },
  exam_periods: { default: 'examsTooMany' },
  weeks_count: { too_many: 'weeksTooMany', default: 'weeksInvalid' },
  starts_on: { overlaps: 'yearOverlaps', semesters_outside: 'yearShrinks', default: 'dateInvalid' },
  ends_on: {
    end_before_start: 'endBeforeStart',
    too_long: 'yearTooLong',
    default: 'dateInvalid',
  },
  comment: { default: 'reasonRequired' },
}

function keyForField(field, message) {
  const reasons = FIELD_REASONS[field] ?? FIELD_REASONS[String(field).replace(/\.\d+\./, '.*.')]
  if (!reasons) return null
  const reason = String(message || '').trim()
  return reasons[reason] ?? reasons.default
}

const CODES = {
  is_current: 'isCurrent',
  has_dependents: 'hasContent',
  CAL_SEMESTER_CLOSED: 'closed',
  CAL_TRANSITION_BLOCKED: 'blocked',
  CAL_REASON_REQUIRED: 'reasonRequired',
  GEN_INVALID_TRANSITION: 'invalidMove',
  CAL_YEAR_HAS_SEMESTERS: 'yearHasSemesters',
  CAL_YEAR_IS_CURRENT: 'yearIsCurrent',
  CAL_CURRENT_SEMESTER_ELSEWHERE: 'currentElsewhere',
  CAL_NO_REGISTRATION_WINDOW: 'noRegistrationWindow',
}

export function semesterErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  const code = error.data?.code
  if (CODES[code]) return `${BASE}.${CODES[code]}`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  if (error.status === 422) {
    for (const [field, messages] of Object.entries(error.data?.errors || {})) {
      const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
      if (key) return `${BASE}.${key}`
    }
  }

  return `${BASE}.${fallback}`
}

/**
 * Field errors placed where they belong in an editor.
 *
 * @returns {Record<string, string>} field → i18n key
 */
export function semesterFieldErrors(error) {
  if (error?.status !== 422) return {}
  const found = {}
  for (const [field, messages] of Object.entries(error.data?.errors || {})) {
    const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
    if (key) found[field] = `${BASE}.${key}`
  }
  return found
}

/** The details a refusal came with (which year overlaps, which semester is current…). */
export function detailsFrom(error) {
  return error?.data?.details ?? {}
}

/** A window's refusal: the field reasons it gives, or its code. */
export function windowErrorKey(error) {
  const base = 'pages.semestersManagement.windows.errors'
  if (!error?.status) return `${base}.network`
  const code = error.data?.code
  if (code === 'CAL_SEMESTER_CLOSED') return `${BASE}.closed`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const errors = error.data?.errors ?? {}
  const first = (field) => [].concat(errors[field] ?? [])[0]
  if (first('starts_at') === 'overlaps') return `${base}.overlapsServer`
  if (first('ends_at') === 'end_before_start') return `${base}.endBeforeStart`
  if (first('ends_at') === 'too_long') return `${base}.tooLong`
  if (error.status === 422) return `${base}.invalid`
  return `${base}.save`
}

/** A window kind's refusal, in the words of its form. */
export function kindErrorKey(error, kind = null) {
  const base = 'pages.semestersManagement.windows.kinds.errors'
  if (!error?.status) return `${base}.network`
  const code = error.data?.code
  // Kept while it has windows: stopping it is offered only when it is still offered.
  if (code === 'CAL_WINDOW_KIND_IN_USE')
    return `${base}.${kind?.is_active === false ? 'inUseStopped' : 'inUse'}`
  if (code === 'CAL_WINDOW_KIND_BUILT_IN') return `${base}.builtIn`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const errors = error.data?.errors ?? {}
  const first = (field) => [].concat(errors[field] ?? [])[0]
  if (first('name_ar') === 'taken' || first('name_en') === 'taken') return `${base}.taken`
  if (first('audiences') === 'nobody_to_tell') return `${base}.nobodyToTell`
  if (error.status === 422) return `${base}.invalid`
  return `${base}.save`
}

/** A holiday's refusal, in the words of the holidays panel. */
export function holidayErrorKey(error) {
  const base = 'pages.semestersManagement.holidays.errors'
  if (!error?.status) return `${base}.network`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const errors = error.data?.errors ?? {}
  const first = (field) => [].concat(errors[field] ?? [])[0]
  if (first('ends_on') === 'end_before_start') return `${base}.endBeforeStart`
  if (first('ends_on') === 'too_long') return `${base}.tooLong`
  if (first('affects_classes') === 'affects_nothing') return `${base}.affectsNothing`
  if (errors.name_ar || errors.name_en) return `${base}.nameRequired`
  if (error.status === 422) return `${base}.invalid`
  return `${base}.save`
}

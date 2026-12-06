/**
 * Maps semester API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched to
 * translated messages instead.
 */

const BASE = 'pages.semestersManagement.errors'

/** A validation field → the message it deserves. */
function keyForField(field, message) {
  const text = String(message || '')
  if (field === 'code') return /already uses/i.test(text) ? 'codeTaken' : 'codeInvalid'
  if (field === 'name') return 'nameInvalid'
  if (field === 'academic_year') return 'yearInvalid'
  if (field === 'start_date') return 'dateInvalid'
  if (field === 'end_date') {
    if (/longer than/i.test(text)) return 'tooLong'
    if (/before the start/i.test(text)) return 'endBeforeStart'
    return 'dateInvalid'
  }
  return null
}

export function semesterErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'is_current') return `${BASE}.isCurrent`
  if (error.data?.code === 'has_dependents') return `${BASE}.hasContent`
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
 * Field errors placed where they belong in the editor.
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

/** What a refused delete says is standing inside the semester. */
export function contentFrom(error) {
  const code = error?.data?.code
  if (code !== 'has_dependents' && code !== 'is_current') return null
  return {
    isCurrent: code === 'is_current',
    offerings: Number(error.data.offerings_count) || 0,
    plans: Number(error.data.plans_count) || 0,
    publishedPlans: Number(error.data.published_plans_count) || 0,
    lectures: Number(error.data.lectures_count) || 0,
    graded: Number(error.data.graded_count) || 0,
  }
}

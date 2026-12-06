/**
 * Maps speciality API failures to i18n keys. The backend answers in English
 * only, so its text is never shown: refusal codes and validation fields are
 * matched to translated messages instead.
 */

const BASE = 'pages.specialitiesManagement.errors'

/** A validation field → the message it deserves. */
function keyForField(field, message) {
  const text = String(message || '')
  if (field === 'code') return /already uses/i.test(text) ? 'codeTaken' : 'codeInvalid'
  if (field === 'name_ar' || field === 'name_en') return 'nameInvalid'
  if (field === 'move_to') return /switched off/i.test(text) ? 'moveTargetOff' : 'moveTargetInvalid'
  if (field === 'specialization_id') return 'specialityOff'
  return null
}

export function specialityErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.hasStaff`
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
export function specialityFieldErrors(error) {
  if (error?.status !== 422) return {}
  const found = {}
  for (const [field, messages] of Object.entries(error.data?.errors || {})) {
    const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
    if (key) found[field] = `${BASE}.${key}`
  }
  return found
}

/** What a refused delete says is still standing on the speciality. */
export function staffFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    instructors: Number(error.data.instructors_count) || 0,
    sections: Number(error.data.sections_count) || 0,
    lectures: Number(error.data.lectures_count) || 0,
    graded: Number(error.data.graded_count) || 0,
  }
}

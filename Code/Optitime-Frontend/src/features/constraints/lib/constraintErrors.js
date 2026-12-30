/**
 * Maps settings API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: validation fields are matched to translated
 * messages instead.
 */

const BASE = 'pages.constraintsManagement.errors'

function keyForField(field, message) {
  const text = String(message || '')
  if (field === 'day_end') {
    if (/shorter than one/i.test(text)) return 'dayTooShort'
    return 'dayEndBeforeStart'
  }
  if (field === 'day_start') return 'dayStartInvalid'
  if (field === 'step_minutes') return 'stepRange'
  if (field === 'gap_minutes') return 'gapRange'
  if (field === 'max_daily_lectures') return 'dailyRange'
  if (field === 'capacity_threshold') return 'capacityRange'
  if (field === 'quality_minimum') return 'qualityRange'
  if (field === 'study_days') return 'noStudyDay'
  if (/^break_times\.\d+\.start$/.test(field)) {
    return /same time/i.test(text) ? 'breakOverlap' : 'breakOutsideDay'
  }
  if (/^break_times\.\d+\.end$/.test(field)) return 'breakBackwards'
  if (/^(hard|soft)_constraints\.\d+\.key$/.test(field)) return 'unknownRule'
  return null
}

export function constraintsErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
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
 * Field errors placed where they belong on the page. Break problems are keyed
 * by position, which is how the server reports them.
 *
 * @returns {{ fields: Record<string, string>, breaks: Record<number, string> }}
 */
export function constraintsFieldErrors(error) {
  const found = { fields: {}, breaks: {} }
  if (error?.status !== 422) return found

  for (const [field, messages] of Object.entries(error.data?.errors || {})) {
    const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
    if (!key) continue
    const breakMatch = /^break_times\.(\d+)\./.exec(field)
    if (breakMatch) found.breaks[Number(breakMatch[1])] = `${BASE}.${key}`
    else found.fields[field] = `${BASE}.${key}`
  }
  return found
}

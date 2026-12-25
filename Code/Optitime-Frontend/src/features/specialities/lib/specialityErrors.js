/**
 * A speciality's refusals in words. The server answers in English only, so its
 * text is never shown: refusal codes and the fields refused are matched to
 * the page's own words instead.
 */

const BASE = 'pages.specialities.errors'

/** A refused field → what it deserves. */
function keyForField(field, message) {
  const said = String(message || '')
  if (field === 'code') return /already uses/i.test(said) ? 'codeTaken' : 'codeLength'
  if (field === 'name_ar' || field === 'name_en') return 'nameLength'
  if (field === 'move_to') return /switched off/i.test(said) ? 'moveTargetOff' : 'moveTargetInvalid'
  return null
}

const refusedOf = (error) =>
  error?.status === 422
    ? Object.entries(error.data?.errors || {})
        .map(([field, said]) => [field, keyForField(field, [said].flat()[0])])
        .filter(([, key]) => key)
    : []

/** The words' key for why it was refused; `fallback` when nothing says more. */
export function specialityErrorKey(error, fallback = 'save') {
  // A request that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.hasStaff`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const [first] = refusedOf(error)
  return `${BASE}.${first ? first[1] : fallback}`
}

/**
 * The fields refused, where they are written.
 *
 * @returns {Record<string, string>} field → the words' key
 */
export const specialityFieldErrors = (error) =>
  Object.fromEntries(refusedOf(error).map(([field, key]) => [field, `${BASE}.${key}`]))

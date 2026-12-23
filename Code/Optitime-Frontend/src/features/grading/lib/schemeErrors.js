/** What the server refuses on the grading schemes' page, as i18n keys. */
const KEY = 'pages.gradingSchemes'

const REASONS = new Set([
  'required',
  'letterFormat',
  'duplicate',
  'markRange',
  'pointsRange',
  'required_in_gpa',
  'too_few_letters',
  'duplicate_start',
  'points_order',
  'lowest_not_zero',
  'inside_letter',
  'maxPoints',
  'name_taken',
])

export const reasonKey = (reason) =>
  `${KEY}.file.reasons.${REASONS.has(reason) ? reason : 'invalid'}`

/**
 * The server's reasons by the editor's own fields: it numbers the items in
 * the order they were sent, the letters and then the codes.
 */
export function refusedFields(error, draft) {
  const found = {}
  const letters = draft.letters.length
  for (const [field, messages] of Object.entries(error?.data?.errors ?? {})) {
    const item = /^items\.(\d+)\.(\w+)$/.exec(field)
    const at = item && Number(item[1])
    const name = item
      ? `${at < letters ? `letters.${at}` : `codes.${at - letters}`}.${item[2]}`
      : field === 'items'
        ? 'letters'
        : field
    found[name] = String([].concat(messages)[0] ?? '')
  }
  return found
}

const REFUSALS = { CUR_SCHEME_IS_DEFAULT: 'isDefault', CUR_SCHEME_IN_USE: 'inUse' }
const BY_STATUS = { 403: 'forbidden', 404: 'missing', 422: 'checkFields' }

export function schemeErrorKey(error) {
  const why = error?.status
    ? (REFUSALS[error.data?.code] ?? BY_STATUS[error.status] ?? 'save')
    : 'network'
  return `${KEY}.errors.${why}`
}

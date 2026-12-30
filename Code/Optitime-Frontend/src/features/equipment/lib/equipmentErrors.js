/**
 * What the server refuses on the equipment page, as i18n keys. Its text is
 * never shown as it is: the code, the field and its word are matched to words
 * in the interface's language, with the units it names.
 */
const BASE = 'pages.equipment.errors'

const CODES = {
  RES_EQUIPMENT_NOT_LENDABLE: 'notLendable',
  RES_EQUIPMENT_NOT_LENT: 'notLent',
  RES_EQUIPMENT_LENT: 'lentStays',
  RES_COUNT_OPEN: 'countOpen',
  RES_COUNT_CLOSED: 'countClosed',
}

/** Why a file was turned away, as its details say it. */
const FILE_REASONS = { extension: 'fileType', size: 'fileSize', content: 'fileContent' }

/** What a field is refused with, when its word alone says it. */
const WORDS = {
  lent: 'lent',
  retired: 'retiredRoom',
  before_purchase: 'warrantyBeforePurchase',
  single_only: 'singleOnly',
  missing: 'gone',
  empty: 'nothing',
}
/** The file checks each field's shape before it is sent, so what is still refused is one of these. */
const FIELDS = {
  asset_tag: 'tagTaken',
  room_id: 'roomGone',
  faculty_id: 'facultyGone',
  borrower_id: 'personGone',
  borrower_name: 'personNeeded',
  due_on: 'duePast',
  scope: 'countEmpty',
  file: 'fileNotTaken',
}

/** The fields a validation refused, with the first word of each; `changes.` is where several units' were. */
const refused = (error) =>
  Object.entries((error.status === 422 && error.data?.errors) || {}).map(([field, words]) => [
    field.replace(/^changes\./, '').split('.')[0],
    [words].flat()[0],
  ])

/** Which units it names: a tag alone, or a tag with why and what for. */
const named = (error) =>
  (error.data?.details?.units ?? []).map((unit) =>
    typeof unit === 'string' ? { tag: unit } : { tag: unit.asset_tag, ...unit },
  )

/**
 * @param {any} error what the request threw
 * @param {string} [fallback] which words, when nothing more is known
 * @returns {{ key: string, values: Record<string, string>, units: Array<{ tag: string, why?: string, reference?: string }> }}
 */
export function refusalOf(error, fallback = 'save') {
  const details = error?.data?.details ?? {}
  const said = (key, units = []) => ({
    key: `${BASE}.${key}`,
    values: { reference: details.reference ?? '', max: details.max_mb ?? '' },
    units,
  })
  // What never reached the server has no status.
  if (!error?.status) return { key: `${BASE}.network`, values: {}, units: [] }
  if (CODES[error.code]) return said(CODES[error.code], named(error))
  if (error.code === 'GEN_FILE_REJECTED') return said(FILE_REASONS[details.reason] ?? 'fileType')
  // More than the server reads of one request at all.
  if (error.status === 413) return said('fileNotTaken')
  if (error.status === 403) return said('forbidden')
  if (error.status === 404) return said('gone')
  for (const [field, word] of refused(error)) {
    if (WORDS[word]) return said(WORDS[word])
    if (FIELDS[field]) return said(FIELDS[field])
  }
  return said(fallback)
}

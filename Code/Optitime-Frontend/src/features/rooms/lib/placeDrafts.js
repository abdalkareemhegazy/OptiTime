/**
 * A campus, a building or a room as its file edits it: what each starts as,
 * how a code is written and suggested, what is wrong with it, and what is
 * sent. The server checks all of it again.
 */
import { roomBody, roomDraft, roomProblems } from '@/features/rooms/lib/roomDrafts'
import { codeText, text } from '@/lib/names'

export const NAME_MAX = 150
export const ADDRESS_MAX = 255
export const PLACE_CODE_MAX = 10
const MAX_FLOORS = 200
/** Capitals and digits, dashes after the first. */
const PLACE_CODE = /^[A-Z0-9][A-Z0-9-]*$/
/** The letters a suggested code takes from the English name: a campus's word, a building's start. */
const LETTERS = { campus: 6, building: 3 }

const named = (row) => ({
  code: row.code ?? '',
  name_ar: row.name_ar ?? '',
  name_en: row.name_en ?? '',
})
const point = (value) => (value === null || value === undefined ? '' : String(value))

/** What each kind starts as: blank, or as it is saved. */
export const DRAFTS = {
  campus: (row = {}) => ({
    ...named(row),
    address_ar: row.address_ar ?? '',
    address_en: row.address_en ?? '',
    is_active: row.is_active ?? true,
  }),
  building: (row = {}) => ({
    campus_id: row.campus_id ?? '',
    ...named(row),
    floors_count: row.floors_count ?? 1,
    latitude: point(row.latitude),
    longitude: point(row.longitude),
    is_active: row.is_active ?? true,
  }),
  room: roomDraft,
}

/** A code as it is typed: capitals, digits and dashes. */
export const shapeCode = (kind, value) =>
  kind === 'room' ? codeText(value) : codeText(value).slice(0, PLACE_CODE_MAX)

const takenBy = (rows, code, ownId) =>
  rows.some((row) => row.id !== ownId && codeText(row.code) === codeText(code))

/** A campus's or a building's code from its English name, numbered while it is taken. */
export function suggestedCode(kind, name, rows, ownId) {
  const word = codeText(
    text(name)
      .toUpperCase()
      .replace(/[^A-Z0-9 ]+/g, ' ')
      .trim()
      .split(/\s+/)[0],
  )
  const base = word.slice(0, LETTERS[kind])
  if (base.length < 2) return ''
  let code = base
  for (let n = 2; takenBy(rows, code, ownId); n += 1) {
    code = `${base.slice(0, PLACE_CODE_MAX - String(n).length)}${n}`
  }
  return code
}

const number = (value, least, most) => {
  if (text(value) === '') return true
  const found = Number(value)
  return Number.isFinite(found) && found >= least && found <= most
}

/** What each kind may have wrong beyond its names. */
const OWN = {
  campus: (draft, { rows, ownId }) => placeCode(draft, rows, ownId, 2),
  building: (draft, { rows, ownId }) => ({
    ...placeCode(draft, rows, ownId, 1),
    campus_id: !draft.campus_id && ['campusRequired'],
    floors_count: !(
      Number.isInteger(draft.floors_count) &&
      draft.floors_count >= 1 &&
      draft.floors_count <= MAX_FLOORS
    ) && ['floorsRange', { max: MAX_FLOORS }],
    latitude:
      (!number(draft.latitude, -90, 90) && ['latitudeRange']) ||
      ((text(draft.latitude) === '') !== (text(draft.longitude) === '') && ['pointBoth']),
    longitude: !number(draft.longitude, -180, 180) && ['longitudeRange'],
  }),
  room: (draft, { taken }) => roomProblems(draft, { taken }),
}

function placeCode(draft, rows, ownId, least) {
  const code = codeText(draft.code)
  return {
    code:
      (!code && ['codeRequired']) ||
      (code.length < least && ['codeShort']) ||
      (!PLACE_CODE.test(code) && ['codeFormat']) ||
      (takenBy(rows, code, ownId) && ['codeTaken']),
  }
}

/**
 * What is wrong with a draft, by field, as `[i18n key, values]`.
 *
 * @param {'campus' | 'building' | 'room'} kind
 * @param {{ rows: any[], ownId?: string, taken: Set<string> }} context the rows of
 *   the same kind, and the room codes in use but this room's own
 */
export function problemsOf(kind, draft, context) {
  const found = {
    name_ar: !text(draft.name_ar) && ['nameRequired'],
    name_en: !text(draft.name_en) && ['nameRequired'],
    ...OWN[kind](draft, context),
  }
  return Object.fromEntries(Object.entries(found).filter(([, wrong]) => wrong))
}

/** What is sent: words trimmed, a point left empty sent as none. */
export function bodyOf(kind, draft) {
  if (kind === 'room') return roomBody(draft)
  const body = {
    ...draft,
    code: codeText(draft.code),
    name_ar: text(draft.name_ar),
    name_en: text(draft.name_en),
  }
  if (kind === 'campus') {
    return { ...body, address_ar: text(draft.address_ar), address_en: text(draft.address_en) }
  }
  const at = (value) => (text(value) === '' ? null : Number(value))
  return { ...body, latitude: at(draft.latitude), longitude: at(draft.longitude) }
}

/**
 * Equipment as its file writes it: a kind, how many units of it, one unit,
 * and what was paid for them. Everything is kept as it is typed, '' for what
 * was not said; then what is wrong with it, and what is sent. The server
 * checks all of it again.
 */
import {
  CATEGORIES,
  CURRENCIES,
  MOST_AT_ONCE,
  TAG_PATTERN,
  tagText,
} from '@/features/equipment/lib/equipment'
import { text } from '@/lib/names'

export const NAME_MAX = 150
export const SERIAL_MAX = 80
export const NOTES_MAX = 2000
/** How many years a thing may be expected to last. */
const MOST_YEARS = 60

const typed = (value) => String(value ?? '')
const none = (value) => text(value) || null
const figure = (value) => (text(value) === '' ? null : Number(value))

/* ---- Which kind ------------------------------------------------------------------------------- */

const KIND = ['name_ar', 'name_en', 'category', 'faculty_id']
const kindDraft = (row = {}) => Object.fromEntries(KIND.map((field) => [field, typed(row[field])]))

const kindProblems = (draft) => ({
  name_ar: !text(draft.name_ar) && ['nameRequired'],
  name_en: !text(draft.name_en) && ['nameRequired'],
  category: !CATEGORIES.includes(draft.category) && ['categoryRequired'],
})
const kindBody = (draft) => ({
  name_ar: text(draft.name_ar),
  name_en: text(draft.name_en),
  category: draft.category,
  faculty_id: none(draft.faculty_id),
})
/** The kind already there that a new one would be: its names, its category and its owner are its own. */
export const sameKind = (kinds, draft) =>
  kinds.find(({ row }) =>
    Object.entries(kindBody(draft)).every(([field, value]) => (row[field] ?? null) === value),
  ) ?? null

/** One its owner calls the same, in either language, that is not the same kind: most likely it is, written otherwise. */
export const nearKind = (kinds, draft) => {
  const alike = (one, other) =>
    text(one) !== '' && text(one).toLowerCase() === text(other).toLowerCase()
  return (
    kinds.find(
      ({ row }) =>
        (row.faculty_id ?? null) === none(draft.faculty_id) &&
        (alike(draft.name_ar, row.name_ar) || alike(draft.name_en, row.name_en)),
    ) ?? null
  )
}

/* ---- What was paid ----------------------------------------------------------------------------- */

/** Each field of a purchase, with the most letters it takes. */
export const PURCHASE = {
  manufacturer: 100,
  model: 100,
  supplier: 150,
  invoice_number: 60,
  purchased_on: 10,
  warranty_until: 10,
  price: 15,
  currency: 3,
  life_years: 2,
}
/** What another lot of a kind most likely has in common with the last. */
const ALIKE = ['manufacturer', 'model', 'supplier', 'price', 'currency', 'life_years']

export const purchaseDraft = (row = {}) => ({
  ...Object.fromEntries(Object.keys(PURCHASE).map((field) => [field, typed(row[field])])),
  currency: row.currency ?? CURRENCIES[0],
})
export const purchaseLike = (row) =>
  Object.fromEntries(ALIKE.map((field) => [field, purchaseDraft(row)[field]]))

export const purchaseProblems = ({ purchased_on: bought, warranty_until: until, life_years }) => ({
  warranty_until: bought && until && until < bought && ['warrantyBeforePurchase'],
  life_years: text(life_years) !== '' &&
    !(Number(life_years) >= 1 && Number(life_years) <= MOST_YEARS) && [
      'lifeRange',
      { max: MOST_YEARS },
    ],
})
export const purchaseBody = (draft) => ({
  ...Object.fromEntries(Object.keys(PURCHASE).map((field) => [field, none(draft[field])])),
  price: figure(draft.price),
  // A price is in some money; no price is in none.
  currency: figure(draft.price) === null ? null : draft.currency,
  life_years: figure(draft.life_years),
})

/* ---- The units --------------------------------------------------------------------------------- */

const ownDraft = (row = {}) => ({
  asset_tag: typed(row.asset_tag),
  serial_number: typed(row.serial_number),
  is_portable: row.is_portable ?? false,
  notes: typed(row.notes),
})
const ownBody = (draft) => ({
  asset_tag: tagText(draft.asset_tag) || null,
  serial_number: none(draft.serial_number),
  is_portable: draft.is_portable,
  notes: none(draft.notes),
})
/** A tag's shape, and whether another unit has it. */
const tagProblem = (tag, taken) =>
  (tag && !TAG_PATTERN.test(tag) && ['tagFormat']) || (tag && taken.has(tag) && ['tagTaken'])

/**
 * What the file writes: units of a kind there is or of a new one, a kind,
 * or one unit.
 */
export const DRAFTS = {
  units: () => ({
    /** A kind not there yet, its names written here; else one chosen. */
    fresh: false,
    kind_id: '',
    ...kindDraft(),
    count: '1',
    room_id: '',
    ...ownDraft(),
    ...purchaseDraft(),
  }),
  kind: (row) => kindDraft(row),
  unit: (row, { kind, lot }) => ({ kind_id: kind.id, ...ownDraft(row), ...purchaseDraft(lot.row) }),
}

const PROBLEMS = {
  units: (draft, { taken }) => {
    const count = Number(draft.count)
    return {
      ...(draft.fresh ? kindProblems(draft) : { kind_id: !draft.kind_id && ['kindRequired'] }),
      count: !(count >= 1 && count <= MOST_AT_ONCE) && ['countRange', { max: MOST_AT_ONCE }],
      asset_tag: count === 1 && tagProblem(tagText(draft.asset_tag), taken),
      ...purchaseProblems(draft),
    }
  },
  kind: kindProblems,
  unit: (draft, { taken }) => ({
    asset_tag: tagText(draft.asset_tag)
      ? tagProblem(tagText(draft.asset_tag), taken)
      : ['tagRequired'],
    ...purchaseProblems(draft),
  }),
}

/** What is wrong, by field, as `[i18n key, values]`; `taken` are the tags other units have. */
export const problemsOf = (what, draft, context) =>
  Object.fromEntries(Object.entries(PROBLEMS[what](draft, context)).filter(([, wrong]) => wrong))

/** New units as they are sent; a tag and a serial number are one unit's, so several are sent with neither. */
export function unitsBody(draft, kind) {
  const count = Number(draft.count)
  const own = ownBody(draft)
  return {
    ...(draft.fresh ? kindBody(draft) : kindBody(kindDraft(kind.row))),
    ...own,
    ...(count > 1 && { asset_tag: null, serial_number: null }),
    ...purchaseBody(draft),
    room_id: none(draft.room_id),
    count,
  }
}

/** Only what is not as it was: of a kind, or of a unit, which may be put in another kind. */
export function changesOf(what, draft, { row, kind, lot }, kinds) {
  const [was, now] =
    what === 'kind'
      ? [row, kindBody(draft)]
      : [
          { ...row, ...lot.row, ...kind.row },
          {
            ...ownBody(draft),
            ...purchaseBody(draft),
            ...kindBody(kindDraft(kinds.find((one) => one.id === draft.kind_id).row)),
          },
        ]
  return Object.fromEntries(
    Object.entries(now).filter(([field, value]) => (was[field] ?? null) !== value),
  )
}

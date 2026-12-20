/**
 * Equipment as the server keeps it, unit by unit: what kind of thing each
 * is, the letters its tag starts with, the states it can be in, and why one
 * leaves service.
 */

export const CATEGORIES = [
  'computer',
  'projector',
  'display',
  'audio',
  'network',
  'printer',
  'lab_device',
  'microscope',
  'oscilloscope',
  'vr',
  'furniture',
  'other',
]

const CATEGORY_ICONS = {
  computer: 'bi bi-pc-display',
  projector: 'bi bi-projector',
  display: 'bi bi-display',
  audio: 'bi bi-speaker',
  network: 'bi bi-router',
  printer: 'bi bi-printer',
  lab_device: 'bi bi-thermometer-half',
  microscope: 'bi bi-eyeglasses',
  oscilloscope: 'bi bi-activity',
  vr: 'bi bi-headset-vr',
  furniture: 'bi bi-lamp',
  other: 'bi bi-box-seam',
}

export const iconForCategory = (category) => CATEGORY_ICONS[category] ?? CATEGORY_ICONS.other

/** The letters each category's tags start with, as the server gives them. */
const TAG_PREFIXES = {
  computer: 'CMP',
  projector: 'PRJ',
  display: 'DSP',
  audio: 'AUD',
  network: 'NET',
  printer: 'PRN',
  lab_device: 'LAB',
  microscope: 'MIC',
  oscilloscope: 'OSC',
  vr: 'VR',
  furniture: 'FRN',
  other: 'EQP',
}

/* ---- Its state ------------------------------------------------------------------------------- */

/** As the server names them; `in_use` is lent to somebody, and `retired` is on record only. */
export const STATUSES = [
  'available',
  'in_use',
  'maintenance',
  'out_of_service',
  'missing',
  'retired',
]

/** What the page counts them as: one in repair and one broken are both out of use. */
export const STATES = ['works', 'lent', 'down', 'missing', 'retired']
export const STATE_OF = {
  available: 'works',
  in_use: 'lent',
  maintenance: 'down',
  out_of_service: 'down',
  missing: 'missing',
  retired: 'retired',
}

/** The colour each is said in: a badge's class, and the ink of a mark or a bar. */
export const STATUS_LOOKS = {
  available: 'is-success',
  in_use: 'is-info',
  maintenance: 'is-warning',
  out_of_service: 'is-danger',
  missing: 'is-danger',
  retired: 'is-plain',
}
export const STATE_INKS = {
  works: 'var(--ot-success)',
  lent: 'var(--ot-info)',
  down: 'var(--ot-warning)',
  missing: 'var(--ot-danger)',
  retired: 'var(--ot-text-faint)',
}
export const STATE_ICONS = {
  works: 'bi bi-check2-circle',
  lent: 'bi bi-person-check',
  down: 'bi bi-tools',
  missing: 'bi bi-question-circle',
  retired: 'bi bi-archive',
}

/** What a hand may set a unit to: lending and its reports do the others. */
export const SET_BY_HAND = ['available', 'out_of_service', 'missing']

export const RETIRED_REASONS = [
  'worn_out',
  'beyond_repair',
  'obsolete',
  'lost',
  'sold',
  'donated',
  'other',
]

/** What prices are written in (ISO 4217); the first is a new one's. */
export const CURRENCIES = ['USD', 'SYP', 'EUR', 'TRY', 'AED', 'SAR']

/** How many units one request may add or change: the server's limit. */
export const MOST_AT_ONCE = 500

/* ---- Its documents --------------------------------------------------------------------------- */

/** What a document may be, as the server names it, each with its sign. */
export const FILE_ICONS = {
  invoice: 'bi bi-receipt',
  warranty: 'bi bi-shield-check',
  manual: 'bi bi-journal-text',
  photo: 'bi bi-image',
  other: 'bi bi-file-earmark-text',
}
export const FILE_KINDS = Object.keys(FILE_ICONS)

/** The files taken, by their extensions. */
export const FILE_TYPES = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'docx', 'xlsx']

/* ---- Its tag --------------------------------------------------------------------------------- */

export const TAG_MAX = 30
/** Capitals, digits and dashes: the server's rule. */
export const TAG_PATTERN = /^[A-Z0-9](?:[A-Z0-9-]{0,28}[A-Z0-9])?$/

export const tagText = (value) =>
  String(value ?? '')
    .trim()
    .toUpperCase()
    .replace(/[\s_]+/g, '-')
    .replace(/-{2,}/g, '-')
    .replace(/^-+|-+$/g, '')

/** The first and last of the tags the next `count` of a category would be given. */
export function nextTags(category, tags, count) {
  const prefix = `${TAG_PREFIXES[category] ?? TAG_PREFIXES.other}-`
  let highest = 0
  for (const tag of tags) {
    if (!tag.startsWith(prefix)) continue
    const rest = tag.slice(prefix.length)
    if (/^\d+$/.test(rest)) highest = Math.max(highest, Number(rest))
  }
  const tag = (number) => `${prefix}${String(number).padStart(4, '0')}`
  return [tag(highest + 1), tag(highest + count)]
}

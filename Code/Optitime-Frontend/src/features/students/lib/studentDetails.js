/**
 * A student's own record, as the students screen edits it: who they are,
 * where home is, whom to call, and the certificate they were admitted on.
 *
 * The lists and the rules are the server's (App\Support\Students\StudentDetails),
 * checked here as the person types so a mistake is shown beside its field
 * before anything is sent; the server checks them again and answers with the
 * same reasons. The identity document's number is written, never read back:
 * the screen only ever has its kind and last four characters.
 */

import { toYmd } from '@/lib/clock'
import { westernDigits } from '@/lib/digits'

export const GENDERS = ['male', 'female']
export const RESIDENCIES = ['local', 'international']
export const ID_TYPES = ['national_id', 'passport']
export const GUARDIAN_RELATIONS = [
  'father',
  'mother',
  'brother',
  'sister',
  'spouse',
  'relative',
  'other',
]

/** The certificates, grouped as the screen offers them. */
export const CERTIFICATE_GROUPS = [
  {
    id: 'secondary',
    types: [
      'secondary_scientific',
      'secondary_literary',
      'secondary_vocational',
      'secondary_religious',
      'secondary_foreign',
    ],
  },
  { id: 'higher', types: ['diploma', 'bachelor', 'master', 'other'] },
]

export const CERTIFICATE_ICONS = {
  secondary_scientific: 'bi bi-calculator',
  secondary_literary: 'bi bi-feather',
  secondary_vocational: 'bi bi-tools',
  secondary_religious: 'bi bi-book',
  secondary_foreign: 'bi bi-globe-americas',
  diploma: 'bi bi-award',
  bachelor: 'bi bi-mortarboard',
  master: 'bi bi-mortarboard-fill',
  other: 'bi bi-file-earmark-text',
}

/** Scales a score is usually given out of, offered in one click. */
export const SCORE_SCALES = [100, 2400, 4]

export const LIMITS = Object.freeze({
  minAge: 10,
  maxAge: 100,
  firstCertificateYear: 1950,
  certificateMinAge: 10,
  maxScore: 10000,
  placeOfBirth: 120,
  addressCity: 80,
  addressLine: 190,
  guardianName: 150,
  institution: 150,
  nameEn: 150,
})

export const PHONE_PATTERN = /^\+?[0-9][0-9 ()-]{5,19}$/

/** What a document number may hold, by its kind: a student's and any person's. */
export const ID_PATTERNS = {
  national_id: /^[0-9]{5,20}$/,
  passport: /^[A-Z0-9]{5,20}$/,
}

/** The fields written as they are typed. */
const TEXT_FIELDS = [
  'gender',
  'date_of_birth',
  'place_of_birth',
  'nationality',
  'residency',
  'address_country',
  'address_city',
  'address_line',
  'guardian_name',
  'guardian_relation',
  'guardian_phone',
  'certificate_type',
  'certificate_country',
  'certificate_institution',
]

const NUMBER_FIELDS = ['certificate_year', 'certificate_score', 'certificate_score_max']

/** Which tab each field is on, so a refusal can be shown where it is. */
export const FIELD_TABS = {
  name: 'study',
  name_en: 'study',
  email: 'study',
  phone: 'study',
  university_number: 'study',
  department_id: 'study',
  program_id: 'study',
  year_level: 'study',
  completed_hours: 'study',
  study_status: 'study',
  password: 'study',
  gender: 'personal',
  date_of_birth: 'personal',
  place_of_birth: 'personal',
  nationality: 'personal',
  residency: 'personal',
  id_document_type: 'personal',
  id_document_number: 'personal',
  address_country: 'personal',
  address_city: 'personal',
  address_line: 'personal',
  guardian_name: 'personal',
  guardian_relation: 'personal',
  guardian_phone: 'personal',
  certificate_type: 'certificate',
  certificate_year: 'certificate',
  certificate_score: 'certificate',
  certificate_score_max: 'certificate',
  certificate_country: 'certificate',
  certificate_institution: 'certificate',
}

/** A document number without its spaces, dashes and dots, in capitals. */
function normalNumber(text) {
  return westernDigits(text)
    .replace(/[\s\-./]+/g, '')
    .toUpperCase()
}

/** An empty record. The document's kind starts at a national ID. */
export function emptyDetails() {
  return {
    gender: '',
    date_of_birth: '',
    place_of_birth: '',
    nationality: '',
    residency: '',
    id_document_type: 'national_id',
    id_document_number: '',
    id_document_clear: false,
    address_country: '',
    address_city: '',
    address_line: '',
    guardian_name: '',
    guardian_relation: '',
    guardian_phone: '',
    certificate_type: '',
    certificate_year: '',
    certificate_score: '',
    certificate_score_max: '',
    certificate_country: '',
    certificate_institution: '',
  }
}

/** The server's record as the editor's fields. The document's number is never part of it. */
export function detailsFromApi(details) {
  const draft = emptyDetails()
  if (!details) return draft
  for (const field of TEXT_FIELDS) draft[field] = details[field] ?? ''
  for (const field of NUMBER_FIELDS) {
    draft[field] =
      details[field] === null || details[field] === undefined ? '' : String(details[field])
  }
  if (details.id_document?.type) draft.id_document_type = details.id_document.type
  return draft
}

function numberOrNull(value) {
  const text = westernDigits(value).trim().replace(',', '.')
  if (text === '') return null
  const number = Number(text)
  return Number.isFinite(number) ? number : text
}

/**
 * The record as the API takes it. A document number is sent only when one was
 * typed, its kind alone when only the kind changed, and a removal when asked.
 */
export function detailsPayload(draft, { documentOnFile = null } = {}) {
  const body = {}
  for (const field of TEXT_FIELDS) {
    const text = String(draft[field] ?? '').trim()
    body[field] = text === '' ? null : text
  }
  for (const field of NUMBER_FIELDS) body[field] = numberOrNull(draft[field])

  const number = normalNumber(draft.id_document_number)
  if (draft.id_document_clear) {
    body.id_document_clear = true
  } else if (number) {
    body.id_document_type = draft.id_document_type
    body.id_document_number = number
  } else if (documentOnFile && draft.id_document_type !== documentOnFile.type) {
    body.id_document_type = draft.id_document_type
  }
  return body
}

/** Whole years between a "YYYY-MM-DD" birth date and a day. */
export function ageOn(birth, day = new Date()) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(birth ?? ''))
  if (!match) return null
  const [year, month, date] = match.slice(1).map(Number)
  let age = day.getFullYear() - year
  const before =
    day.getMonth() + 1 < month || (day.getMonth() + 1 === month && day.getDate() < date)
  if (before) age -= 1
  return age
}

/** Days until the next birthday (0 on the day itself); 29 February falls on the 28th otherwise. */
export function daysToBirthday(birth, day = new Date()) {
  const match = /^\d{4}-(\d{2})-(\d{2})$/.exec(String(birth ?? ''))
  if (!match) return null
  const month = Number(match[1])
  const date = Number(match[2])
  const today = new Date(day.getFullYear(), day.getMonth(), day.getDate())
  const on = (year) => {
    const leap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0
    return month === 2 && date === 29 && !leap
      ? new Date(year, 1, 28)
      : new Date(year, month - 1, date)
  }
  let next = on(today.getFullYear())
  if (next < today) next = on(today.getFullYear() + 1)
  return Math.round((next - today) / 86400000)
}

/** The share a score is of its scale, 0–100, or null when either is missing. */
export function scorePercent(score, max) {
  const value = Number(numberOrNull(score))
  const scale = Number(numberOrNull(max))
  if (!Number.isFinite(value) || !Number.isFinite(scale) || scale <= 0) return null
  return Math.max(0, Math.min(100, (value / scale) * 100))
}

/**
 * The same refusals as the server, each a reason the screen translates.
 *
 * @returns {Record<string, string>} field → reason
 */
export function detailProblems(draft, { today = new Date(), documentOnFile = null } = {}) {
  const found = {}
  const birth = String(draft.date_of_birth ?? '')
  const age = ageOn(birth, today)
  if (birth) {
    if (age === null) found.date_of_birth = 'date'
    else if (birth > toYmd(today)) found.date_of_birth = 'future'
    else if (age < LIMITS.minAge) found.date_of_birth = 'too_young'
    else if (age > LIMITS.maxAge) found.date_of_birth = 'too_old'
  }

  const year = numberOrNull(draft.certificate_year)
  if (year !== null) {
    if (
      !Number.isInteger(year) ||
      year < LIMITS.firstCertificateYear ||
      year > today.getFullYear()
    ) {
      found.certificate_year = 'year_range'
    } else if (age !== null && year < Number(birth.slice(0, 4)) + LIMITS.certificateMinAge) {
      found.certificate_year = 'before_birth'
    }
  }

  const score = numberOrNull(draft.certificate_score)
  const max = numberOrNull(draft.certificate_score_max)
  if (max !== null && (typeof max !== 'number' || max <= 0 || max > LIMITS.maxScore)) {
    found.certificate_score_max = 'scale'
  }
  if (score !== null) {
    if (typeof score !== 'number' || score < 0 || score > LIMITS.maxScore)
      found.certificate_score = 'number'
    else if (max === null) found.certificate_score_max = 'required'
    else if (typeof max === 'number' && score > max) found.certificate_score = 'over_max'
  }

  for (const field of ['guardian_phone']) {
    const text = westernDigits(draft[field]).trim()
    if (text && !PHONE_PATTERN.test(text)) found[field] = 'phone'
  }

  if (!draft.id_document_clear) {
    const number = normalNumber(draft.id_document_number)
    if (number && !ID_PATTERNS[draft.id_document_type]?.test(number)) {
      found.id_document_number =
        draft.id_document_type === 'passport' ? 'format_passport' : 'format_national'
    }
    // A new kind for a number that can no longer be read needs the number again.
    if (
      !number &&
      documentOnFile?.readable === false &&
      draft.id_document_type !== documentOnFile.type
    ) {
      found.id_document_number = 'unreadable'
    }
  }
  return found
}

/** Syria's governorates, offered (not imposed) for a city when the country is Syria. */
export const SYRIAN_GOVERNORATES = [
  { ar: 'دمشق', en: 'Damascus' },
  { ar: 'ريف دمشق', en: 'Rural Damascus' },
  { ar: 'حلب', en: 'Aleppo' },
  { ar: 'حمص', en: 'Homs' },
  { ar: 'حماة', en: 'Hama' },
  { ar: 'اللاذقية', en: 'Latakia' },
  { ar: 'طرطوس', en: 'Tartus' },
  { ar: 'إدلب', en: 'Idlib' },
  { ar: 'درعا', en: 'Daraa' },
  { ar: 'السويداء', en: 'As-Suwayda' },
  { ar: 'القنيطرة', en: 'Quneitra' },
  { ar: 'دير الزور', en: 'Deir ez-Zor' },
  { ar: 'الرقة', en: 'Raqqa' },
  { ar: 'الحسكة', en: 'Al-Hasakah' },
]

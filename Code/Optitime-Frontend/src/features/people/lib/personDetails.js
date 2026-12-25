/**
 * A person's own record as the screens hold it: a teacher's now, any
 * person's later. It follows a student's record (features/students): the same
 * kinds of document, telephone numbers and relations, checked the same way
 * before it is sent; what the server still refuses is said by field.
 */
import {
  GENDERS,
  GUARDIAN_RELATIONS,
  ID_PATTERNS,
  ID_TYPES,
  PHONE_PATTERN,
  ageOn,
} from '@/features/students/lib/studentDetails'
import { westernDigits } from '@/lib/digits'

export { GENDERS, ID_TYPES }
export const RELATIONS = GUARDIAN_RELATIONS

export const LIMITS = Object.freeze({
  minAge: 16,
  maxAge: 100,
  place: 120,
  city: 80,
  line: 190,
  name: 150,
  parent: 100,
  email: 190,
})

const FIELDS = [
  'father_name',
  'mother_name',
  'phone',
  'second_phone',
  'personal_email',
  'gender',
  'date_of_birth',
  'place_of_birth',
  'nationality',
  'address_country',
  'address_city',
  'address_line',
  'emergency_name',
  'emergency_relation',
  'emergency_phone',
  'joined_on',
]
const PHONES = ['phone', 'second_phone', 'emergency_phone']
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

/** The record as the form holds it; a document number is typed anew, the one kept is said by its last four. */
export function personDraft(details = {}) {
  return {
    ...Object.fromEntries(FIELDS.map((field) => [field, details?.[field] ?? ''])),
    id_document_type: details?.id_document?.type ?? '',
    id_document_number: '',
    id_document_clear: false,
  }
}

const tidy = (value) => westernDigits(String(value ?? '')).trim()

/** What is sent: every field, an empty one as nothing; the document only when typed, changed or let go. */
export function personPayload(draft, details) {
  const body = Object.fromEntries(FIELDS.map((field) => [field, tidy(draft[field]) || null]))
  if (draft.id_document_clear) return { ...body, id_document_clear: true }
  const number = tidy(draft.id_document_number)
  if (number)
    Object.assign(body, {
      id_document_type: draft.id_document_type || null,
      id_document_number: number,
    })
  else if (draft.id_document_type !== (details?.id_document?.type ?? ''))
    body.id_document_type = draft.id_document_type || null
  return body
}

const normalNumber = (value) =>
  tidy(value)
    .replace(/[\s\-./]+/g, '')
    .toUpperCase()

/**
 * What stops it being saved, by field, as a reason: a telephone or an
 * address that is not one, a birth date to come or too far either way, a day
 * joined to come or before the age to work, a document of the wrong shape.
 *
 * @returns {Record<string, string>}
 */
export function personProblems(draft, { today = new Date(), onFile = null } = {}) {
  const found = {}
  for (const field of PHONES) {
    if (tidy(draft[field]) && !PHONE_PATTERN.test(tidy(draft[field]))) found[field] = 'phone'
  }
  if (tidy(draft.personal_email) && !EMAIL.test(tidy(draft.personal_email)))
    found.personal_email = 'email'
  const age = ageOn(draft.date_of_birth, today)
  if (draft.date_of_birth && age !== null) {
    if (age < 0) found.date_of_birth = 'future'
    else if (age < LIMITS.minAge) found.date_of_birth = 'too_young'
    else if (age > LIMITS.maxAge) found.date_of_birth = 'too_old'
  }
  if (draft.joined_on && ageOn(draft.joined_on, today) < 0) found.joined_on = 'future'
  else if (draft.joined_on && draft.date_of_birth && !found.date_of_birth) {
    const joined = new Date(`${draft.joined_on}T12:00:00`)
    if (ageOn(draft.date_of_birth, joined) < LIMITS.minAge) found.joined_on = 'before_age'
  }
  if (!draft.id_document_clear) {
    const number = normalNumber(draft.id_document_number)
    if (number && !draft.id_document_type) found.id_document_type = 'required'
    else if (number && !ID_PATTERNS[draft.id_document_type]?.test(number))
      found.id_document_number = 'format'
    else if (!number && draft.id_document_type && !onFile) found.id_document_number = 'required'
  }
  return found
}

/** The reasons the server gives by field, as the form says them. */
const SAID = ['required', 'format', 'taken', 'future', 'too_young', 'too_old', 'before_age']
export function personRefusals(error) {
  const fields = error?.status === 422 ? (error.data?.errors ?? {}) : {}
  return Object.fromEntries(
    Object.entries(fields)
      .filter(([field]) => [...FIELDS, 'id_document_type', 'id_document_number'].includes(field))
      .map(([field, [reason]]) => [
        field,
        SAID.includes(reason) ? reason : PHONES.includes(field) ? 'phone' : 'invalid',
      ]),
  )
}

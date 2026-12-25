/** What a speciality must be before it is sent: as the server checks it, said before it does. */
import { text } from '@/lib/names'

/** The server trims a code and keeps up to this many characters. */
export const MAX_CODE = 50
export const MAX_NAME = 150

/** A speciality being written, from one as it is saved, or a new one. */
export const draftOf = (row) => ({
  code: row?.code ?? '',
  name_ar: row?.name_ar ?? '',
  name_en: row?.name_en ?? '',
  is_active: row?.is_active ?? true,
})

/**
 * What is wrong with a draft, by field, as words' keys under `errors`. A code
 * is one whatever its letters' case, so another one's code is taken.
 *
 * @param {ReturnType<typeof draftOf>} draft
 * @param {Array<{ id: string, code: string }>} others those there are
 * @param {string} [self] the one being changed
 * @returns {Record<string, string>}
 */
export function problemsOf(draft, others, self = '') {
  const found = {}
  const code = text(draft.code)
  if (!code) found.code = 'codeRequired'
  else if (code.length > MAX_CODE) found.code = 'codeLength'
  else if (others.some((one) => one.id !== self && one.code.toLowerCase() === code.toLowerCase()))
    found.code = 'codeTaken'
  for (const field of ['name_ar', 'name_en']) {
    const name = text(draft[field])
    if (!name) found[field] = 'nameRequired'
    else if (name.length > MAX_NAME) found[field] = 'nameLength'
  }
  return found
}

/**
 * The query string of what was given, the empty ones and what is not so left
 * out; a list repeats its name (`type[]=…`).
 *
 * @param {Record<string, unknown>} given
 * @returns {string} with its `?`, or nothing at all
 */
export function queryOf(given = {}) {
  const query = new URLSearchParams()
  for (const [name, value] of Object.entries(given)) {
    const many = Array.isArray(value)
    for (const one of many ? value : [value]) {
      if (one === '' || one === null || one === undefined || one === false) continue
      query.append(many ? `${name}[]` : name, one === true ? 1 : one)
    }
  }
  const text = `${query}`
  return text && `?${text}`
}

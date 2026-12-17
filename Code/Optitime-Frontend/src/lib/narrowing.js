/** Which rows of a register answer what it is asked, and how many there are of each kind. */
import { folded } from '@/lib/names'

/** Those that have each of the words looked for, in their own `words`, folded. */
export function foundBy(q, rows) {
  const words = folded(q).split(/\s+/).filter(Boolean)
  return rows.filter((row) => words.every((word) => row.words.includes(word)))
}

/**
 * @template Row
 * @param {Row[]} rows each with its `words`, for the search
 * @param {Record<string, string>} shown what is asked: the words `q`, and each narrowing
 * @param {Record<string, (row: Row, value: string) => boolean>} tests one a narrowing, true where the row stays
 * @param {string[]} [apart] what to leave out of it, as the count beside a
 *   choice does: it says what choosing it would show
 * @returns {Row[]}
 */
export function answering(rows, shown, tests, apart = []) {
  const asked = Object.entries(tests).filter(([key]) => shown[key] && !apart.includes(key))
  return foundBy(
    shown.q,
    rows.filter((row) => asked.every(([key, test]) => test(row, shown[key]))),
  )
}

/** The numbers there are among the rows, as choices: each once, in their order. */
export const numbersIn = (rows, pick) =>
  [...new Set(rows.map(pick))]
    .filter((value) => value !== null)
    .sort((a, b) => a - b)
    .map(String)

/** The choices of a narrowing, each with how many of the rows it would show. */
export const choicesFrom = (values, rows, test) =>
  values.map((value) => ({ value, count: rows.filter((row) => test(row, value)).length }))

/** How many there are by what `pick` says of each, which may be several things. */
export function tally(rows, pick) {
  const counts = new Map()
  for (const value of rows.flatMap(pick)) counts.set(value, (counts.get(value) ?? 0) + 1)
  return (value) => counts.get(value) ?? 0
}

/**
 * A teacher's degrees as the file holds them: a line each, keyed so a line
 * keeps its focus while others move, checked as the server checks them, and
 * the highest of them, which is the teacher's highest degree.
 */

import { countryName } from '@/lib/countries'
import { text } from '@/lib/names'

/** The levels, highest first: the server's Instructor::DEGREES. */
export const DEGREE_LEVELS = ['phd', 'master', 'bachelor']
/** More degrees than anyone holds: the server's limit. */
export const MAX_DEGREES = 8
export const DEGREE_TEXT = 150
export const FIRST_YEAR = 1950

let seed = 0

export function degreeRow(degree = {}) {
  seed += 1
  return {
    key: `degree-${seed}`,
    level: degree.level ?? DEGREE_LEVELS[0],
    field: degree.field ?? '',
    institution: degree.institution ?? '',
    country: degree.country ?? '',
    year: degree.year ?? '',
  }
}

/** A new line: the highest level the list does not hold yet. */
export function nextDegree(rows) {
  const level = DEGREE_LEVELS.find((one) => !rows.some((row) => row.level === one))
  return degreeRow({ level: level ?? DEGREE_LEVELS.at(-1) })
}

export const yearOf = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? '' : number
}

export function degreesPayload(rows = []) {
  return rows.map((row) => ({
    level: row.level,
    field: text(row.field) || null,
    institution: text(row.institution),
    country: row.country || null,
    year: row.year === '' || row.year === null ? null : Number(row.year),
  }))
}

/** A degree in words: where it was given and in what; then its country and year. */
export function degreeWords(degree, locale, comma) {
  return {
    what: [text(degree.institution), text(degree.field)].filter(Boolean).join(' — '),
    where: [degree.country && countryName(degree.country, locale), degree.year]
      .filter(Boolean)
      .join(comma),
  }
}

/** The highest level listed; none while the list is empty. */
export function highestOf(rows = []) {
  return DEGREE_LEVELS.find((level) => rows.some((row) => row.level === level)) ?? ''
}

const rank = (level) => DEGREE_LEVELS.length - DEGREE_LEVELS.indexOf(level)
const given = (year) => year !== '' && year !== null

/**
 * What stops the degrees being saved, by `degrees.{place}.{field}`: where a
 * degree was given is needed, its year is a real one, and a higher degree is
 * not given before a lower one.
 */
export function degreeProblems(rows = [], thisYear = new Date().getFullYear()) {
  const found = {}
  rows.forEach((row, at) => {
    if (!text(row.institution)) found[`degrees.${at}.institution`] = 'institutionRequired'
    if (!given(row.year)) return
    if (row.year < FIRST_YEAR || row.year > thisYear) found[`degrees.${at}.year`] = 'yearRange'
    else if (
      rows.some(
        (other) =>
          given(other.year) && rank(row.level) > rank(other.level) && row.year < other.year,
      )
    )
      found[`degrees.${at}.year`] = 'beforeLower'
  })
  return found
}

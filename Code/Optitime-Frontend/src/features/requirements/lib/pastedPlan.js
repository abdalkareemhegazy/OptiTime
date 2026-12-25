/**
 * A study plan as it is copied from a sheet or a document: a course a line,
 * its cells apart by tabs, bars, semicolons, wide spaces or commas. A line of
 * heads says what each cell is; without one, each is told by how it is
 * written. A year alone on a line is the year of the courses under it.
 */
import { MAX_CREDIT_HOURS, MAX_HOURS } from '@/features/courses/lib/courseRules'
import { MAX_STAGE } from '@/features/requirements/lib/drawing'
import { westernDigits } from '@/lib/digits'
import { codeText, folded } from '@/lib/names'

/** What a head over a column says it is: the first of these it answers. */
const HEADS = [
  ['with', /متزامن|مرافق|coreq/],
  ['needs', /متطلب|سابق|شرط|prereq|require/],
  ['year', /سنه|مستوي|year|level/],
  ['term', /فصل|term|semester/],
  ['required_hours', /اسبوع|week|contact/],
  ['credit_hours', /ساع|معتمد|وحدات|credit|hour|unit/],
  ['code', /رمز|كود|رقم|code/],
  ['name_en', /نكليزي|نجليزي|english/],
  ['name_ar', /اسم|مقرر|ماده|عربي|name|course|title|subject/],
]
const headOf = (cell) => HEADS.find(([, says]) => says.test(folded(cell)))?.[0]

/* ---- A code ------------------------------------------------------------------------------------ */

/** Letters and digits: CS101, "AI 201", MATH-12B. */
const isCode = (cell) => /^[a-z]{1,10}[\s-]?\d{2,5}[a-z]?$/i.test(cell)
/** Where a code is looked for: in any letters, with spaces between them, or digits alone. */
const CODE = /^(?:\p{L}{1,10}|\p{L}{1,3}(?:[\s.]+\p{L}{1,3}){1,2})?[\s.-]*\d{2,8}\p{L}?$/u

/** The code a cell is, whatever mark is after it; '' when it is none. */
export function codeIn(cell) {
  const bare = cell.replace(/[^\p{L}\d]+$/u, '')
  return CODE.test(bare) ? codeText(bare) : ''
}

/** Between two courses a cell asks for: the next is needed too, or either of them will do. */
const BETWEEN = /([,،;؛+&/]|\s(?:أو|او|or|and)\s|\sو\s?)/i
const EITHER = /^(?:\/|\s(?:أو|او|or)\s)$/i
const onlyCodes = (cell) => cell.split(BETWEEN).every((part, at) => at % 2 || isCode(part.trim()))

/** What is written where nothing is asked for: "لا يوجد", "None", "-". */
const NOTHING = /^(?:لا ?يوجد|لا شيء|بلا|بدون|ليس|no|none|nil|n\/a)(?![\p{L}\d])|^[^\p{L}\d]*$/u

/**
 * The courses a cell asks for, each by its code or its name: groups all
 * needed, any one of a group being enough.
 *
 * @param {string} cell
 * @param {(said: string) => any} isCourse a name may itself have "و" in it:
 *   the most that is a course's is one
 * @returns {string[][]}
 */
export function groupsIn(cell, isCourse) {
  if (NOTHING.test(folded(cell))) return []
  const parts = cell.split(BETWEEN)
  const groups = [[]]
  for (let at = 0; at < parts.length; ) {
    const upTo = (end) =>
      parts
        .slice(at, end + 1)
        .join('')
        .trim()
    let end = parts.length - 1
    while (end > at && !isCourse(upTo(end))) end -= 2
    if (upTo(end)) groups.at(-1).push(upTo(end))
    if (!EITHER.test(parts[end + 1] ?? '/')) groups.push([])
    at = end + 2
  }
  return groups.filter((group) => group.length)
}

/* ---- A year, written as a number or as a word ------------------------------------------------ */

const ORDINALS = [
  'اول|first',
  'ثان|second',
  'ثالث|third',
  'رابع|fourth',
  'خامس|fifth',
  'سادس|sixth',
]
const ORDINAL = ORDINALS.map((one) => new RegExp(`^(?:ال)?(?:${one})`))
const YEAR = /(?:سنه|مستوي|year|level)\s*:?\s*(\S+)|(\S+)\s+(?:year|level)/
/** A line that is a heading: "السنة الأولى، الفصل الثاني", "Second year". */
const HEADING = /^(?:ال)?(?:سنه|مستوي|فصل)|^(?:year|level|term|semester)|^\S+\s+(?:year|level)/
/** What begins a line that adds up the ones over it. */
const TOTAL = /^(?:ال)?(?:مجموع|اجمالي)|^total(?![a-z])/

/** The terms a plan may have. */
const MOST_TERMS = 20

function numberFrom(word = '', most = MAX_STAGE) {
  const number = /^\d+/.test(word)
    ? Number.parseInt(word, 10)
    : ORDINAL.findIndex((says) => says.test(word)) + 1
  return number >= 1 && number <= most ? number : undefined
}
const yearFrom = (word) => numberFrom(word)

const TERM = /(?:فصل|term|semester)\s*:?\s*(\S+)|(\S+)\s+(?:term|semester)/
/** A term, of its year where one is said with it: "الفصل الثاني", "Term 3". */
function termIn(said) {
  const [, after, before] = folded(said).match(TERM) ?? []
  return numberFrom(after, MOST_TERMS) ?? numberFrom(before, MOST_TERMS)
}

function yearIn(said) {
  const [, after, before] = folded(said).match(YEAR) ?? []
  return yearFrom(after) ?? yearFrom(before)
}

/** A cell that is a year and nothing else: "السنة الثانية", "Year 2". */
const isYear = (cell) => cell.split(/\s+/).length === 2 && yearIn(cell) !== undefined

/* ---- A line ----------------------------------------------------------------------------------- */

const MARKS = [/\t/, /\|/, /[;؛]/, /\s{2,}/, /[,،]/]
/** Nothing between its cells: "CS101 - برمجة 1 (3 ساعات)". */
const PLAIN = /^([a-z]+-?\d{2,5}[a-z]?)[\s.:–-]+(.+?)(?:\s+\(?(\d{1,2})\s*(?:ساع|h|cr)[^)]*\)?)?$/i
/** A sheet's cell of several lines is in quotes. */
const QUOTED = /(^|\t)"((?:[^"]|"")*)"(?=\t|$)/gm

const linesOf = (text) =>
  westernDigits(text)
    .replace(/\r/g, '')
    .replace(QUOTED, (_, mark, cell) => `${mark}${cell.replace(/\n+/g, '، ').replace(/""/g, '"')}`)
    .split('\n')

function cellsOf(line) {
  const bare = line.replace(/^\s*\|\s*|\s*\|\s*$/g, '').replace(/^ +| +$/g, '')
  const mark = MARKS.find((one) => one.test(bare))
  if (mark) return bare.split(mark).map((cell) => cell.trim().replace(/^"(.*)"$/, '$1'))
  const [, ...parts] = bare.match(PLAIN) ?? []
  return parts.length ? parts.map((part) => part ?? '') : [bare]
}

const isNumber = (cell) => /^\d{1,2}$/.test(cell)
const inArabic = (cell) => /[؀-ۿ]/.test(cell)
const hoursIn = (cell, most) => {
  const [digits] = cell.match(/\d+/) ?? []
  return digits !== undefined && Number(digits) <= most ? Number(digits) : undefined
}

/** A line read by the heads over its cells. */
function readByHeads(cells, heads) {
  const at = (head) => cells[heads.indexOf(head)] ?? ''
  const name = at('name_ar')
  // A sheet in English heads its only names "Course name".
  const english = !inArabic(name) && !at('name_en')
  return {
    code: codeIn(at('code')),
    name_ar: english ? '' : name,
    name_en: english ? name : at('name_en'),
    credit_hours: hoursIn(at('credit_hours'), MAX_CREDIT_HOURS),
    required_hours: hoursIn(at('required_hours'), MAX_HOURS),
    year: yearIn(at('year')) ?? yearFrom(folded(at('year'))),
    term: termIn(at('term')) ?? numberFrom(folded(at('term')), MOST_TERMS),
    needs: at('needs'),
    with: at('with'),
  }
}

/** A line read by how its cells are written: its first code is the course's, the others what it needs. */
function readByLook(cells) {
  const [code = '', ...needs] = cells.filter(onlyCodes)
  const words = cells.filter((cell) => cell && !onlyCodes(cell) && !isNumber(cell))
  const names = words.filter((cell) => !isYear(cell))
  return {
    code: codeText(code),
    name_ar: names.find(inArabic) ?? '',
    name_en: names.find((cell) => !inArabic(cell) && /[a-z]/i.test(cell)) ?? '',
    credit_hours: hoursIn(cells.find(isNumber) ?? '', MAX_CREDIT_HOURS),
    year: yearIn(words.find(isYear) ?? ''),
    needs: needs.join('، '),
    with: '',
  }
}

/**
 * @param {string} text
 * @returns {{ rows: any[], unread: string[] }} a row a course, what it needs
 *   and is studied with as it was written; `unread`, the lines no code was
 *   found in
 */
export function readPlan(text) {
  const rows = new Map()
  const unread = []
  let heads = null
  let year
  let term
  for (const line of linesOf(text)) {
    const cells = cellsOf(line)
    const said = cells.filter((cell) => /[\p{L}\d]/u.test(cell))
    const kinds = cells.map(headOf)
    const whole = said.join(' ')
    if (!said.length) continue
    if (said.length > 1 && kinds.includes('code') && !/\d/.test(whole)) {
      heads = kinds
      continue
    }
    const row = heads ? readByHeads(cells, heads) : readByLook(cells)
    if (row.code && !TOTAL.test(folded(row.code))) {
      if (!rows.has(row.code))
        rows.set(row.code, { ...row, year: row.year ?? year, term: row.term ?? term })
    } else if (HEADING.test(folded(whole))) {
      // "السنة الثانية، الفصل الأول": a year begins its terms again.
      const said = yearIn(whole)
      if (said) term = undefined
      year = said ?? year
      term = termIn(whole) ?? term
    } else if (!TOTAL.test(folded(whole))) unread.push(whole)
  }
  return { rows: [...rows.values()], unread }
}

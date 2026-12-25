/**
 * A course's syllabus (Phase 4, step 5): what it teaches, week by week, in
 * the order it is taught, in a part for its lectures and a part for its lab.
 * A topic keeps its id when edited or moved, so what the teaching phase
 * records against it survives.
 */

import { westernDigits } from '@/lib/digits'

export const MAX_TOPICS = 200
export const MAX_WEEK = 60
export const MAX_TITLE = 255
export const MAX_DESCRIPTION = 2000
export const DEFAULT_WEEKS = 16

/** The lectures' part and the lab's, in the order shown. */
const PARTS = ['theory', 'lab']

function partOf(value) {
  return value === 'lab' ? 'lab' : 'theory'
}

function partIndex(row) {
  return PARTS.indexOf(partOf(row?.component))
}

let seed = 0
/** A key for the editor, stable while a topic moves between weeks. */
export function topicKey() {
  seed += 1
  return `t${seed}`
}

function text(value) {
  return value === null || value === undefined ? '' : String(value)
}

function weekOf(value) {
  const week = Number(value)
  return Number.isInteger(week) && week >= 1 ? Math.min(week, MAX_WEEK) : 1
}

/** The API's syllabus as editor rows, week by week in order. */
export function topicsFromApi(list) {
  return (Array.isArray(list) ? list : [])
    .map((item) => ({
      key: topicKey(),
      id: item?.id ? String(item.id) : null,
      component: partOf(item?.component),
      week_no: weekOf(item?.week_no),
      title_ar: text(item?.title_ar),
      title_en: text(item?.title_en),
      description: text(item?.description),
      sort: Number(item?.sort) || 0,
    }))
    .sort((a, b) => a.week_no - b.week_no || partIndex(a) - partIndex(b) || a.sort - b.sort)
}

/**
 * The rows in the order they are taught: by week, the lectures' before the
 * lab's, then as placed in the week.
 */
export function orderedTopics(rows) {
  return (rows || [])
    .map((row, index) => ({ row, index }))
    .sort(
      (a, b) =>
        a.row.week_no - b.row.week_no || partIndex(a.row) - partIndex(b.row) || a.index - b.index,
    )
    .map(({ row }) => row)
}

/** The rows of one part, or all of them. */
export function rowsOfPart(rows, part = null) {
  return part ? (rows || []).filter((row) => partOf(row.component) === part) : rows || []
}

/**
 * The parts to show: those the course has, and any other a topic is still in
 * (a course that lost its lab keeps showing the lab's topics until they go).
 */
export function partsShown(parts, rows) {
  const has = new Set((Array.isArray(parts) && parts.length ? parts : ['theory']).map(partOf))
  for (const row of rows || []) has.add(partOf(row.component))
  return PARTS.filter((part) => has.has(part))
}

/** The request body, in the order taught. */
export function topicsToApi(rows) {
  return orderedTopics(rows).map((row) => ({
    id: row.id || null,
    component: partOf(row.component),
    week_no: row.week_no,
    title_ar: row.title_ar.trim(),
    title_en: row.title_en.trim() || null,
    description: row.description.trim() || null,
  }))
}

/** What changes a save: the order and the words, not the editor's keys. */
export function syllabusSnapshot(rows) {
  return JSON.stringify(topicsToApi(rows))
}

/**
 * The weeks to show: every week up to the term's (or further, where a topic
 * or an added week reaches), each with its topics in order; of one part when
 * a part is given.
 */
export function weeksOf(rows, { guide = DEFAULT_WEEKS, extra = 0, part = null } = {}) {
  const ordered = orderedTopics(rowsOfPart(rows, part))
  const last = ordered.reduce((max, row) => Math.max(max, row.week_no), 0)
  const count = Math.min(MAX_WEEK, Math.max(guide, last) + extra)
  const weeks = []
  for (let week = 1; week <= count; week += 1) {
    weeks.push({
      week,
      beyond: week > guide,
      topics: ordered.filter((row) => row.week_no === week),
    })
  }
  return weeks
}

/**
 * How the syllabus (or one part of it) lies against the term: topics, weeks
 * with one, weeks without.
 */
export function syllabusSummary(rows, guide = DEFAULT_WEEKS, part = null) {
  const own = rowsOfPart(rows, part)
  const weeks = new Set(own.map((row) => row.week_no))
  const within = [...weeks].filter((week) => week <= guide).length
  return {
    topics: own.length,
    weeks: weeks.size,
    empty: Math.max(0, guide - within),
    beyond: [...weeks].filter((week) => week > guide).length,
    last: weeks.size ? Math.max(...weeks) : 0,
  }
}

// "3: topic", "3 - topic", "3) topic", "week 3: topic", "الأسبوع 3: topic"
const WEEK_PREFIX =
  /^\s*(?:(?:week|wk|الأسبوع|اسبوع|أسبوع)\s*)?([0-9٠-٩]{1,2})\s*[:.)\-–—]\s*(.+)$/i

/**
 * Topics from pasted lines. A line may name its week ("3: Arrays"); the
 * others go one a week from `startWeek`, or all into `startWeek`. "Arabic |
 * English" gives both titles.
 *
 * @returns {{ week_no: number, title_ar: string, title_en: string }[]}
 */
export function parsePasted(value, { startWeek = 1, oneWeek = false } = {}) {
  const topics = []
  let next = weekOf(startWeek)
  for (const raw of text(value).split(/\r?\n/)) {
    const line = raw.trim().replace(/^[•\-*·]\s*/, '')
    if (!line) continue
    let week = null
    let title = line
    const match = line.match(WEEK_PREFIX)
    if (match) {
      week = weekOf(Number(westernDigits(match[1])))
      title = match[2].trim()
    }
    const [ar, en = ''] = title.split(/\s+\|\s+/)
    if (!ar.trim()) continue
    if (week === null) {
      week = oneWeek ? weekOf(startWeek) : next
      if (!oneWeek) next = Math.min(MAX_WEEK, next + 1)
    }
    topics.push({
      week_no: week,
      title_ar: ar.trim().slice(0, MAX_TITLE),
      title_en: en.trim().slice(0, MAX_TITLE),
    })
  }
  return topics
}

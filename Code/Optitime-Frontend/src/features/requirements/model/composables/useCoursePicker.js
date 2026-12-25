import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { MAX_STAGE, isStill, stageOfLevel } from '@/features/requirements/lib/drawing'
import {
  FACET_KEYS,
  SORTS,
  START,
  choicesOf,
  chosen,
  inDepartments,
  rowOf,
} from '@/features/requirements/lib/picking'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { number } from '@/lib/formats'
import { folded, localName } from '@/lib/names'
import { foundBy, tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'

const KEY = 'pages.requirements.board'
const COURSES = 'pages.coursesManagement'
const NONE = { colleges: [], courses: [] }

/**
 * The courses there are that may be put where the card asks: the other
 * departments', and this one's from their other years; asked by a line, those
 * it may go to. One that was put stays in the list, to be pressed again.
 */
export function useCoursePicker() {
  const { t } = useI18n()
  const board = useBoard()
  const { yearOf, counted, boardKey } = useRequirementWords()
  const { stage, tie, puts } = board.adding
  const narrowing = useNarrowing(START, ['sort'], board.picking)
  const { shown } = narrowing

  /* ---- Which there are ------------------------------------------------------------------------- */

  /** One on the board: it may be moved to the year, or the line may go to it where it stands. */
  function mayTake(course) {
    if (!course.is_active || !course.code) return false
    if (tie) return !board.why(board.lineTo(course.id))
    return !board.free && !isStill(course) && course.stage !== stage
  }
  const isOffered = (course) => puts.has(course.id) || mayTake(course)
  /** What another department's course needs, or counts for, is drawn on its own map. */
  const mayBring = computed(
    () => board.sheet.kind === 'term' || !tie || (tie.way === 'before' && board.pen !== 'equals'),
  )
  const elsewhere = computed(() => board.elsewhere ?? NONE)
  const own = board.answer.department_id

  /** The year that fits: the one asked for, or the next to the course the line came from, on its side. */
  const from = tie && board.drawing.courses.get(tie.id).stage
  const fitting = tie ? from && from + (tie.way === 'before' ? -1 : 1) : stage
  const nearby = board.answer.places
    .map((college) => college.departments.map((one) => one.id))
    .find((ids) => ids.includes(own))
  /**
   * How many years from there, and whether another college's; later, one whose
   * like is on the board; last, one on the wrong side of that course.
   */
  function farOf(course, hasLike) {
    const at = course.stage ?? stageOfLevel(board.drawing, course.level)
    const years = at && fitting ? Math.abs(at - fitting) : 0
    const others = course.external && !nearby?.includes(course.department?.id) ? 1 : 0
    const wrong = at && from && (tie.way === 'before' ? at > from : at < from)
    const near = tie ? years + others * MAX_STAGE : years * 2 + others
    return near + (hasLike ? 50 : 0) + (wrong ? 100 : 0)
  }

  const rows = computed(() => {
    const { courses, lines } = board.drawing
    const neededHere = tally(lines, (line) => line.from)
    const neededThere = new Map(elsewhere.value.courses.map((one) => [one.id, one.needed_by]))
    const names = new Set([...courses.values()].map((one) => folded(one.name_ar)))
    const row = (course, here) =>
      rowOf(course, {
        departmentId: course.department_id ?? course.department?.id ?? own,
        needed: course.external ? (neededThere.get(course.id) ?? 0) : neededHere(course.id),
        here,
        far: farOf(course, !courses.has(course.id) && names.has(folded(course.name_ar))),
      })
    const there = mayBring.value ? elsewhere.value.courses : []
    return [
      ...[...courses.values()]
        .filter(isOffered)
        .map((course) => row(course, !puts.has(course.id) || Boolean(puts.get(course.id)))),
      ...there.filter((course) => !courses.has(course.id)).map((course) => row(course, false)),
    ]
  })
  const isPut = (row) =>
    puts.has(row.id) && board.drawing.courses.has(row.id) && !mayTake(row.course)

  /* ---- Which of them are shown ------------------------------------------------------------------ */

  const visible = computed(() => chosen(rows.value, shown))
  /** Looked for, those on the board that cannot be chosen are shown where they stand. */
  const already = computed(() => {
    if (!shown.q.trim()) return []
    const others = [...board.drawing.courses.values()].filter(
      (course) => course.id !== tie?.id && !isOffered(course),
    )
    return foundBy(
      shown.q,
      others.map((course) => rowOf(course, { shut: true })),
    )
  })
  /** Under what a press does with them: first those on the board, for a line, or while some have no year. */
  const GROUPS = {
    here: { says: tie ? 'here' : 'moves', rows: () => visible.value.filter((row) => row.here) },
    there: {
      says: tie || board.free ? 'there' : 'stands',
      rows: () => visible.value.filter((row) => !row.here),
    },
    already: { says: 'already', rows: () => already.value },
  }
  const groups = computed(() =>
    [...(tie || board.stageless ? ['here', 'there'] : ['there', 'here']), 'already']
      .map((key) => ({
        key,
        says: t(boardKey(`add.groups.${GROUPS[key].says}`)),
        rows: GROUPS[key].rows(),
      }))
      .filter((group) => group.rows.length),
  )

  /** When none may be chosen: how many there are outside what is narrowed, or why there are none. */
  const none = computed(() => {
    if (visible.value.length) return null
    const beyond = foundBy(shown.q, rows.value).length
    if (beyond) return { beyond, says: counted(`${KEY}.add.beyond`, beyond) }
    if (already.value.length) return { says: '' }
    const theirs = mayBring.value ? [] : elsewhere.value.courses.map((course) => rowOf(course))
    if (foundBy(shown.q, theirs).length) return { says: t(`${KEY}.add.theirs`) }
    return { says: t(`${KEY}.add.none`), unknown: true }
  })
  /** The same words, asked of them all. */
  function widen() {
    const { q } = shown
    narrowing.clear()
    shown.q = q
  }

  const places = computed(() => {
    const count = inDepartments(rows.value)
    const option = ({ id, ...department }) => ({
      value: id,
      label: t(`${KEY}.add.place`, { name: localName(department), count: number(count(id)) }),
    })
    const mine = board.answer.places
      .flatMap((college) => college.departments)
      .filter((one) => one.id === own && count(own))
    return [
      {
        label: '',
        options: [{ value: '', label: t('common.register.allDepartments') }, ...mine.map(option)],
      },
      ...elsewhere.value.colleges
        .map((college) => ({
          label: localName(college),
          options: college.departments.filter((one) => count(one.id)).map(option),
        }))
        .filter((group) => group.options.length),
    ]
  })

  /* ---- In words ---------------------------------------------------------------------------------- */

  function choice(facet, value) {
    if (facet === 'level') return yearOf(value === 'none' ? null : value)
    if (facet === 'category') return t(`${COURSES}.categories.${value}`)
    return counted(`${KEY}.hours`, Number(value))
  }
  /** Beside its label a number says enough: "السنة: 1 2 3". */
  const facets = computed(() =>
    FACET_KEYS.map((key) => ({
      key,
      label: t(`${KEY}.add.facets.${key}`),
      chosen: shown[key],
      choices: choicesOf(key, rows.value, shown).map((one) => ({
        ...one,
        label: /^\d+$/.test(one.value) ? number(one.value) : choice(key, one.value),
      })),
    })).filter((facet) => facet.choices.length > 1 || facet.chosen),
  )
  const chips = computed(() =>
    FACET_KEYS.filter((key) => shown[key]).map((key) => ({ key, text: choice(key, shown[key]) })),
  )
  const sorts = computed(() =>
    SORTS.map((value) => ({ value, label: t(`${KEY}.add.sorts.${value}`) })),
  )

  /** Why a line cannot go to it; or whose it is, unless one department is asked for, its year, and its hours. */
  function noteOf({ course, credits, level, shut }) {
    const line = shut && tie && board.lineTo(course.id)
    const why = line && board.why(line)
    if (why) {
      const names = { from: board.nameOf(line.from), to: board.nameOf(line.to) }
      return t(`${KEY}.why.${why}`, names)
    }
    const theirs = course.external && !shown.department
    const hours = !theirs && credits !== '' && credits !== null
    return [
      theirs && localName(course.department),
      yearOf(level),
      hours && counted(`${KEY}.hours`, Number(credits)),
    ]
      .filter(Boolean)
      .join(' · ')
  }

  return {
    ...narrowing,
    visible,
    groups,
    places,
    facets,
    chips,
    sorts,
    noteOf,
    none,
    widen,

    /** To be chosen, or chosen; one that cannot be is opened. */
    markOf(row) {
      if (row.shut) return ''
      return isPut(row) ? 'in' : 'add'
    },
    press(row) {
      if (row.shut) board.look(row.id)
      else if (isPut(row)) board.takeBack(row.id)
      else board.bring(row.course)
    },
  }
}

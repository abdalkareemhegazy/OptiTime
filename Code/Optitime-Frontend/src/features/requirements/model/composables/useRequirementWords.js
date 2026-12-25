import { inject, provide } from 'vue'
import { useI18n } from 'vue-i18n'
import { relationOf } from '@/features/requirements/lib/mapData'
import { isolateCode } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.requirements'
const STAGES = Symbol.for('stages of study')

/** What a column of the map is on this page: a `year` (a department's map) or a `term` (a plan's). */
export const provideStages = (kind) => provide(STAGES, kind)

/** Requirements said in words: what a course is to another, and what it needs. */
export function useRequirementWords() {
  const { t, te } = useI18n()
  const counted = useCounted()

  const kind = inject(STAGES, 'year')

  const yearOf = (year) => (year === null ? t(`${KEY}.noYear`) : t(`${KEY}.year`, { n: year }))
  /** A column of the map: a year, or a term of a plan. */
  const stageOf = (stage) => {
    if (kind === 'year') return yearOf(stage)
    return stage === null ? t(`${KEY}.noTerm`) : t(`${KEY}.term`, { n: stage })
  }

  /** A word of the board, the one said of terms where a plan is drawn and it says other than of years. */
  const boardKey = (key) => {
    const term = `${KEY}.board.terms.${key}`
    return kind === 'term' && (te(term) || te(`${term}Many`)) ? term : `${KEY}.board.${key}`
  }

  /** What a course of a path is to the one it is the path of. */
  function relation(course, chosen) {
    const { key, grade, or } = relationOf(course, chosen)
    const others = (or ?? []).map((one) => one.name).join(t(`${KEY}.or`))
    if (grade) return t(`${KEY}.relations.${key}Grade`, { grade: isolateCode(grade) })
    if (others) return t(`${KEY}.relations.${key}Or`, { others })
    return t(`${KEY}.relations.${key}`)
  }

  /** One requirement: its course, or any one of several, each with the grade asked. */
  const requirement = (group) =>
    group
      .map(({ course, grade }) =>
        grade
          ? t(`${KEY}.atLeast`, { course: course.name, grade: isolateCode(grade) })
          : course.name,
      )
      .join(t(`${KEY}.or`))

  return { counted, kind, yearOf, stageOf, boardKey, relation, requirement }
}

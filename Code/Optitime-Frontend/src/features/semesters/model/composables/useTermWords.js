import { useI18n } from 'vue-i18n'
import { weeksBetween } from '@/features/semesters/lib/semesterCalendar'
import { fromYmd } from '@/lib/clock'
import { dateFormat, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'
import { SEMESTER_STATUSES } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.semestersManagement'
/** The periods sat while another phase waits: the way out of them leads back to it. */
const RETURNING = ['midterm', 'practical', 'makeup']

/** A term's values as the table, its cards and its details say them. */
export function useTermWords() {
  const { t, locale } = useI18n()
  const counted = useCounted()

  /**
   * «1 أيلول – 31 كانون الثاني»: days without the year their heading gives, one
   * day said once, and one month too: «5 – 15 كانون الأول».
   */
  const range = (from, to) => {
    if (!from || !to) return t(`${KEY}.undated`)
    const day = (ymd) => sayDate(ymd, locale.value, { weekday: false })
    if (from === to) return day(from)
    const first = fromYmd(from)
    const start =
      first && `${from}`.slice(0, 7) === `${to}`.slice(0, 7)
        ? dateFormat(locale.value, { day: 'numeric' }).format(first)
        : day(from)
    return t(`${KEY}.range`, { from: start, to: day(to) })
  }

  const teachingWeeks = (view) => weeksBetween(view.classesStart, view.classesEnd)

  /** A phase by its name; the exams phase by the period sat in it, when there is one. */
  const phaseName = (status, period = null) =>
    period ? localName(period, locale.value) : t(`${KEY}.phases.status.${status}`)

  return {
    t,
    locale,
    counted,
    range,
    teachingWeeks,
    /** What is not there yet, then how to add it, said to whoever may: «لا عطل بعد. أضف أولها…». */
    missing: (key, addKey) => [t(key), addKey && t(addKey)].filter(Boolean).join(' '),
    days: (view) => counted(`${KEY}.days`, view.days, { zero: true }),
    teaching: (view) => counted(`${KEY}.teachingWeeks`, teachingWeeks(view), { zero: true }),
    exams: (view) => counted(`${KEY}.examPeriods`, view.examPeriods.length, { zero: true }),
    /** When its finals are, or that it has none yet. */
    finals: (view) =>
      view.examsStart ? range(view.examsStart, view.examsEnd) : t(`${KEY}.noFinals`),
    phaseName,
    phase: (view) => phaseName(view.status, view.sitting),
    /** What has come due, the exam period named: begun, or over and the term to go back. */
    due: (view) => {
      if (!view.due) return ''
      const returning = view.status === 'exams' && RETURNING.includes(view.sitting?.type)
      const key = !returning ? view.due : view.due === 'grading' ? 'backToGrading' : 'backToStudy'
      const period = view.duePeriod ?? (returning ? view.sitting : null)
      return t(`${KEY}.card.due.${key}`, { period: period ? localName(period, locale.value) : '' })
    },
    step: (view) => t(`${KEY}.step`, { at: view.statusIndex + 1, of: SEMESTER_STATUSES.length }),
    offerings: (view) => counted(`${KEY}.offerings`, view.offerings, { zero: true }),
    lectures: (view) => counted(`${KEY}.lectures`, view.lectures, { zero: true }),
    /** Where it is against today: the days left, the days before it begins, or when it ended. */
    when: (view) => {
      if (view.phase === 'running')
        return counted(`${KEY}.daysLeft`, view.remaining, { zero: true })
      if (view.phase === 'upcoming') return t(`${KEY}.startsOn`, { day: sayDate(view.start) })
      if (view.phase === 'finished') return t(`${KEY}.endedOn`, { day: sayDate(view.end) })
      return t(`${KEY}.undated`)
    },
  }
}

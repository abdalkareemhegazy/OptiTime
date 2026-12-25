import { useI18n } from 'vue-i18n'
import { localName } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.plans.report'

/** What a plan's report finds, said in words: of a course, of a group, of the whole plan. */
export function usePlanReport() {
  const { t, locale } = useI18n()
  const counted = useCounted()
  const hours = (count) => counted('pages.plans.hours', count, { zero: true })
  const codes = (row) => (row.needs ?? []).map(isolateCode).join(t('pages.requirements.or'))

  /** One row of the report, in a sentence. */
  function say(row) {
    return t(`${KEY}.said.${row.code}`, {
      semester: row.semester,
      duration: row.duration,
      needs: codes(row),
      later: row.needs_semester,
      group: row.name_ar ? localName(row, locale.value) : '',
      min: hours(row.min ?? 0),
      available: hours(row.available ?? 0),
      total: hours(row.total ?? row.plan ?? 0),
      groups: hours(row.groups ?? 0),
      program: hours(row.program ?? 0),
    })
  }

  /** What a code of the report is, as a reason that holds the plan back. */
  const reason = (code) => t(`${KEY}.reasons.${code}`)

  return { say, reason }
}

import { computed, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { apiJson } from '@/api/client'
import { lackingOf } from '@/features/requirements/lib/drawing'
import { refusedOf } from '@/features/requirements/lib/drawingChanges'

const KEY = 'pages.requirements.board'
const BY_STATUS = { 403: 'forbidden', 422: 'wrong' }

/**
 * A drawing saved, all of it or nothing: what the server refuses is said of
 * the line or the course it is about. When the map was changed by somebody
 * else meanwhile, the drawing is done again over theirs.
 *
 * @param {{
 *   answer: import('vue').Ref<any>, first: import('vue').Ref<any>, drawing: import('vue').Ref<any>,
 *   choose: (key: string) => void, begin: (answer: any, drawings: any[]) => void,
 *   onSaved: (answer: any) => unknown, sheet: import('./departmentSheet').departmentSheet,
 * }} board
 */
export function useDrawingSave({ answer, first, drawing, choose, begin, onSaved, sheet }) {
  const { t } = useI18n()
  const byCode = { [sheet.changed]: 'changed', CUR_REQUIREMENT_LOOP: 'loop' }

  const saving = ref(false)
  const error = ref('')
  /** Somebody changed the map after it was opened. */
  const stale = ref(false)
  /** What was refused: a line's reason by its key, a new course's by its fields. */
  const refused = shallowRef({})

  /** The courses added that are not written whole, each with what it lacks. */
  const unfinished = computed(() => {
    const lacking = [...(drawing.value?.courses.values() ?? [])]
      .filter((course) => course.fresh)
      .map((course) => [course.id, lackingOf(drawing.value, course)])
      .filter(([, fields]) => Object.keys(fields).length)
    return Object.fromEntries(lacking)
  })

  function forget() {
    error.value = ''
    stale.value = false
    refused.value = {}
  }

  function tell(wrong, reason) {
    refused.value = wrong
    error.value = t(`${KEY}.errors.${reason}`)
    const [about] = Object.keys(wrong)
    if (about) choose(about)
  }

  /** The lines that tie the courses of a loop to one another. */
  function roundLines(courses) {
    const round = new Set(courses.map((course) => course.id))
    const lines = drawing.value.lines.filter((line) => round.has(line.from) && round.has(line.to))
    return Object.fromEntries(lines.map((line) => [line.key, 'loop']))
  }

  async function save() {
    if (saving.value) return
    forget()
    if (Object.keys(unfinished.value).length) {
      tell(unfinished.value, 'unfinished')
      return
    }
    saving.value = true
    const body = sheet.bodyOf(answer.value, first.value, drawing.value)
    try {
      const path = sheet.path(answer.value)
      const { data } = await apiJson(path, { method: 'PUT', json: body, skipLoading: true })
      await onSaved(data)
    } catch (problem) {
      const { code, errors, details } = problem?.data ?? {}
      stale.value = code === sheet.changed
      const other = problem?.status ? 'save' : 'network'
      tell(
        details?.courses ? roundLines(details.courses) : refusedOf(errors, body),
        byCode[code] ?? BY_STATUS[problem?.status] ?? other,
      )
    } finally {
      saving.value = false
    }
  }

  /** The map as it is now, with what was drawn over it. */
  async function renew() {
    saving.value = true
    try {
      const { data } = await apiJson(sheet.renewPath(answer.value))
      const fresh = sheet.begun(data)
      begin(data, [fresh, sheet.redrawnOver(fresh, first.value, drawing.value)])
    } catch {
      error.value = t(`${KEY}.errors.network`)
    } finally {
      saving.value = false
    }
  }

  return { saving, error, stale, refused, unfinished, forget, save, renew }
}

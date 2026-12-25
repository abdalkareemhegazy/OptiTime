import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { queryOf } from '@/api/queryOf'
import { useFresh } from '@/api/useFresh'
import { KINDS, LACKS, TESTS, mapOf } from '@/features/requirements/lib/mapData'
import { localName } from '@/lib/names'
import { answering } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const MAP = Symbol.for('requirements map')

/** The map the page made, for the parts of it. */
export const useRequirements = () => inject(MAP)

/**
 * Another page's courses on the same map and beside it: a study plan's. It
 * gives what the parts read (`map`, `matches`, `chosen`, `choose`, `close`,
 * `can`), and may say what a course lacks in its own words (`sayLack`).
 */
export const provideRequirements = (page) => provide(MAP, page)

/**
 * How the page opens, for its address: whose courses, what they are narrowed
 * to, as a map or a table, and the course whose path is shown.
 */
const START = { department: '', program: '', kind: '', lack: '', q: '', view: 'map', course: '' }
const LAYOUT = ['department', 'program', 'view', 'course']
/** A department or a programme that is gone, or no longer theirs. */
const NOT_THERE = [403, 404, 422]

/**
 * The requirements between the courses of a department, or of a programme's
 * study plan. Made once by the page, which hands it to its parts. Another
 * department's takes the place of this one's when it has come.
 */
export function useRequirementsMap() {
  const { locale } = useI18n()
  const auth = useAuthStore()
  const can = {
    create: computed(() => auth.hasPermission('courses.create')),
    update: computed(() => auth.hasPermission('courses.update')),
  }

  const narrowing = useNarrowing(START, LAYOUT)
  const { shown, narrowed } = narrowing

  const reading = useFresh(
    () => {
      const { program: program_id, department: department_id } = shown
      return `/admin/prerequisites/graph${queryOf(program_id ? { program_id } : { department_id })}`
    },
    { hold: true },
  )
  const { data } = reading
  watch(reading.error, (problem) => {
    if (!NOT_THERE.includes(problem?.status)) return
    if (shown.program) shown.program = ''
    else shown.department = ''
  })

  /* ---- Whose courses --------------------------------------------------------------------- */

  const departmentId = computed(() => shown.department || data.value?.department_id || '')
  const colleges = computed(() =>
    (data.value?.places ?? []).map((college) => {
      const departments = college.departments.map((one) => ({
        id: one.id,
        name: localName(one, locale.value),
        count: one.courses_count,
      }))
      return {
        id: college.id,
        name: localName(college, locale.value),
        color: college.color,
        count: departments.reduce((sum, one) => sum + one.count, 0),
        departments,
      }
    }),
  )
  const college = computed(() =>
    colleges.value.find((one) => one.departments.some(({ id }) => id === departmentId.value)),
  )
  const department = computed(() =>
    college.value?.departments.find(({ id }) => id === departmentId.value),
  )
  const programs = computed(() =>
    (data.value?.programs ?? []).map((one) => ({ id: one.id, name: localName(one, locale.value) })),
  )
  const plan = computed(() => data.value?.plan ?? null)

  function pickDepartment(id) {
    if (id === departmentId.value) return
    narrowing.clear()
    Object.assign(shown, { department: id, program: '', course: '' })
  }
  const pickCollege = (id) =>
    pickDepartment(colleges.value.find((one) => one.id === id).departments[0].id)

  /* ---- The courses ------------------------------------------------------------------------ */

  const map = computed(() => data.value && mapOf(data.value, locale.value))
  const own = computed(() => map.value?.own ?? [])
  const visible = computed(() => answering(own.value, shown, TESTS))
  /** What is narrowed to, for the map to keep its other courses in the background. */
  const matches = computed(() =>
    narrowed.value ? new Set(visible.value.map((course) => course.id)) : null,
  )
  /** How many of each figure, and of each thing to put right. */
  const counts = (key, values) =>
    values.map((value) => ({
      key: value,
      count: own.value.filter((course) => TESTS[key](course, value)).length,
    }))
  const kinds = computed(() => counts('kind', KINDS))
  const lacks = computed(() => counts('lack', LACKS).filter(({ count }) => count))

  /* ---- The course whose path is shown ------------------------------------------------------- */

  const chosen = computed(() => map.value?.byId.get(shown.course) ?? null)
  const choose = (id) => narrowing.pick('course', id)
  const close = () => (shown.course = '')
  watch(map, (made) => {
    if (made && shown.course && !made.byId.has(shown.course)) shown.course = ''
  })

  const requirements = {
    ...narrowing,
    ...reading,
    can,
    colleges,
    college,
    department,
    departmentId,
    programs,
    plan,
    pickCollege,
    pickDepartment,
    map,
    own,
    visible,
    matches,
    kinds,
    lacks,
    chosen,
    choose,
    close,
  }
  provide(MAP, requirements)
  return requirements
}

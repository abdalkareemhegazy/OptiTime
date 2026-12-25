import { storeToRefs } from 'pinia'
import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { START, chosen, grouped } from '@/features/plans/lib/planRegister'
import { REASONS, STATES, registerOf } from '@/features/plans/lib/planView'
import { usePlansStore } from '@/features/plans/model/stores/plans.store'
import { localName } from '@/lib/names'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('plans register')

/** The register the page made, for the parts of it. */
export const usePlans = () => inject(REGISTER)

/**
 * The plans' register: every programme with its plans, what is asked of them,
 * and the figures of that. Made once by the page, which hands it to its
 * parts.
 */
export function usePlansRegister() {
  const store = usePlansStore()
  const auth = useAuthStore()
  const { locale } = useI18n()
  const { faculties } = storeToRefs(store)
  // Plans are drawn and approved on their own pages, and students come and go.
  store.refresh()

  const can = { create: computed(() => auth.hasPermission('study_plans.create')) }

  const made = computed(() =>
    registerOf(
      { faculties: faculties.value, programs: store.programs, plans: store.plans },
      locale.value,
    ),
  )
  const programs = computed(() => made.value.programs)
  const views = computed(() => made.value.plans)

  const narrowing = useNarrowing(START, [])
  const { shown, asking, asked, narrowed, clear } = narrowing
  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() => grouped(visible.value, programs.value, shown))

  /** A reason of drafts is of drafts; another state has none. */
  function pick(key, value) {
    narrowing.pick(key, value)
    const ofDrafts = ['ready', 'lacking'].includes(shown.reason)
    if (key === 'state' && ofDrafts && shown.state !== 'draft') shown.reason = ''
    if (key === 'reason' && shown.reason) shown.state = ofDrafts ? 'draft' : ''
  }

  /** A college shows all its departments; another college none of this one's. */
  function pickCollege(id) {
    if (id === shown.college) return
    Object.assign(shown, { college: id, department: '' })
  }

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['college', () => faculties.value.some((one) => one.id === shown.college)],
      ['department', () => programs.value.some((one) => one.departmentId === shown.department)],
      ['state', () => STATES.includes(shown.state)],
      ['reason', () => REASONS.includes(shown.reason)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) => keys.forEach((key) => (shown[key] = '')))

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const states = computed(() => {
    const count = tally(chosen(views.value, shown, ['state', 'reason']), (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const here = chosen(views.value, shown, ['state', 'reason'])
    const uncovered = programs.value.filter(
      (one) => one.uncovered && (!shown.college || one.facultyId === shown.college),
    )
    return REASONS.map((key) => ({
      key,
      count: key === 'uncovered' ? uncovered.length : here.filter((view) => view[key]).length,
    })).filter(({ key, count }) => count || shown.reason === key)
  })
  const colleges = computed(() => {
    const among = chosen(views.value, shown, ['college', 'department'])
    const count = tally(among, (view) => view.facultyId)
    const inDepartment = tally(among, (view) => view.departmentId)
    return {
      total: among.length,
      list: faculties.value
        .filter((faculty) => programs.value.some((one) => one.facultyId === faculty.id))
        .map((faculty) => ({
          id: faculty.id,
          name: localName(faculty, locale.value),
          color: faculty.color,
          count: count(faculty.id),
          departments: faculty.departments
            .filter((department) =>
              programs.value.some((one) => one.departmentId === department.id),
            )
            .map((department) => ({
              id: department.id,
              name: localName(department, locale.value),
              count: inDepartment(department.id),
            })),
        })),
    }
  })
  const college = computed(() => colleges.value.list.find((one) => one.id === shown.college))

  const register = {
    store,
    can,
    programs,
    views,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    pickCollege,
    visible,
    groups,
    states,
    reasons,
    colleges,
    college,
  }
  provide(REGISTER, register)
  return register
}

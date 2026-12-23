import { storeToRefs } from 'pinia'
import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  SIDES,
  START,
  branchesOf,
  chosen,
  grouped,
  keyOf,
} from '@/features/organization/lib/structureRegister'
import { LACKS, STATES, viewsOf } from '@/features/organization/lib/structureView'
import { useStructureStore } from '@/features/organization/model/stores/structure.store'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('structure register')

/** The register the page made, for the parts of it. */
export const useStructure = () => inject(REGISTER)

/** What the person may do, by kind: see, make, change, close, delete, name the leader. */
function permissions(auth) {
  const may = (code) => computed(() => auth.hasPermission(code))
  const of = (prefix) =>
    Object.fromEntries(
      ['view', 'create', 'update', 'delete', 'appoint'].map((verb) => [
        verb,
        may(`${prefix}.${verb}`),
      ]),
    )
  return {
    faculty: of('faculties'),
    department: of('departments'),
    unit: of('administrative_units'),
    // Moving people in and out of an office moves their accounts too.
    staff: computed(
      () => auth.hasPermission('administrative_units.update') && auth.hasPermission('users.update'),
    ),
    roles: may('roles.view'),
  }
}

/**
 * The structure's register: the faculties with their departments and the
 * administrative units, as they stand, what is asked of them, and the
 * figures of that. Made once by the page, which hands it to its parts.
 */
export function useStructureRegister() {
  const store = useStructureStore()
  const auth = useAuthStore()
  const { locale } = useI18n()
  const { faculties, units, buildings, duties } = storeToRefs(store)
  // Leaders are named and people move elsewhere too.
  store.refresh()

  const can = permissions(auth)
  const sides = computed(() =>
    SIDES.filter((side) =>
      side === 'units' ? can.unit.view.value : can.faculty.view.value || can.department.view.value,
    ),
  )
  const views = computed(() =>
    viewsOf({ faculties: faculties.value, units: units.value }, locale.value),
  )

  /* ---- What is asked of it ---------------------------------------------------------------- */

  const narrowing = useNarrowing(START, ['side', 'open', 'view'])
  const { shown, asking, asked, narrowed, clear, toggle } = narrowing
  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() => grouped(visible.value))
  const openView = computed(() => views.value.find((view) => keyOf(view) === shown.open) ?? null)

  /** A reason is of the rows that lack something; another state has none. */
  function pick(key, value) {
    narrowing.pick(key, value)
    if (key === 'state' && shown.state !== 'lacking') shown.reason = ''
    if (key === 'reason' && shown.reason && shown.state !== 'lacking') shown.state = ''
  }

  /** The other side keeps nothing of this one's narrowing. */
  function turnTo(side) {
    if (side === shown.side) return
    clear()
    shown.side = side
  }

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['side', () => sides.value.includes(shown.side)],
      ['branch', () => views.value.some((view) => view.branch === shown.branch)],
      ['state', () => STATES.includes(shown.state)],
      ['reason', () => LACKS.includes(shown.reason)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) =>
    keys.forEach((key) => (shown[key] = key === 'side' ? (sides.value[0] ?? START.side) : '')),
  )

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const here = computed(() => chosen(views.value, shown, ['state', 'reason']))
  const states = computed(() => {
    const count = tally(here.value, (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const count = tally(here.value, (view) => view.lacks)
    return LACKS.map((key) => ({ key, count: count(key) })).filter(
      ({ key, count: some }) => some || shown.reason === key,
    )
  })
  const tabs = computed(() =>
    sides.value.map((side) => ({
      id: side,
      count: views.value.filter((view) => view.side === side).length,
    })),
  )
  const branches = computed(() => branchesOf(views.value, shown))

  const register = {
    store,
    can,
    faculties,
    units,
    buildings,
    duties,
    views,
    sides,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    toggle,
    turnTo,
    visible,
    groups,
    openView,
    states,
    reasons,
    tabs,
    branches,
  }
  provide(REGISTER, register)
  return register
}

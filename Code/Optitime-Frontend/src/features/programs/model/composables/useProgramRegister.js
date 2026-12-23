import { storeToRefs } from 'pinia'
import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  NO_PROGRAM,
  START,
  bareDepartments,
  chosen,
  degreesIn,
  grouped,
} from '@/features/programs/lib/programRegister'
import { LACKS, STATES, viewOf } from '@/features/programs/lib/programView'
import { useProgramsStore } from '@/features/programs/model/stores/programs.store'
import { localName } from '@/lib/names'
import { tally } from '@/lib/narrowing'
import { placesOf } from '@/lib/places'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('programme register')

/** The register the page made, for the parts of it. */
export const usePrograms = () => inject(REGISTER)

/**
 * The programmes' register: every programme as it stands, what is asked of
 * it, and the figures of that. Made once by the page, which hands it to its
 * parts.
 */
export function useProgramRegister() {
  const store = useProgramsStore()
  const auth = useAuthStore()
  const { locale } = useI18n()
  const { programs, faculties, schemes } = storeToRefs(store)
  // Students join and leave programmes elsewhere.
  store.refresh()

  const can = {
    create: computed(() => auth.hasPermission('programs.create')),
    update: computed(() => auth.hasPermission('programs.update')),
    delete: computed(() => auth.hasPermission('programs.delete')),
    plans: computed(() => auth.hasPermission('study_plans.view')),
    places: computed(() => auth.hasPermission('faculties.view')),
  }

  const views = computed(() => {
    const world = {
      locale: locale.value,
      places: placesOf(faculties.value, locale.value),
      schemes: schemes.value,
    }
    return programs.value.map((row) => viewOf(row, world))
  })
  const bare = computed(() => bareDepartments(views.value, faculties.value))

  /* ---- What is asked of it ---------------------------------------------------------------- */

  const narrowing = useNarrowing(START)
  const { shown, asking, asked, narrowed, clear, toggle } = narrowing
  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() =>
    grouped(visible.value, bare.value, faculties.value, shown, locale.value),
  )

  /** A reason is of the programmes that lack something; another state has none. */
  function pick(key, value) {
    narrowing.pick(key, value)
    if (key === 'state' && shown.state !== 'lacking') shown.reason = ''
    if (key === 'reason' && shown.reason && shown.state !== 'lacking') shown.state = ''
  }

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['college', () => faculties.value.some((faculty) => faculty.id === shown.college)],
      ['state', () => STATES.includes(shown.state)],
      ['reason', () => [...LACKS, NO_PROGRAM].includes(shown.reason)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) => keys.forEach((key) => (shown[key] = '')))

  const openView = computed(() => views.value.find((view) => view.id === shown.open) ?? null)

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const here = computed(() => chosen(views.value, shown, ['state', 'reason']))
  const states = computed(() => {
    const count = tally(here.value, (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const count = tally(here.value, (view) => view.lacks)
    const bareHere = bare.value.filter(
      (department) => !shown.college || department.facultyId === shown.college,
    )
    return [
      ...LACKS.map((key) => ({ key, count: count(key) })),
      { key: NO_PROGRAM, count: bareHere.length },
    ].filter(({ key, count: some }) => some || shown.reason === key)
  })
  const colleges = computed(() => {
    const among = chosen(views.value, shown, ['college'])
    const count = tally(among, (view) => view.facultyId)
    return {
      total: among.length,
      list: faculties.value.map((faculty) => ({
        id: faculty.id,
        name: localName(faculty, locale.value),
        color: faculty.color,
        count: count(faculty.id),
      })),
    }
  })
  const degrees = computed(() => degreesIn(views.value, shown))

  const register = {
    store,
    can,
    programs,
    faculties,
    schemes,
    views,
    bare,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    toggle,
    visible,
    groups,
    openView,
    states,
    reasons,
    colleges,
    degrees,
  }
  provide(REGISTER, register)
  return register
}

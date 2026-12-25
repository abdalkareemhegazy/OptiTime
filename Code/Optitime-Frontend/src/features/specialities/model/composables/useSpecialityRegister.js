import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  START,
  STATES,
  choicesOf,
  chosen,
  grouped,
  specialityOf,
} from '@/features/specialities/lib/specialityView'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { localName } from '@/lib/names'
import { tally } from '@/lib/narrowing'
import { placesOf } from '@/lib/places'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('specialities register')

/** The register the page made, for the parts of it. */
export const useSpecialities = () => inject(REGISTER)

/**
 * The specialities' register: each as it stands, the figures of that, and
 * what it is narrowed by. Made once by the page, which hands it to its parts.
 * A speciality is the whole university's, so changing one asks for the right
 * everywhere; seeing its teachers, for the teachers' page.
 */
export function useSpecialityRegister() {
  const store = useSpecialitiesStore()
  const auth = useAuthStore()
  const { t, locale } = useI18n()
  // Teachers are filed and moved on other pages.
  store.refresh()

  const can = {
    create: computed(() => auth.holdsEverywhere('specializations.create')),
    update: computed(() => auth.holdsEverywhere('specializations.update')),
    delete: computed(() => auth.holdsEverywhere('specializations.delete')),
    teachers: computed(() => auth.hasAnyPermission(['users.view', 'instructors.view'])),
  }

  const views = computed(() => {
    const world = { locale: locale.value, places: placesOf(store.faculties, locale.value) }
    return store.specialities.map((row) => specialityOf(row, world))
  })

  const narrowing = useNarrowing(START)
  const { shown, asking, narrowed, clear, pick, toggle } = narrowing
  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() => grouped(visible.value, locale.value))

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['state', () => STATES.includes(shown.state)],
      ['college', () => store.faculties.some((one) => one.id === shown.college)],
      ['open', () => views.value.some((view) => view.id === shown.open)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) => keys.forEach((key) => (shown[key] = '')))

  const openView = computed(() => views.value.find((view) => view.id === shown.open) ?? null)

  /** Each state with how many choosing it would show. */
  const states = computed(() => {
    const count = tally(chosen(views.value, shown, ['state']), (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })

  /** The colleges its teachers are in, each with how many specialities choosing it would show. */
  const facets = computed(() => [
    {
      key: 'college',
      label: t('pages.specialities.college'),
      chosen: shown.college,
      choices: choicesOf(
        'college',
        store.faculties.map((one) => one.id),
        views.value,
        shown,
      )
        .filter((one) => one.count || one.value === shown.college)
        .map((one) => ({
          ...one,
          label: localName(
            store.faculties.find((item) => item.id === one.value),
            locale.value,
          ),
        })),
    },
  ])

  const register = {
    store,
    can,
    views,
    shown,
    asking,
    /** Another one when the rows are, not when one of them opens: back to the first page. */
    asked: narrowing.asked,
    narrowed,
    clear,
    pick,
    toggle,
    visible,
    groups,
    openView,
    states,
    facets,
  }
  provide(REGISTER, register)
  return register
}

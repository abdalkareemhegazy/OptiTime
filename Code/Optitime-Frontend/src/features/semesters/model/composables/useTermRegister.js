import { computed, inject, provide, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  START,
  STATES,
  chosen,
  grouped,
  phaseChoices,
  termOf,
} from '@/features/semesters/lib/termView'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { toYmd } from '@/lib/clock'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('terms register')

/** The register the page made, for the parts of it. */
export const useTerms = () => inject(REGISTER)

/**
 * The years and terms' register: each term as it stands, under its year; the
 * figures of that; what it is narrowed by; and the term or year open beside
 * it. Made once by the page, which hands it to its parts. The calendar is the
 * whole university's, so what one may do is one's role's, not a place's.
 */
export function useTermRegister() {
  const store = useSemestersStore()
  const auth = useAuthStore()
  const { t, locale } = useI18n()
  store.refresh()

  const holds = (code) => computed(() => auth.hasPermission(code))
  const holdsAny = (codes) => computed(() => auth.hasAnyPermission(codes))
  const can = {
    create: holds('semesters.create'),
    update: holds('semesters.update'),
    delete: holds('semesters.delete'),
    transition: holds('semesters.transition'),
    viewYears: holds('academic_years.view'),
    createYear: holds('academic_years.create'),
    updateYear: holds('academic_years.update'),
    deleteYear: holds('academic_years.delete'),
    editWindows: holdsAny([
      'semester_windows.create',
      'semester_windows.update',
      'semester_windows.delete',
    ]),
    editPriority: holds('priority_groups.update'),
    editHolidays: holdsAny(['holidays.create', 'holidays.update', 'holidays.delete']),
  }

  const today = ref(toYmd())
  const views = computed(() => {
    const codeById = new Map(store.semesters.map((row) => [row.id, row.code]))
    return store.semesters.map((row) =>
      termOf(row, { today: today.value, codeById, locale: locale.value }),
    )
  })

  const narrowing = useNarrowing(START, ['open', 'year'])
  const { shown, asking, narrowed, clear, pick } = narrowing
  /** Another one when the rows are, not when a term or a year opens. */
  const asked = computed(() => JSON.stringify(asking.map((key) => shown[key])))

  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() =>
    grouped(visible.value, store.years, store.holidays, { narrowed: narrowed.value }),
  )

  const openView = computed(() => views.value.find((view) => view.id === shown.open) ?? null)
  const openYear = computed(() => store.years.find((year) => year.id === shown.year) ?? null)
  /** The current term, which every other screen works inside. */
  const current = computed(() => views.value.find((view) => view.isCurrent) ?? null)

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['state', () => STATES.includes(shown.state)],
      ['phase', () => phaseChoices(views.value, shown).some((one) => one.value === shown.phase)],
      ['open', () => Boolean(openView.value)],
      ['year', () => Boolean(openYear.value)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) => keys.forEach((key) => (shown[key] = '')))

  /** A term beside the table; pressed again, shut. One thing opens beside it at a time. */
  function openTerm(id) {
    shown.year = ''
    pick('open', id)
  }

  /** The tab a year opens on: asked anew each time, so asking for the same tab twice still turns to it. */
  const yearTab = shallowRef({ tab: 'year' })

  /** A year beside the table; pressed again, shut. Asked for one of its tabs, it opens there. */
  function showYear(id, tab = '') {
    shown.open = ''
    yearTab.value = { tab: tab || 'year' }
    if (tab) shown.year = id
    else pick('year', id)
  }

  /** Each state with how many choosing it would show. */
  const states = computed(() => {
    const count = tally(chosen(views.value, shown, ['state']), (view) => view.phase)
    return STATES.map((key) => ({ key, count: count(key) }))
  })

  const facets = computed(() => [
    {
      key: 'phase',
      label: t('pages.semestersManagement.facts.phase'),
      chosen: shown.phase,
      choices: phaseChoices(views.value, shown)
        .filter((one) => one.count || one.value === shown.phase)
        .map((one) => ({
          ...one,
          label: t(`pages.semestersManagement.phases.status.${one.value}`),
        })),
    },
  ])

  const register = {
    store,
    can,
    today,
    views,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    visible,
    groups,
    openView,
    openYear,
    current,
    openTerm,
    showYear,
    yearTab,
    states,
    facets,
  }
  provide(REGISTER, register)
  return register
}

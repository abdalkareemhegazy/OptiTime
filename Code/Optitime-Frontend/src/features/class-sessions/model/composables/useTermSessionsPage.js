import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { queryOf } from '@/api/queryOf'
import { useReading } from '@/api/useFresh'
import { classSessionsService } from '@/features/class-sessions/api/classSessions.service'
import { describeApiError } from '@/lib/apiErrors'
import { addDays } from '@/lib/clock'

const KEY = 'pages.termSessions'

/** What the list can be narrowed to. */
export const STATUS_FILTERS = ['all', 'cancelled', 'rescheduled', 'makeup', 'moved']

/** How often the page asks again while the term is being laid. */
const POLL_MS = 15000
const POLL_TIMES = 24

const isDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(`${value || ''}`)

/**
 * The term lived through, date by date (Phase 6, step 9): the term's figures
 * and its days, a week at a time, the sittings of the chosen date, and laying
 * the term again (one sitting's panel is useSittingPanel). The page follows
 * the term while it is being laid.
 */
export function useTermSessionsPage() {
  const { t } = useI18n()
  const toast = useToast()
  const route = useRoute()
  const router = useRouter()

  /** The term asked for; empty is the one the server opens on. */
  const asked = ref(`${route.query.term || ''}`)
  const filters = reactive({
    term: computed({
      get: () => asked.value || overview.value?.term?.id || '',
      set: (id) => (asked.value = id),
    }),
    unit: '',
    room: '',
    teacher: '',
    status: 'all',
  })
  const date = ref(isDate(route.query.date) ? `${route.query.date}` : '')
  const building = ref(false)

  /** What both readings share: the term and the narrowing chosen. */
  const scope = computed(() => ({
    semester_id: asked.value,
    room_id: filters.room,
    instructor_id: filters.teacher,
    faculty_id: filters.unit.startsWith('f:') ? filters.unit.slice(2) : '',
    department_id: filters.unit.startsWith('d:') ? filters.unit.slice(2) : '',
  }))
  const {
    data: overview,
    loading,
    failed,
    error,
    reload: readOverview,
  } = useReading((get) => classSessionsService.overview(scope.value, get), {
    of: () => queryOf(scope.value),
    hold: true,
  })
  const loadError = computed(() =>
    failed.value ? describeApiError(error.value, { fallbackKey: `${KEY}.errors.load` }) : '',
  )

  const term = computed(() => overview.value?.term ?? null)
  const days = computed(() => overview.value?.days ?? [])
  const dayByDate = computed(() => new Map(days.value.map((item) => [item.date, item])))

  /** The term is being laid: never laid yet, or marked since its last laying. */
  const pending = computed(() => {
    const data = overview.value
    if (!data?.inForce) return false
    return !data.build?.built_at || Boolean(data.build?.stale_from)
  })

  /** The seven days of the chosen date's teaching week. */
  const week = computed(() => {
    const chosen = dayByDate.value.get(date.value)
    if (!chosen) return []
    return days.value.filter((item) => item.week_no === chosen.week_no)
  })
  const weekNo = computed(() => dayByDate.value.get(date.value)?.week_no ?? null)
  const firstDay = computed(() => days.value[0]?.date ?? '')
  const lastDay = computed(() => days.value.at(-1)?.date ?? '')

  /** The date a term opens on: today inside its weeks, else its nearest end. */
  function startingDate(data) {
    const all = data?.days ?? []
    if (!all.length) return ''
    if (all.some((item) => item.date === date.value)) return date.value
    const today = data.today
    if (all.some((item) => item.date === today)) return today
    return today < all[0].date ? all[0].date : all.at(-1).date
  }

  watch(overview, (data) => (date.value = startingDate(data)), { immediate: true })

  /* ---- The sittings of the chosen date ----------------------------------------------------- */

  const askedDay = computed(() => ({
    ...scope.value,
    semester_id: filters.term,
    date: date.value,
    status: filters.status === 'all' ? '' : filters.status,
  }))
  const {
    data: dayData,
    loading: dayLoading,
    turning: dayTurning,
    failed: dayFailed,
    error: dayError,
    reload: readDay,
  } = useReading((get) => classSessionsService.day(askedDay.value, get), {
    of: () => (overview.value?.inForce && date.value ? queryOf(askedDay.value) : null),
    hold: true,
  })
  const day = reactive({
    data: dayData,
    loading: computed(() => dayLoading.value || dayTurning.value),
    error: computed(() =>
      dayFailed.value ? describeApiError(dayError.value, { fallbackKey: `${KEY}.errors.day` }) : '',
    ),
  })

  /* ---- The term while it is being laid ----------------------------------------------------- */

  let pollTimer = 0
  let polls = 0
  // It is asked again now and then, and the day once the term has been laid.
  watch(
    [overview, pending],
    ([, now], [, before]) => {
      window.clearTimeout(pollTimer)
      if (now && polls < POLL_TIMES) {
        pollTimer = window.setTimeout(() => {
          polls += 1
          readOverview()
        }, POLL_MS)
      }
      if (before && !now) readDay()
    },
    { immediate: true },
  )
  onBeforeUnmount(() => window.clearTimeout(pollTimer))

  /** Both again, after a change. */
  const reload = () => Promise.all([readOverview(), readDay()])

  function pickDate(value) {
    if (dayByDate.value.has(value)) date.value = value
  }

  /** The same weekday a week before or after, kept inside the term. */
  function stepWeek(direction) {
    if (!date.value) return
    let next = addDays(date.value, direction * 7)
    if (next < firstDay.value) next = firstDay.value
    if (next > lastDay.value) next = lastDay.value
    pickDate(next)
  }

  function goToday() {
    const today = overview.value?.today
    if (today && dayByDate.value.has(today)) date.value = today
  }

  async function buildNow() {
    const id = term.value?.id
    if (!id || building.value) return
    building.value = true
    try {
      const done = await classSessionsService.build(id)
      toast.success(t(`${KEY}.build.done`, { count: done?.counts?.total ?? 0 }))
      polls = 0
      await reload()
    } catch (error) {
      toast.error(describeApiError(error, { fallbackKey: `${KEY}.errors.build` }))
    } finally {
      building.value = false
    }
  }

  // The date and the term stay in the address, to come back to or to send.
  watch([date, () => filters.term], ([value, termId]) => {
    const query = { ...route.query }
    if (value) query.date = value
    else delete query.date
    if (termId) query.term = termId
    else delete query.term
    if (query.date !== route.query.date || query.term !== route.query.term)
      router.replace({ query })
  })

  watch(asked, () => {
    Object.assign(filters, { unit: '', room: '', teacher: '' })
    polls = 0
  })

  return {
    KEY,
    overview,
    loading,
    loadError,
    term,
    filters,
    date,
    day,
    days,
    dayByDate,
    week,
    weekNo,
    firstDay,
    lastDay,
    building,
    reload,
    readDay,
    pickDate,
    stepWeek,
    goToday,
    buildNow,
  }
}

import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { describeApiError } from '@/lib/apiErrors'
import { usePagination } from '@/lib/usePagination'
import { emergencyService } from '@/features/emergency/api/emergency.service'
import {
  KEY,
  OUTCOMES,
  defaultChoice,
  deserializeChoice,
  moveOf,
  needsAttention,
  outcomeOf,
  placeOf,
  serializeChoice,
} from '@/features/emergency/lib/emergency'
import { localName } from '@/lib/names'
import { addDays, toMinutes, toYmd } from '@/lib/clock'

function freshScope() {
  const today = toYmd()
  return {
    type: 'building',
    buildingId: '',
    roomIds: [],
    from: today,
    to: addDays(today, 1),
    allDay: true,
    fromTime: '08:00',
    toTime: '12:00',
    name: '',
    reason: '',
  }
}

/**
 * The emergency mode's page (Phase 6, step 9, part 4).
 *
 * Closure plans in three steps: what closes (a building, or rooms chosen
 * anywhere) and when (between two dates, all day or for some hours); the
 * lectures affected reviewed in a table grouped by day (or a day's
 * timeline), each with the place proposed for it, filtered, sorted, decided
 * one by one in a side panel or many at once; applied once with a reason.
 * Plans are kept as drafts to come back to, and an applied plan reads as its
 * record. `?plan=` opens one.
 */
export function useEmergencyPage() {
  const { t, locale } = useI18n()
  const toast = useToast()
  const route = useRoute()
  const router = useRouter()

  /* ---- What can close, and the plans ---------------------------------------------------------- */

  const {
    data: places,
    failed: placesFailed,
    error: placesProblem,
    onceShown: oncePlaces,
  } = useReading((get) => emergencyService.places(get))
  const campuses = computed(() => places.value ?? [])
  const placesError = computed(() =>
    placesFailed.value ? describeApiError(placesProblem.value) : '',
  )
  const {
    data: kept,
    loading: plansLoading,
    reload: loadPlans,
  } = useReading((get) => emergencyService.plans(get))
  const plans = computed(() => kept.value ?? [])
  const plansDrawer = ref(false)

  const buildings = computed(() =>
    campuses.value.flatMap((campus) =>
      campus.buildings.map((building) => ({ ...building, campus })),
    ),
  )
  const roomById = computed(() => {
    const out = {}
    for (const building of buildings.value) {
      for (const room of building.rooms) out[room.id] = { ...room, building }
    }
    return out
  })

  /** The plans at a glance: drafts waiting, plans applied, and what those moved or called off. */
  const plansStats = computed(() => {
    const out = { drafts: 0, applied: 0, moved: 0, calledOff: 0 }
    for (const plan of plans.value) {
      if (plan.status === 'draft') out.drafts++
      if (plan.status !== 'applied') continue
      out.applied++
      const counts = plan.summary?.counts ?? {}
      out.moved += (counts.room || 0) + (counts.move || 0)
      out.calledOff += counts.call_off || 0
    }
    return out
  })

  /* ---- The plan being worked on ----------------------------------------------------------------- */

  const scope = reactive(freshScope())
  /** The plan open: none (a new one), a draft, or one applied. */
  const current = reactive({
    id: '',
    status: 'new',
    opening: false,
    saving: false,
    removing: false,
  })
  const closure = reactive({ loading: false, error: '', data: null, stale: false })
  /** The decision for each lecture: `p0`…`p2` (a place), `call_off` or `skip`. */
  const choices = reactive({})
  /** An applied plan's record: its counts and every lecture as it stood and where it went. */
  const applied = ref(null)
  const applying = ref(false)
  /** The plan as the server last sent it (its building and rooms by name, who applied it). */
  const planInfo = ref(null)

  const readOnly = computed(() => current.status === 'applied')

  /*
   * The form for what closes stays open until a plan is prepared; then a
   * summary stands in its place so the lectures sit right below, and "edit"
   * opens the form again ("cancel" puts the scope back as it was).
   */
  const editing = ref(false)
  let scopeBefore = null
  const scopeOpen = computed(
    () => !readOnly.value && !applied.value && (!closure.data || editing.value),
  )
  function editScope() {
    scopeBefore = { ...scope, roomIds: [...scope.roomIds] }
    editing.value = true
  }
  function closeScope() {
    if (scopeBefore)
      Object.assign(scope, { ...scopeBefore, name: scope.name, reason: scope.reason })
    scopeBefore = null
    editing.value = false
  }
  function stopEditing() {
    scopeBefore = null
    editing.value = false
  }

  /** Today, tomorrow, or the coming seven days, in one click. */
  function setDays(kind) {
    const today = toYmd()
    if (kind === 'today') Object.assign(scope, { from: today, to: today })
    else if (kind === 'tomorrow')
      Object.assign(scope, { from: addDays(today, 1), to: addDays(today, 1) })
    else if (kind === 'week') Object.assign(scope, { from: today, to: addDays(today, 6) })
  }
  const daysPreset = computed(() => {
    const today = toYmd()
    if (scope.from === today && scope.to === today) return 'today'
    if (scope.from === addDays(today, 1) && scope.to === addDays(today, 1)) return 'tomorrow'
    if (scope.from === today && scope.to === addDays(today, 6)) return 'week'
    return ''
  })

  const scopeReady = computed(
    () =>
      Boolean(scope.from && scope.to) &&
      scope.to >= scope.from &&
      (scope.type === 'building' ? Boolean(scope.buildingId) : scope.roomIds.length > 0) &&
      (scope.allDay || (scope.fromTime && scope.toTime && scope.toTime > scope.fromTime)),
  )
  /** The building a plan closes, from the places or (when no longer in service) the plan itself. */
  const scopeBuilding = computed(() => {
    if (scope.type !== 'building') return null
    const known = buildings.value.find((building) => building.id === scope.buildingId)
    if (known) return known
    return planInfo.value?.building?.id === scope.buildingId ? planInfo.value.building : null
  })
  /** The rooms a plan closes, named. */
  const scopeRooms = computed(() => {
    if (scope.type === 'building') return scopeBuilding.value?.rooms ?? []
    const named = Object.fromEntries((planInfo.value?.rooms ?? []).map((room) => [room.id, room]))
    return scope.roomIds.map((id) => roomById.value[id] ?? named[id]).filter(Boolean)
  })

  function resetChoices(rows, kept = null) {
    for (const key of Object.keys(choices)) delete choices[key]
    for (const row of rows)
      choices[row.sitting.id] = kept
        ? deserializeChoice(row, kept[row.sitting.id])
        : defaultChoice(row)
  }

  /** A fresh look at a plan: every day, no filters, nothing selected, the side panel shut. */
  function resetView() {
    day.value = ''
    Object.assign(filters, { search: '', outcome: 'all', room: '', department: '' })
    selected.clear()
    panel.open = false
  }

  function newPlan() {
    Object.assign(scope, freshScope())
    if (buildings.value.length) scope.buildingId = buildings.value[0].id
    Object.assign(current, { id: '', status: 'new' })
    Object.assign(closure, { loading: false, error: '', data: null, stale: false })
    resetChoices([])
    applied.value = null
    planInfo.value = null
    plansDrawer.value = false
    stopEditing()
    resetView()
    router.replace({ query: { ...route.query, plan: undefined } }).catch(() => {})
  }

  /** What the closure would do, read as the timetable stands; decisions already taken kept where they still fit. */
  async function prepare() {
    if (!scopeReady.value || closure.loading) return
    const kept = closure.data
      ? Object.fromEntries(
          (closure.data.plan ?? []).map((row) => [
            row.sitting.id,
            serializeChoice(row, choices[row.sitting.id]),
          ]),
        )
      : null
    closure.loading = true
    closure.error = ''
    try {
      closure.data = await emergencyService.preview(scope)
      closure.stale = false
      resetChoices(closure.data.plan ?? [], kept)
      resetView()
      stopEditing()
    } catch (error) {
      closure.error = describeApiError(error)
    } finally {
      closure.loading = false
    }
  }

  async function openPlan(id) {
    if (!id) return
    plansDrawer.value = false
    current.opening = true
    closure.error = ''
    applied.value = null
    try {
      const plan = await emergencyService.plan(id)
      Object.assign(scope, {
        type: plan.scope_type,
        buildingId: plan.building?.id ?? '',
        roomIds: (plan.rooms ?? []).map((room) => room.id),
        from: plan.from,
        to: plan.to,
        allDay: !plan.from_time,
        fromTime: plan.from_time || '08:00',
        toTime: plan.to_time || '12:00',
        name: plan.name || '',
        reason: plan.reason || '',
      })
      Object.assign(current, { id: plan.id, status: plan.status })
      planInfo.value = plan
      closure.data = plan.closure ?? null
      closure.stale = Boolean(plan.stale)
      resetChoices(plan.closure?.plan ?? [], plan.choices ?? {})
      applied.value = plan.status === 'applied' ? recordOf(plan) : null
      resetView()
      stopEditing()
      router.replace({ query: { ...route.query, plan: plan.id } }).catch(() => {})
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      current.opening = false
    }
  }

  /** An applied plan's record, as the page reads it. */
  function recordOf(plan) {
    const counts = { room: 0, move: 0, call_off: 0, failed: 0, ...(plan?.results?.counts ?? {}) }
    return {
      counts,
      items: plan?.results?.items ?? [],
      rooms: plan?.summary?.rooms ?? null,
      plan,
    }
  }

  function keptChoices() {
    return Object.fromEntries(
      rows.value.map((row) => [row.sitting.id, serializeChoice(row, choices[row.sitting.id])]),
    )
  }

  /** Saves the plan as a draft: what closes, when, why, and the decisions so far. */
  async function saveDraft({ quiet = false } = {}) {
    if (!scopeReady.value || current.saving || readOnly.value) return false
    current.saving = true
    try {
      const payload = {
        name: scope.name.trim(),
        reason: scope.reason.trim(),
        choices: keptChoices(),
      }
      const plan = current.id
        ? await emergencyService.update(current.id, scope, payload)
        : await emergencyService.create(scope, payload)
      Object.assign(current, { id: plan.id, status: plan.status })
      planInfo.value = { ...(planInfo.value ?? {}), ...plan }
      router.replace({ query: { ...route.query, plan: plan.id } }).catch(() => {})
      if (!quiet) toast.success(t(`${KEY}.toasts.saved`))
      loadPlans()
      return true
    } catch (error) {
      toast.error(describeApiError(error))
      return false
    } finally {
      current.saving = false
    }
  }

  async function discard() {
    if (!current.id || current.status !== 'draft' || current.removing) return
    current.removing = true
    try {
      await emergencyService.remove(current.id)
      toast.success(t(`${KEY}.toasts.discarded`))
      newPlan()
      loadPlans()
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      current.removing = false
    }
  }

  /** Applies the plan once: saved first, then each move made and checked as it goes. */
  async function apply() {
    if (!moves.value.length || !scope.reason.trim() || applying.value || readOnly.value)
      return false
    applying.value = true
    try {
      if (!(await saveDraft({ quiet: true }))) return false
      const done = await emergencyService.apply(current.id, {
        reason: scope.reason.trim(),
        moves: moves.value,
      })
      // From here the plan reads as its record: what each lecture became.
      planInfo.value = done.plan ?? planInfo.value
      applied.value = recordOf(done.plan ?? { results: { counts: done.counts, items: done.done } })
      current.status = 'applied'
      closure.data = null
      resetView()
      stopEditing()
      if (done.counts?.failed)
        toast.warning(t(`${KEY}.toasts.partly`, { failed: done.counts.failed }))
      else toast.success(t(`${KEY}.toasts.done`))
      loadPlans()
      return true
    } catch (error) {
      toast.error(describeApiError(error))
      return false
    } finally {
      applying.value = false
    }
  }

  /* ---- Looking at it ------------------------------------------------------------------------------- */

  const rows = computed(() => closure.data?.plan ?? [])
  /** The table, or a day's timeline. */
  const view = ref('table')
  /** The day looked at; empty for every day (the table only). */
  const day = ref('')
  const filters = reactive({ search: '', outcome: 'all', room: '', department: '' })
  const sort = reactive({ key: 'time', dir: 'asc' })

  const choiceOf = (row) => choices[row.sitting.id]

  /** The lectures the day, the room, the department and the search keep (before what becomes of them). */
  const base = computed(() => {
    const term = filters.search.trim().toLowerCase()
    return rows.value.filter((row) => {
      if (day.value && row.sitting.date !== day.value) return false
      if (filters.room && row.sitting.room?.id !== filters.room) return false
      if (filters.department && row.sitting.department?.id !== filters.department) return false
      if (!term) return true
      return [
        row.sitting.course?.code,
        localName(row.sitting.course),
        row.sitting.section,
        localName(row.sitting.teacher),
        row.sitting.room?.code,
        placeOf(row, choiceOf(row))?.room?.code,
      ].some((value) => `${value || ''}`.toLowerCase().includes(term))
    })
  })

  /** How many of those become what, for the filter's counts. */
  const outcomeCounts = computed(() => {
    const out = { all: base.value.length, attention: 0, room: 0, move: 0, off: 0, skip: 0 }
    for (const row of base.value) {
      out[outcomeOf(row, choiceOf(row))]++
      if (needsAttention(row, choiceOf(row))) out.attention++
    }
    return out
  })

  const filtered = computed(() => {
    if (filters.outcome === 'all') return base.value
    if (filters.outcome === 'attention')
      return base.value.filter((row) => needsAttention(row, choiceOf(row)))
    return base.value.filter((row) => outcomeOf(row, choiceOf(row)) === filters.outcome)
  })

  /** In date order, and within a day by time, students or fit. */
  const sorted = computed(() => {
    const dir = sort.dir === 'desc' ? -1 : 1
    const value = (row) => {
      if (sort.key === 'students') return Number(row.sitting.size) || 0
      if (sort.key === 'fit') return Number(placeOf(row, choiceOf(row))?.score ?? -1)
      return toMinutes(row.sitting.start)
    }
    return [...filtered.value].sort(
      (a, b) =>
        a.sitting.date.localeCompare(b.sitting.date) ||
        dir * (value(a) - value(b)) ||
        toMinutes(a.sitting.start) - toMinutes(b.sitting.start) ||
        `${a.sitting.room?.code}`.localeCompare(`${b.sitting.room?.code}`),
    )
  })
  function sortBy(key) {
    if (sort.key === key) sort.dir = sort.dir === 'asc' ? 'desc' : 'asc'
    else Object.assign(sort, { key, dir: key === 'time' ? 'asc' : 'desc' })
  }

  const isFiltered = computed(() =>
    Boolean(
      filters.search.trim() || filters.outcome !== 'all' || filters.room || filters.department,
    ),
  )
  function clearFilters() {
    Object.assign(filters, { search: '', outcome: 'all', room: '', department: '' })
  }

  const pager = usePagination(sorted, { pageSize: 25, storageKey: 'optitime.emergency.pageSize' })
  watch(
    () => [
      filters.search,
      filters.outcome,
      filters.room,
      filters.department,
      day.value,
      sort.key,
      sort.dir,
    ],
    () => pager.reset(),
  )

  /** Each day closed: its lectures, what becomes of them, and how many ask for a look. */
  const days = computed(() =>
    (closure.data?.days ?? []).map((entry) => {
      const counts = { room: 0, move: 0, off: 0, skip: 0 }
      let attention = 0
      for (const row of rows.value) {
        if (row.sitting.date !== entry.date) continue
        counts[outcomeOf(row, choiceOf(row))]++
        if (needsAttention(row, choiceOf(row))) attention++
      }
      return { ...entry, counts, attention }
    }),
  )

  function firstDay() {
    return (days.value.find((entry) => entry.lectures > 0) ?? days.value[0])?.date ?? ''
  }

  /** The timeline shows one day: the one picked, else the first with lectures. */
  function setView(next) {
    view.value = next
    if (next === 'timeline' && !day.value) day.value = firstDay()
  }
  function pickDay(date) {
    day.value = date
    if (!date && view.value === 'timeline') view.value = 'table'
  }
  const dayRows = computed(() => filtered.value.filter((row) => row.sitting.date === day.value))

  /** The closed rooms that hold lectures, for the room filter. */
  const roomsWithLectures = computed(() => {
    const out = new Map()
    for (const row of rows.value) {
      const room = row.sitting.room
      if (!room) continue
      const entry = out.get(room.id) ?? { id: room.id, code: room.code, lectures: 0 }
      entry.lectures++
      out.set(room.id, entry)
    }
    return [...out.values()].sort((a, b) => `${a.code}`.localeCompare(`${b.code}`))
  })

  const departments = computed(() => {
    const seen = new Map()
    for (const row of rows.value) {
      const dept = row.sitting.department
      if (dept && !seen.has(dept.id)) seen.set(dept.id, dept)
    }
    return [...seen.values()].sort((a, b) => localName(a).localeCompare(localName(b)))
  })

  /** The moves the decisions make, in the plan's order; and how many of each. */
  const moves = computed(() => rows.value.map((row) => moveOf(row, choiceOf(row))).filter(Boolean))
  const tally = computed(() => ({
    move: moves.value.filter((move) => move.action !== 'call_off').length,
    call_off: moves.value.filter((move) => move.action === 'call_off').length,
    skip: rows.value.length - moves.value.length,
  }))

  /* ---- Selecting and deciding --------------------------------------------------------------------- */

  /** The lectures ticked for one decision together; only ever those the filters show. */
  const selected = reactive(new Set())
  watch(filtered, (list) => {
    if (!selected.size) return
    const shown = new Set(list.map((row) => row.sitting.id))
    for (const id of [...selected]) if (!shown.has(id)) selected.delete(id)
  })
  const selection = computed(() => {
    if (!selected.size) return 'none'
    return filtered.value.every((row) => selected.has(row.sitting.id)) ? 'all' : 'some'
  })
  function toggleSelect(id) {
    if (selected.has(id)) selected.delete(id)
    else selected.add(id)
  }
  /** Every lecture the filters show, or none. */
  function toggleAll() {
    if (selection.value === 'all') selected.clear()
    else for (const row of filtered.value) selected.add(row.sitting.id)
  }
  function clearSelection() {
    selected.clear()
  }

  /** One decision for every lecture ticked: its proposed place, called off, or left. */
  function decideSelected(kind) {
    if (readOnly.value || !selected.size) return
    let count = 0
    for (const row of rows.value) {
      if (!selected.has(row.sitting.id)) continue
      if (kind === 'proposed') choices[row.sitting.id] = defaultChoice(row)
      else if (kind === 'call_off' || kind === 'skip') choices[row.sitting.id] = kind
      count++
    }
    selected.clear()
    toast.success(t(`${KEY}.toasts.decided`, { n: count }))
  }

  const panel = reactive({ open: false, id: '' })
  const panelRow = computed(() => rows.value.find((row) => row.sitting.id === panel.id) ?? null)

  function openRow(id) {
    panel.id = id
    panel.open = true
  }

  function choose(id, choice) {
    if (readOnly.value) return
    choices[id] = choice
  }

  oncePlaces(() => {
    if (!scope.buildingId) scope.buildingId = buildings.value[0]?.id ?? ''
  })
  // `?plan=` opens one.
  if (/^[0-9a-f-]{36}$/i.test(`${route.query.plan || ''}`)) openPlan(`${route.query.plan}`)

  return {
    KEY,
    OUTCOMES,
    locale,
    campuses,
    buildings,
    roomById,
    placesError,
    plans,
    plansLoading,
    plansDrawer,
    plansStats,
    scope,
    scopeReady,
    scopeOpen,
    editing,
    editScope,
    closeScope,
    setDays,
    daysPreset,
    scopeBuilding,
    scopeRooms,
    planInfo,
    current,
    readOnly,
    closure,
    choices,
    rows,
    view,
    setView,
    day,
    pickDay,
    filters,
    sort,
    sortBy,
    isFiltered,
    clearFilters,
    filtered,
    pager,
    outcomeCounts,
    departments,
    roomsWithLectures,
    days,
    dayRows,
    moves,
    tally,
    selected,
    selection,
    toggleSelect,
    toggleAll,
    clearSelection,
    decideSelected,
    panel,
    panelRow,
    openRow,
    choose,
    applied,
    applying,
    newPlan,
    prepare,
    openPlan,
    saveDraft,
    discard,
    apply,
    loadPlans,
  }
}

import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { instructorPreferencesService } from '@/features/instructor-preferences/api/instructorPreferences.service'
import {
  buildGrid,
  canSave,
  issueKey,
  issues,
  nextState,
  saveErrorKey,
  stateAt,
  summarize,
  toCellList,
  toCellMap,
} from '@/features/instructor-preferences/lib/availability'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.instructorSelfAvailability'

export function useInstructorAvailabilityPage() {
  const authStore = useAuthStore()
  const { t } = useI18n()
  const toast = useToast()

  const loading = ref(true)
  const loadError = ref(false)
  const saving = ref(false)
  const serverError = ref('')

  const context = ref(null)
  /** What the server holds, and the copy being edited. */
  const savedCells = ref([])
  const draft = ref(new Map())

  const can = {
    view: computed(() => authStore.hasPermission('instructor_availability.view')),
    edit: computed(() => authStore.hasPermission('instructor_availability.update')),
  }

  const userId = computed(() => String(authStore.user?.id ?? ''))

  /** The hours this teacher agreed to, which their own record carries. */
  const range = computed(() => {
    const instructor = authStore.user?.instructor
    const min = Number(instructor?.min_work_hours_per_week)
    const max = Number(instructor?.max_work_hours_per_week)
    if (!Number.isFinite(min) || !Number.isFinite(max) || min < 0 || max < min) return null
    return { min, max }
  })

  const grid = computed(() => buildGrid(context.value))
  const summary = computed(() => summarize(draft.value, grid.value, range.value))
  const problems = computed(() => issues(draft.value, grid.value, range.value))
  const valid = computed(() => canSave(draft.value, grid.value, range.value))

  const dirty = computed(() => {
    const before = JSON.stringify(
      toCellList(toCellMap(savedCells.value)).map((cell) => ({
        day: cell.day,
        start: cell.start,
        end: cell.end,
        status: cell.status,
      })),
    )
    const after = JSON.stringify(
      toCellList(draft.value).map((cell) => ({
        day: cell.day,
        start: cell.start,
        end: cell.end,
        status: cell.status,
      })),
    )
    return before !== after
  })

  async function load() {
    loading.value = true
    loadError.value = false
    serverError.value = ''
    try {
      const [gridContext, preferences] = await Promise.all([
        instructorPreferencesService.getAvailabilityGridContext(),
        instructorPreferencesService.getInstructorPreferences(userId.value),
      ])
      context.value = gridContext
      savedCells.value = preferences?.[0]?.cells ?? []
      draft.value = toCellMap(savedCells.value)
      return true
    } catch {
      // Saving after a failed load would send every slot as new, and each one
      // would collide with what is already stored. The page says so instead.
      loadError.value = true
      context.value = null
      savedCells.value = []
      draft.value = new Map()
      return false
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    if (can.view.value) load()
  })

  /* ---- Editing ---------------------------------------------------------------- */

  function cellState(day, start) {
    return stateAt(draft.value, day, start)
  }

  /** A click walks one slot round: free → preferred → unavailable → free. */
  function toggle(day, slot) {
    if (!can.edit.value || slot.blocked) return
    const next = nextState(cellState(day, slot.start))
    const map = new Map(draft.value)
    const key = `${day}|${slot.start}`

    if (next === 'free') {
      map.delete(key)
    } else {
      map.set(key, {
        ...(map.get(key) ?? {}),
        day,
        start: slot.start,
        end: slot.end,
        status: next,
      })
    }
    draft.value = map
    serverError.value = ''
  }

  /** Whole days at once, which is how most people actually answer this. */
  function setDay(day, status) {
    if (!can.edit.value) return
    const map = new Map(draft.value)
    for (const slot of grid.value.openSlots) {
      const key = `${day}|${slot.start}`
      if (status === 'free') map.delete(key)
      else map.set(key, { ...(map.get(key) ?? {}), day, start: slot.start, end: slot.end, status })
    }
    draft.value = map
    serverError.value = ''
  }

  function clearAll() {
    if (!can.edit.value) return
    draft.value = new Map()
    serverError.value = ''
  }

  function reset() {
    draft.value = toCellMap(savedCells.value)
    serverError.value = ''
  }

  async function save() {
    if (!can.edit.value || saving.value || !dirty.value) return false
    if (loadError.value) {
      toast.error(t(`${KEY}.errors.loadFirst`))
      return false
    }
    if (!valid.value) {
      // Which rule, not just "invalid": the page shows them all beside the grid.
      toast.error(t(issueKey(problems.value[0]), problems.value[0].values ?? {}))
      return false
    }

    saving.value = true
    serverError.value = ''
    try {
      const saved = await instructorPreferencesService.syncAvailabilityFromNormalizedDraft(
        userId.value,
        toCellList(toCellMap(savedCells.value)),
        toCellList(draft.value),
      )
      savedCells.value = Array.isArray(saved?.cells) ? saved.cells : []
      draft.value = toCellMap(savedCells.value)
      toast.success(t(`${KEY}.toasts.saved`))
      return true
    } catch (error) {
      serverError.value = t(saveErrorKey(error))
      toast.error(serverError.value)
      // The server refused part of it, so what is stored is no longer what the
      // page was showing; it is read back rather than guessed at.
      await load()
      return false
    } finally {
      saving.value = false
    }
  }

  return {
    loading,
    loadError,
    saving,
    serverError,
    can,
    grid,
    draft,
    range,
    summary,
    problems,
    valid,
    dirty,
    cellState,
    toggle,
    setDay,
    clearAll,
    reset,
    save,
    retry: load,
  }
}

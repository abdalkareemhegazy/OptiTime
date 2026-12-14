import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { availabilityService } from '@/features/instructor-preferences/api/availability.service'
import {
  buildGrid,
  cellKey,
  closedBlocks,
  fitToGrid,
  giveReason,
  issueKey,
  issues,
  KEY,
  LIMITS,
  paint,
  refusedCells,
  saveErrorKey,
  snapshot,
  stateAt,
  summarize,
  toCellList,
  toCellMap,
  warnings,
} from '@/features/instructor-preferences/lib/availability'
import { useAuthStore } from '@/store/auth.store'

/**
 * A teacher's week for a term (Phase 6, step 2): which term, where it stands
 * (not started, a draft, handed in), the week painted step by step with a
 * brush, why the closed times are closed, a word for the coordinator, and
 * saving it as a draft or handing it in.
 */
export function useInstructorAvailabilityPage() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t } = useI18n()
  const toast = useToast()

  const can = {
    view: computed(() => authStore.hasPermission('instructor_availability.view')),
    update: computed(() => authStore.hasPermission('instructor_availability.update')),
  }

  const loading = ref(true)
  const loadError = ref(false)
  const saving = ref('')
  const serverError = ref('')
  const refused = ref(new Set())

  /** What the server holds, and the copy being edited. */
  const view = ref(null)
  const draft = ref(new Map())
  const notes = ref('')
  const baseline = ref('')

  /** What a stroke paints, and the reason a closed time is given. */
  const brush = ref('preferred')
  const reason = ref({ code: null, text: '' })

  const term = computed(() => view.value?.term ?? null)
  const terms = computed(() => view.value?.terms ?? [])
  const history = computed(() => view.value?.history ?? [])
  const status = computed(() => view.value?.status ?? 'none')
  const editable = computed(() => can.update.value && Boolean(view.value?.can?.edit))
  const submittable = computed(() => editable.value && Boolean(view.value?.can?.submit))

  const grid = computed(() => buildGrid(view.value?.grid))
  const summary = computed(() => summarize(draft.value, grid.value, view.value?.load))
  const problems = computed(() => issues(draft.value, grid.value))
  const notices = computed(() => warnings(summary.value))
  const blocks = computed(() => closedBlocks(draft.value, grid.value))
  const dirty = computed(() => snapshot(draft.value, notes.value) !== baseline.value)

  /* ---- Loading -------------------------------------------------------------------------- */

  /** Times of the saved week the grid as drawn now cannot hold, left out on saving. */
  const dropped = ref(0)

  function adopt(fresh) {
    view.value = fresh
    const fitted = fitToGrid(toCellMap(fresh.cells), buildGrid(fresh.grid))
    draft.value = fitted.map
    dropped.value = fitted.dropped
    notes.value = fresh.notes ?? ''
    baseline.value = snapshot(draft.value, notes.value)
    refused.value = new Set()
    serverError.value = ''
  }

  async function load(semesterId = '') {
    loading.value = true
    loadError.value = false
    try {
      await keptFirst(
        (get) => availabilityService.mine(semesterId, get),
        (fresh) => {
          // A week already being painted is theirs; saving it says what stands in its way.
          if (fresh.term?.id === term.value?.id && dirty.value) return
          adopt(fresh)
          loading.value = false
        },
      )
      const id = view.value?.term?.id ?? ''
      // The address says which term, so a reload or a shared link opens the same one.
      if (id && route.query.semester !== id) {
        router.replace({ query: { ...route.query, semester: id } })
      }
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    if (can.view.value) load(String(route.query.semester ?? ''))
  })

  /** Another term; what is unsaved here is asked about first. */
  async function switchTerm(id) {
    if (!id || id === term.value?.id || saving.value) return
    if (dirty.value && !window.confirm(t(`${KEY}.unsaved.leave`))) return
    await load(id)
  }

  /* ---- Painting the week ----------------------------------------------------------------- */

  let stroke = null

  function stepState(day, start) {
    return stateAt(draft.value, day, start)
  }

  function reasonOf(day, start) {
    const cell = draft.value.get(cellKey(day, start))
    return cell?.status === 'unavailable' ? cell : null
  }

  function touch(day, slot, state) {
    const map = new Map(draft.value)
    paint(map, day, slot, state, state === 'unavailable' ? currentReason() : null)
    draft.value = map
    serverError.value = ''
  }

  function currentReason() {
    return reason.value.code || reason.value.text.trim()
      ? { code: reason.value.code, text: reason.value.text.trim().slice(0, LIMITS.reason) }
      : null
  }

  /**
   * A stroke starts on a step: it paints with the brush, or, starting on a
   * step already painted so, it clears what it passes over.
   */
  function startStroke(day, slot) {
    if (!editable.value || slot.blocked) return
    const target = stepState(day, slot.start) === brush.value ? 'open' : brush.value
    stroke = { target }
    touch(day, slot, target)
  }

  function extendStroke(day, slot) {
    if (!stroke || !editable.value || slot.blocked) return
    if (stepState(day, slot.start) !== stroke.target) touch(day, slot, stroke.target)
  }

  function endStroke() {
    stroke = null
  }

  /** From the keyboard: one step, as a stroke of one. */
  function press(day, slot) {
    startStroke(day, slot)
    endStroke()
  }

  /** A whole day: closed, or opened again when it is all closed already. */
  function setDay(day) {
    if (!editable.value) return
    const steps = grid.value.openSlots
    const allClosed = steps.every((slot) => stepState(day, slot.start) === 'unavailable')
    const map = new Map(draft.value)
    for (const slot of steps) {
      paint(map, day, slot, allClosed ? 'open' : 'unavailable', allClosed ? null : currentReason())
    }
    draft.value = map
    serverError.value = ''
  }

  /** Every step still open, closed: for a teacher who would rather say only when they can. */
  function closeTheRest() {
    if (!editable.value) return
    const map = new Map(draft.value)
    for (const day of grid.value.days) {
      for (const slot of grid.value.openSlots) {
        if (stateAt(map, day, slot.start) === 'open')
          paint(map, day, slot, 'unavailable', currentReason())
      }
    }
    draft.value = map
  }

  function clearAll() {
    if (!editable.value) return
    draft.value = new Map()
    serverError.value = ''
  }

  function setReason(block, code, text) {
    if (!editable.value) return
    const map = new Map(draft.value)
    giveReason(map, block, code, text)
    draft.value = map
  }

  /** The week given for another term, as a start; nothing is saved until it is. */
  async function copyFrom(semesterId) {
    if (!editable.value) return
    try {
      const other = await availabilityService.mine(semesterId)
      // Laid on this term's grid: only what it can hold comes across.
      draft.value = fitToGrid(toCellMap(other.cells), grid.value).map
      toast.info(t(`${KEY}.toasts.copied`))
    } catch (error) {
      toast.error(t(saveErrorKey(error)))
    }
  }

  function reset() {
    draft.value = fitToGrid(toCellMap(view.value?.cells ?? []), grid.value).map
    notes.value = view.value?.notes ?? ''
    refused.value = new Set()
    serverError.value = ''
  }

  /* ---- Saving ---------------------------------------------------------------------------------- */

  /** Saved as a draft, or handed in (`submit`). */
  async function save(submit = false) {
    if (!editable.value || saving.value || !term.value) return false
    if (problems.value.length) {
      toast.error(t(issueKey(problems.value[0]), problems.value[0].values ?? {}))
      return false
    }
    saving.value = submit ? 'submit' : 'draft'
    serverError.value = ''
    const cells = toCellList(draft.value)
    try {
      const fresh = await availabilityService.save(term.value.id, {
        cells,
        notes: notes.value.trim() || null,
        submit,
      })
      adopt(fresh)
      const result = fresh.result ?? {}
      toast.success(
        t(
          `${KEY}.toasts.${result.submitted ? 'submitted' : result.changed ? 'saved' : 'unchanged'}`,
        ),
      )
      return true
    } catch (error) {
      serverError.value = t(saveErrorKey(error))
      refused.value = refusedCells(error, cells)
      // Shut while the page was open: read where the term stands now.
      if (
        ['GEN_WINDOW_CLOSED', 'AVL_TERM_CLOSED', 'AVL_TERM_NOT_COLLECTING'].includes(error?.code)
      ) {
        const kept = { draft: draft.value, notes: notes.value }
        await load(term.value.id)
        draft.value = kept.draft
        notes.value = kept.notes
      }
      return false
    } finally {
      saving.value = ''
    }
  }

  watch(notes, (value) => {
    if (value.length > LIMITS.notes) notes.value = value.slice(0, LIMITS.notes)
  })

  /* ---- Leaving with something unsaved ------------------------------------------------------- */

  function onBeforeUnload(event) {
    if (!dirty.value) return
    event.preventDefault()
    event.returnValue = ''
  }

  onBeforeRouteLeave(() => !dirty.value || window.confirm(t(`${KEY}.unsaved.leave`)))
  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  return {
    can,
    loading,
    loadError,
    saving,
    serverError,
    refused,
    view,
    term,
    terms,
    history,
    status,
    editable,
    submittable,
    grid,
    draft,
    notes,
    brush,
    reason,
    summary,
    problems,
    notices,
    blocks,
    dirty,
    dropped,
    stepState,
    reasonOf,
    startStroke,
    extendStroke,
    endStroke,
    press,
    setDay,
    closeTheRest,
    clearAll,
    setReason,
    copyFrom,
    switchTerm,
    reset,
    save,
    retry: () => load(term.value?.id ?? ''),
  }
}

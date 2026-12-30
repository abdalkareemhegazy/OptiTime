import { computed, onBeforeUnmount, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { classSessionsService } from '@/features/class-sessions/api/classSessions.service'
import { KEY } from '@/features/class-sessions/lib/sittings'
import { weekdayOf } from '@/features/coordinator-schedule/lib/requestDates'
import { describeApiError } from '@/lib/apiErrors'
import { toMinutes, toTime } from '@/lib/clock'

/** How long the place check waits for the fields to settle. */
const CHECK_WAIT = 350

/** The changes that need a place found: a date and time, a room, or both. */
const NEEDS_TIME = ['reschedule', 'makeup']

/**
 * One lecture on its date in a side panel (Phase 6, step 9, part 2): where it
 * is held and what changed it, its history, and — for the coordinator — the
 * changes that may be made to it now. A change is checked as its fields are
 * filled in (what stands in its way, the rooms free for it) before it is sent.
 * The panel's other tab is the section's sittings across the term.
 *
 * @param {{ onChanged?: () => void }} options  called after a change is saved
 */
export function useSittingPanel({ onChanged } = {}) {
  const { t } = useI18n()
  const toast = useToast()

  const panel = reactive({
    open: false,
    tab: 'sitting',
    id: '',
    loading: false,
    error: '',
    data: null,
  })
  const section = reactive({ id: '', loading: false, error: '', data: null })
  const form = reactive({
    kind: '',
    reason: '',
    withMakeup: false,
    date: '',
    start: '',
    roomId: '',
    busy: false,
    error: '',
    problems: [],
  })
  const check = reactive({
    loading: false,
    done: false,
    problems: [],
    warnings: [],
    rooms: [],
    error: '',
  })

  let turn = 0
  let checkTimer = null
  let checkAbort = null

  const sitting = computed(() => panel.data?.sitting ?? null)
  const can = computed(() => panel.data?.can ?? {})
  /** Whether the reader may change sittings at all (the panel then shows its actions). */
  const manages = computed(() => Boolean(panel.data) && can.value.locked !== 'no_permission')
  const length = computed(() => Number(panel.data?.starts?.length) || 0)

  /** Where a sitting of its length may start on the chosen date's weekday. */
  const startOptions = computed(() => {
    const day = weekdayOf(form.date)
    return day ? (panel.data?.starts?.days?.[day] ?? []) : []
  })
  const end = computed(() => {
    const from = toMinutes(form.start)
    return Number.isFinite(from) && length.value > 0 ? toTime(from + length.value) : ''
  })

  async function open(id, { tab = 'sitting' } = {}) {
    if (!id) return
    panel.open = true
    panel.tab = tab
    resetForm()
    resetAlternatives()
    await load(id)
  }

  async function load(id) {
    const mine = (turn += 1)
    Object.assign(panel, { id, loading: true, error: '' })
    try {
      const data = await classSessionsService.show(id)
      if (mine !== turn) return
      panel.data = data
      const sectionId = data.sitting?.section?.id
      if (sectionId && sectionId !== section.id) loadSection(sectionId)
    } catch (error) {
      if (mine === turn)
        panel.error = describeApiError(error, { fallbackKey: `${KEY}.errors.sitting` })
    } finally {
      if (mine === turn) panel.loading = false
    }
  }

  async function loadSection(id) {
    Object.assign(section, { id, loading: true, error: '', data: null })
    try {
      const data = await classSessionsService.section(id)
      if (section.id === id) section.data = data
    } catch (error) {
      if (section.id === id) {
        section.error = describeApiError(error, { fallbackKey: `${KEY}.errors.section` })
      }
    } finally {
      if (section.id === id) section.loading = false
    }
  }

  function close() {
    panel.open = false
    resetForm()
  }

  /* ---- The best places for it (step 9, part 4) ---- */

  const alternatives = reactive({ loading: false, loaded: false, error: '', items: [], tookMs: 0 })

  function resetAlternatives() {
    Object.assign(alternatives, { loading: false, loaded: false, error: '', items: [], tookMs: 0 })
  }

  /** Looks for the best places for the sitting open; nothing is changed. */
  async function suggest() {
    const id = panel.id
    if (!id || alternatives.loading) return
    alternatives.loading = true
    alternatives.error = ''
    try {
      const found = await classSessionsService.alternatives(id)
      if (panel.id !== id) return
      Object.assign(alternatives, {
        loaded: true,
        items: Array.isArray(found.alternatives) ? found.alternatives : [],
        tookMs: Number(found.took_ms) || 0,
      })
    } catch (error) {
      if (panel.id === id)
        alternatives.error = describeApiError(error, { fallbackKey: `${KEY}.errors.check` })
    } finally {
      if (panel.id === id) alternatives.loading = false
    }
  }

  /** A place chosen: the change's form opens filled in with it, checked as it would be by hand. */
  function pickAlternative(place) {
    if (!place) return
    startForm(place.kind === 'room' ? 'room' : 'reschedule')
    if (place.kind !== 'room') {
      form.date = place.date
      form.start = place.start
    }
    form.roomId = place.room?.id || ''
  }

  /* ---- A change being made ---- */

  function resetForm() {
    clearTimeout(checkTimer)
    checkAbort?.abort()
    Object.assign(form, {
      kind: '',
      reason: '',
      withMakeup: false,
      date: '',
      start: '',
      roomId: '',
      busy: false,
      error: '',
      problems: [],
    })
    Object.assign(check, {
      loading: false,
      done: false,
      problems: [],
      warnings: [],
      rooms: [],
      error: '',
    })
  }

  /** Opens a change's form, filled in from where the sitting stands. */
  function startForm(kind) {
    resetForm()
    const current = sitting.value
    if (!current) return
    form.kind = kind
    // A move starts from the sitting's own date and time; a make-up waits for its date.
    if (kind === 'reschedule') {
      form.date = current.date
      form.start = current.start
    }
    if (kind === 'room') runCheck()
  }

  function cancelForm() {
    resetForm()
  }

  /** The place the form names, for the check and for sending. */
  function place() {
    const makesUp = form.kind === 'makeup' || (form.kind === 'cancel' && form.withMakeup)
    if (form.kind === 'reschedule' || makesUp) {
      return {
        action: form.kind === 'reschedule' ? 'reschedule' : 'makeup',
        date: form.date,
        start: form.start,
        end: end.value,
        room_id: form.roomId || undefined,
      }
    }
    if (form.kind === 'room') return { action: 'room', room_id: form.roomId || undefined }
    return null
  }

  /** What stands in the way of the place named, and the rooms free for it. */
  async function runCheck() {
    clearTimeout(checkTimer)
    checkAbort?.abort()
    const asked = place()
    const id = panel.id
    if (!asked || !id) {
      Object.assign(check, { loading: false, done: false, problems: [], warnings: [], rooms: [] })
      return
    }
    if (asked.action !== 'room' && (!asked.date || !asked.start || !asked.end)) {
      Object.assign(check, { loading: false, done: false, problems: [], warnings: [], rooms: [] })
      return
    }
    const controller = new AbortController()
    checkAbort = controller
    check.loading = true
    check.error = ''
    try {
      const found = await classSessionsService.check(id, asked, { signal: controller.signal })
      if (checkAbort !== controller) return
      Object.assign(check, { ...found, done: true })
    } catch (error) {
      if (controller.signal.aborted || checkAbort !== controller) return
      check.error = describeApiError(error, { fallbackKey: `${KEY}.errors.check` })
    } finally {
      if (checkAbort === controller) check.loading = false
    }
  }

  // The check follows the fields as they are filled in.
  watch(
    () => [form.kind, form.withMakeup, form.date, form.start, form.roomId],
    () => {
      form.problems = []
      clearTimeout(checkTimer)
      if (!form.kind || form.kind === 'restore') return
      checkTimer = setTimeout(runCheck, CHECK_WAIT)
    },
  )

  // A start the chosen day does not offer moves to its first.
  watch(startOptions, (options) => {
    if (NEEDS_TIME.includes(form.kind) || (form.kind === 'cancel' && form.withMakeup)) {
      if (options.length && !options.includes(form.start)) form.start = options[0]
    }
  })

  /** Whether the form can be sent: a reason, and a whole place when one is needed. */
  const canSend = computed(() => {
    if (!form.kind || form.busy) return false
    if (form.kind !== 'restore' && !form.reason.trim()) return false
    const asked = place()
    if (asked?.action === 'room') return Boolean(form.roomId)
    if (asked && (!asked.date || !asked.start || !asked.end)) return false
    return !check.problems.length || !check.done
  })

  async function submit() {
    if (!canSend.value) return
    const id = panel.id
    const asked = place()
    const reason = form.reason.trim()
    form.busy = true
    form.error = ''
    form.problems = []
    try {
      let done
      if (form.kind === 'cancel' || form.kind === 'makeup') {
        const makeup = asked
          ? { date: asked.date, start: asked.start, end: asked.end, room_id: asked.room_id }
          : undefined
        done = await classSessionsService.cancel(id, { reason, makeup })
      } else if (form.kind === 'reschedule') {
        done = await classSessionsService.reschedule(id, {
          reason,
          date: asked.date,
          start: asked.start,
          end: asked.end,
          room_id: asked.room_id,
        })
      } else if (form.kind === 'room') {
        done = await classSessionsService.changeRoom(id, { reason, room_id: form.roomId })
      } else {
        done = await classSessionsService.restore(id, reason ? { reason } : {})
      }
      toast.success(t(`${KEY}.sitting.done.${done.change || 'saved'}`))
      panel.data = done
      panel.id = done.sitting?.id || id
      resetForm()
      resetAlternatives()
      onChanged?.()
      const sectionId = done.sitting?.section?.id
      if (sectionId) loadSection(sectionId)
    } catch (error) {
      const data = error?.data && typeof error.data === 'object' ? error.data : {}
      if (data.code === 'SES_PLACE_PROBLEMS') {
        form.problems = Array.isArray(data.details?.problems) ? data.details.problems : []
      }
      form.error = describeApiError(error, { fallbackKey: `${KEY}.errors.change` })
    } finally {
      form.busy = false
    }
  }

  onBeforeUnmount(() => {
    clearTimeout(checkTimer)
    checkAbort?.abort()
  })

  return {
    panel,
    section,
    form,
    check,
    sitting,
    can,
    manages,
    length,
    startOptions,
    end,
    canSend,
    open,
    load,
    close,
    startForm,
    cancelForm,
    runCheck,
    submit,
    alternatives,
    suggest,
    pickAlternative,
  }
}

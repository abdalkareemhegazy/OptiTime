import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { semestersService } from '@/features/semesters/api/semesters.service'
import { windowErrorKey } from '@/features/semesters/lib/semesterErrors'
import { sayMoment, suggestWindow } from '@/features/semesters/lib/windows'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { localName } from '@/lib/names'
import { fromLocalInput, toLocalInput } from '@/lib/clock'

const KEY = 'pages.semestersManagement.windows'

function emptyDraft() {
  return { id: '', type: 'registration', starts: '', ends: '', is_active: true, notes: '' }
}

/**
 * State for a semester's windows panel: its windows by kind, where each kind
 * of work stands, and the one window being added or changed.
 *
 * A new window is suggested where its kind usually sits in the term
 * (registration the fortnight before it, mark entry across the next exam
 * period that has none…), and
 * the panel says before saving when it would overlap another of its kind.
 */
export function useSemesterWindows({ can }) {
  const store = useSemestersStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const target = ref(null)
  const {
    data,
    loading,
    failed: loadFailed,
    reload,
  } = useReading((get) => semestersService.getWindows(target.value.id, get), {
    of: () => (open.value ? (target.value?.id ?? null) : null),
  })
  const windows = computed(() => data.value?.windows ?? [])
  const states = computed(() => data.value?.states ?? {})

  const formOpen = ref(false)
  const draft = reactive(emptyDraft())
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  /** The one asked about before it goes, and why it did not. */
  const asked = ref(null)
  const refusal = ref('')
  const removing = ref(false)
  const busyId = ref('')

  /** A closed semester's windows are shown, not changed, as nothing else about it is. */
  const editable = computed(
    () => Boolean(target.value) && !target.value.closed && can.editWindows.value,
  )

  /**
   * Every kind offered, each with its windows, earliest first, and where its
   * work stands. One no longer offered is shown where the term still has
   * windows of it, and always to whoever keeps the kinds, who may offer it
   * again or delete it; those come last.
   */
  const kinds = computed(() =>
    store.windowKinds
      .map((kind) => ({
        kind,
        type: kind.code,
        windows: windows.value
          .filter((row) => row.type === kind.code)
          .sort((a, b) => a.starts_at.localeCompare(b.starts_at)),
        state: states.value[kind.code] ?? null,
      }))
      .filter((line) => line.kind.is_active || line.windows.length || can.editWindows.value)
      .sort((a, b) => Number(b.kind.is_active) - Number(a.kind.is_active)),
  )
  const nameOf = (type) =>
    localName(store.windowKinds.find((kind) => kind.code === type) ?? {}, locale.value)

  function openFor(view) {
    target.value = view
    formOpen.value = false
    open.value = true
  }

  function close() {
    if (saving.value) return
    open.value = false
  }

  function startNew(type) {
    if (!editable.value) return
    const suggestion = suggestWindow(type, target.value?.row, windows.value)
    Object.assign(draft, emptyDraft(), { type, starts: suggestion.starts, ends: suggestion.ends })
    attempted.value = false
    serverError.value = ''
    formOpen.value = true
  }

  function edit(row) {
    if (!editable.value) return
    Object.assign(draft, {
      id: row.id,
      type: row.type,
      starts: toLocalInput(row.starts_at),
      ends: toLocalInput(row.ends_at),
      is_active: row.is_active,
      notes: row.notes ?? '',
    })
    attempted.value = false
    serverError.value = ''
    formOpen.value = true
  }

  function cancelForm() {
    formOpen.value = false
    serverError.value = ''
  }

  function setField(field, value) {
    draft[field] = field === 'is_active' ? Boolean(value) : value
    serverError.value = ''
  }

  /** Another window of the same kind whose time the draft would share. */
  const clash = computed(() => {
    const starts = fromLocalInput(draft.starts)
    const ends = fromLocalInput(draft.ends)
    if (!starts || !ends) return null
    return (
      windows.value.find(
        (row) =>
          row.type === draft.type &&
          row.id !== draft.id &&
          row.starts_at < ends &&
          row.ends_at > starts,
      ) ?? null
    )
  })

  const errors = computed(() => {
    const found = {}
    const starts = fromLocalInput(draft.starts)
    const ends = fromLocalInput(draft.ends)
    if (!starts) found.starts = t(`${KEY}.errors.timeRequired`)
    if (!ends) found.ends = t(`${KEY}.errors.timeRequired`)
    if (starts && ends) {
      if (ends <= starts) found.ends = t(`${KEY}.errors.endBeforeStart`)
      else if (new Date(ends) - new Date(starts) > 366 * 86400000) {
        found.ends = t(`${KEY}.errors.tooLong`)
      } else if (clash.value) {
        found.starts = t(`${KEY}.errors.overlaps`, {
          from: sayMoment(clash.value.starts_at, locale.value),
          to: sayMoment(clash.value.ends_at, locale.value),
        })
      }
    }
    if (String(draft.notes || '').length > 500) found.notes = t(`${KEY}.errors.notesLong`)
    return found
  })

  const visibleErrors = computed(() => (attempted.value ? errors.value : {}))

  async function afterChange() {
    // The cards read each semester's windows from the list.
    await Promise.all([reload(), store.refresh()])
  }

  async function save() {
    attempted.value = true
    if (!editable.value || saving.value || Object.keys(errors.value).length) return
    saving.value = true
    serverError.value = ''
    try {
      await semestersService.saveWindow(target.value.id, draft.id || null, {
        type: draft.type,
        starts_at: fromLocalInput(draft.starts),
        ends_at: fromLocalInput(draft.ends),
        is_active: draft.is_active,
        notes: draft.notes,
      })
      toast.success(
        t(`${KEY}.toasts.${draft.id ? 'saved' : 'created'}`, { work: nameOf(draft.type) }),
      )
      formOpen.value = false
      await afterChange()
    } catch (error) {
      serverError.value = t(windowErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  async function toggle(row) {
    if (!editable.value || busyId.value) return
    busyId.value = row.id
    try {
      await semestersService.saveWindow(target.value.id, row.id, {
        ...row,
        is_active: !row.is_active,
      })
      await afterChange()
    } catch (error) {
      toast.error(t(windowErrorKey(error)))
    } finally {
      busyId.value = ''
    }
  }

  /** Asked before it goes, in the sheet that rises from below. */
  function ask(row) {
    if (!editable.value) return
    refusal.value = ''
    asked.value = row
  }

  function cancelAsk() {
    if (!removing.value) asked.value = null
  }

  async function remove() {
    const row = asked.value
    if (!row || !editable.value || removing.value) return
    removing.value = true
    refusal.value = ''
    try {
      await semestersService.deleteWindow(row.id)
      toast.success(t(`${KEY}.toasts.deleted`, { work: nameOf(row.type) }))
      asked.value = null
      await afterChange()
    } catch (error) {
      refusal.value = t(windowErrorKey(error))
    } finally {
      removing.value = false
    }
  }

  return reactive({
    open,
    target,
    loading,
    loadFailed,
    windows,
    states,
    kinds,
    editable,
    formOpen,
    draft,
    errors: visibleErrors,
    clash,
    saving,
    serverError,
    asked,
    refusal,
    removing,
    busyId,
    openFor,
    close,
    reload,
    startNew,
    edit,
    cancelForm,
    setField,
    save,
    toggle,
    ask,
    cancelAsk,
    remove,
  })
}

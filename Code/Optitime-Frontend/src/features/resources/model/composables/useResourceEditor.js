import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { resourceErrorKey } from '@/features/resources/lib/resourceErrors'
import { MAX_QUANTITY, RESOURCE_STATUSES } from '@/features/resources/lib/resourceInventory'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'

const KEY = 'pages.resourcesManagement.editor'

function emptyDraft() {
  return {
    name_ar: '',
    name_en: '',
    type: '',
    faculty_id: '',
    quantity: 1,
    location_ar: '',
    location_en: '',
    status: 'available',
    notes_ar: '',
    notes_en: '',
    room_ids: [],
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the equipment panel, returned as one reactive object.
 *
 * The panel enforces the one invariant that governs equipment: a unit can only
 * be in one room at a time, so the rooms chosen here can never outnumber the
 * units in stock. That is checked while picking rather than on save, because
 * the server refuses the whole request otherwise.
 */
export function useResourceEditor({ roomIndex, canUpdate }) {
  const store = useResourcesStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive(emptyDraft())
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const confirmingDiscard = ref(false)
  const roomQuery = ref('')

  const readOnly = computed(() => mode.value === 'view')

  /** Every room, marked with whether this equipment is fitted in it. */
  const roomChoices = computed(() => {
    const chosen = new Set(draft.room_ids)
    const needle = roomQuery.value.trim().toLowerCase()
    return [...roomIndex.value.values()]
      .filter(
        (room) =>
          !needle ||
          room.name.toLowerCase().includes(needle) ||
          room.location.toLowerCase().includes(needle),
      )
      .map((room) => ({ ...room, chosen: chosen.has(room.id) }))
      .sort((a, b) => Number(b.chosen) - Number(a.chosen) || a.name.localeCompare(b.name))
  })

  const quantity = computed(() => {
    const parsed = Number(draft.quantity)
    return Number.isInteger(parsed) && parsed >= 0 ? parsed : 0
  })
  const chosenCount = computed(() => draft.room_ids.length)
  const spare = computed(() => Math.max(0, quantity.value - chosenCount.value))
  /** Choosing another room would need a unit that does not exist. */
  const outOfStock = computed(() => chosenCount.value >= quantity.value)

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, emptyDraft(), values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    roomQuery.value = ''
    open.value = true
  }

  function openCreate() {
    load({}, 'create', null)
  }

  function openResource(target) {
    load(store.buildDraftFromResource(target.row), canUpdate.value ? 'edit' : 'view', target)
  }

  function setField(field, value) {
    if (readOnly.value) return
    if (field === 'quantity') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    draft[field] = value
    serverError.value = ''
  }

  function toggleRoom(roomId) {
    if (readOnly.value) return
    const index = draft.room_ids.indexOf(roomId)
    if (index >= 0) {
      draft.room_ids.splice(index, 1)
    } else {
      // A unit cannot be in two rooms, so the stock is the ceiling.
      if (outOfStock.value) return
      draft.room_ids.push(roomId)
    }
    serverError.value = ''
  }

  function setRoomQuery(value) {
    roomQuery.value = String(value ?? '')
  }

  function clearRooms() {
    if (readOnly.value) return
    draft.room_ids.splice(0, draft.room_ids.length)
    serverError.value = ''
  }

  const errors = computed(() => {
    const found = {}
    if (!draft.name_ar.trim()) found.name_ar = t(`${KEY}.errors.nameRequired`)
    if (!draft.name_en.trim()) found.name_en = t(`${KEY}.errors.nameRequired`)
    if (!draft.type.trim()) found.type = t(`${KEY}.errors.typeRequired`)

    const parsed = Number(draft.quantity)
    if (!Number.isInteger(parsed) || parsed < 0 || parsed > MAX_QUANTITY) {
      found.quantity = t(`${KEY}.errors.quantityRange`, { max: MAX_QUANTITY })
    } else if (parsed < chosenCount.value) {
      found.quantity = t(`${KEY}.errors.quantityBelowRooms`, { count: chosenCount.value })
    }

    if (!RESOURCE_STATUSES.includes(draft.status)) found.status = t(`${KEY}.errors.statusInvalid`)
    return found
  })

  const visibleErrors = computed(() => (attempted.value ? errors.value : {}))
  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  /**
   * Things worth saying that are not mistakes.
   *
   * idle       — units exist but none are fitted anywhere, so nothing uses them
   * downInUse  — the whole stock is out of service while rooms still list it
   * noUnits    — a catalogue entry with no units behind it
   */
  const notices = computed(() => {
    const list = []
    if (quantity.value > 0 && chosenCount.value === 0) {
      list.push({ key: 'idle', count: quantity.value })
    }
    if (draft.status !== 'available' && chosenCount.value > 0) {
      list.push({ key: 'downInUse', count: chosenCount.value })
    }
    if (quantity.value === 0) list.push({ key: 'noUnits' })
    return list
  })

  function requestClose() {
    if (saving.value) return
    if (dirty.value && !readOnly.value) {
      confirmingDiscard.value = true
      return
    }
    open.value = false
  }

  function discard() {
    confirmingDiscard.value = false
    open.value = false
  }

  function keepEditing() {
    confirmingDiscard.value = false
  }

  async function save() {
    if (readOnly.value || saving.value) return
    attempted.value = true
    if (!valid.value) return
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    try {
      const saved = await store.saveResource(mode.value === 'edit' ? view.value.id : null, draft)
      if (!saved) {
        serverError.value = t(`${KEY}.errors.incomplete`)
        return
      }
      toast.success(
        t(`pages.resourcesManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      open.value = false
    } catch (error) {
      serverError.value = t(resourceErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    view,
    draft,
    readOnly,
    roomQuery,
    roomChoices,
    quantity,
    chosenCount,
    spare,
    outOfStock,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openResource,
    setField,
    setRoomQuery,
    toggleRoom,
    clearRooms,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}

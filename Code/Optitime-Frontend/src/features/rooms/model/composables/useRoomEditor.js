import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'
import { roomErrorKey } from '@/features/rooms/lib/roomErrors'
import { MAX_CAPACITY, ROOM_STATUSES, ROOM_TYPES } from '@/features/rooms/lib/roomDirectory'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'

const KEY = 'pages.roomsManagement.editor'

function emptyDraft() {
  return {
    name_ar: '',
    name_en: '',
    type: 'class',
    faculty_id: '',
    capacity: 30,
    resource_ids: [],
    location_ar: '',
    location_en: '',
    status: 'available',
    notes_ar: '',
    notes_en: '',
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the room panel, returned as one reactive object.
 *
 * The panel keeps the room honest against the timetable: a capacity below the
 * largest section, a kind change that strands lab courses, and taking a room
 * out of service while lectures still sit in it are all said out loud here
 * rather than discovered when a generation run fails.
 */
export function useRoomEditor({ resourceIndex, totals, canUpdate }) {
  const store = useRoomsStore()
  const resourcesStore = useResourcesStore()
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
  const resourceQuery = ref('')

  const readOnly = computed(() => mode.value === 'view')

  /** Every resource, marked with whether it is fitted in this room. */
  const resourceChoices = computed(() => {
    const chosen = new Set(draft.resource_ids)
    const needle = resourceQuery.value.trim().toLowerCase()
    return [...resourceIndex.value.values()]
      .filter(
        (item) =>
          !needle ||
          item.name.toLowerCase().includes(needle) ||
          item.type.toLowerCase().includes(needle),
      )
      .map((item) => ({
        ...item,
        chosen: chosen.has(item.id),
        // A unit already fully deployed elsewhere cannot be claimed here.
        exhausted: !chosen.has(item.id) && item.spare <= 0,
      }))
      .sort((a, b) => Number(b.chosen) - Number(a.chosen) || a.name.localeCompare(b.name))
  })

  const capacity = computed(() => {
    const parsed = Number(draft.capacity)
    return Number.isInteger(parsed) && parsed > 0 ? parsed : 0
  })

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, emptyDraft(), values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    resourceQuery.value = ''
    open.value = true
  }

  function openCreate() {
    load({}, 'create', null)
  }

  function openRoom(target) {
    load(store.buildDraftFromRoom(target.row), canUpdate.value ? 'edit' : 'view', target)
  }

  function setField(field, value) {
    if (readOnly.value) return
    if (field === 'capacity') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    draft[field] = value
    serverError.value = ''
  }

  function setResourceQuery(value) {
    resourceQuery.value = String(value ?? '')
  }

  function toggleResource(resourceId) {
    if (readOnly.value) return
    const index = draft.resource_ids.indexOf(resourceId)
    if (index >= 0) {
      draft.resource_ids.splice(index, 1)
    } else {
      const choice = resourceIndex.value.get(resourceId)
      // One unit cannot be in two rooms, so a fully deployed item is refused.
      if (choice && choice.spare <= 0) return
      draft.resource_ids.push(resourceId)
    }
    serverError.value = ''
  }

  /** Equipment that was just created from inside the panel is fitted straight away. */
  function addResource(resourceId) {
    if (readOnly.value || !resourceId) return
    if (!draft.resource_ids.includes(resourceId)) draft.resource_ids.push(resourceId)
    serverError.value = ''
  }

  const errors = computed(() => {
    const found = {}
    if (!draft.name_ar.trim()) found.name_ar = t(`${KEY}.errors.nameRequired`)
    if (!draft.name_en.trim()) found.name_en = t(`${KEY}.errors.nameRequired`)
    if (!ROOM_TYPES.includes(draft.type)) found.type = t(`${KEY}.errors.typeRequired`)
    if (!ROOM_STATUSES.includes(draft.status)) found.status = t(`${KEY}.errors.statusInvalid`)

    const parsed = Number(draft.capacity)
    if (!Number.isInteger(parsed) || parsed < 1 || parsed > MAX_CAPACITY) {
      found.capacity = t(`${KEY}.errors.capacityRange`, { max: MAX_CAPACITY })
    }
    return found
  })

  const visibleErrors = computed(() => (attempted.value ? errors.value : {}))
  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  /**
   * Things worth saying that are not mistakes.
   *
   * losesLectures — taking the room out of service strands what sits in it
   * shrinking     — the new capacity is below what the room seated before
   * underLargest  — the largest section in the system will not fit here
   * lastLab       — the only lab is becoming something else
   */
  const notices = computed(() => {
    const list = []
    const seated = view.value?.sessions ?? 0

    if (mode.value === 'edit' && seated > 0 && draft.status !== 'available') {
      list.push({ key: 'losesLectures', count: seated })
    }
    if (
      mode.value === 'edit' &&
      view.value &&
      capacity.value > 0 &&
      capacity.value < view.value.capacity
    ) {
      list.push({ key: 'shrinking', from: view.value.capacity, to: capacity.value })
    }

    const largest = totals.value?.largestSection ?? 0
    if (capacity.value > 0 && largest > 0 && capacity.value < largest) {
      list.push({ key: 'underLargest', count: largest })
    }
    if (
      mode.value === 'edit' &&
      view.value?.isLab &&
      draft.type !== 'lab' &&
      (totals.value?.labs ?? 0) <= 1
    ) {
      list.push({ key: 'lastLab' })
    }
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
      const saved = await store.saveRoom(mode.value === 'edit' ? view.value.id : null, draft)
      if (!saved) {
        serverError.value = t(`${KEY}.errors.incomplete`)
        return
      }
      toast.success(
        t(`pages.roomsManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      open.value = false
      // Fitting or removing equipment changes how many units are spare.
      resourcesStore.refresh()
    } catch (error) {
      serverError.value = t(roomErrorKey(error))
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
    resourceQuery,
    resourceChoices,
    capacity,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openRoom,
    setField,
    setResourceQuery,
    toggleResource,
    addResource,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}

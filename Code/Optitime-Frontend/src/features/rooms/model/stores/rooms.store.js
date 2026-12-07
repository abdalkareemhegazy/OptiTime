import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { roomsService } from '@/features/rooms/api/rooms.service'
import { ROOM_STATUSES, ROOM_TYPES } from '@/features/rooms/lib/roomDirectory'

function createEmptyDraft(type = '') {
  return {
    name_ar: '',
    name_en: '',
    type,
    capacity: '',
    resource_ids: [],
    location_ar: '',
    location_en: '',
    status: 'available',
    notes_ar: '',
    notes_en: '',
  }
}

export const useRoomsStore = defineStore('rooms', () => {
  const rooms = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const roomsCount = computed(() => rooms.value.length)
  const availableRoomsCount = computed(
    () => rooms.value.filter((room) => room.status === 'available').length,
  )
  const unavailableRoomsCount = computed(() => roomsCount.value - availableRoomsCount.value)

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      rooms.value = await roomsService.getRooms()
      initialized.value = true
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value) return Promise.resolve(true)
    if (!loadPromise) loadPromise = refresh().finally(() => (loadPromise = null))
    return loadPromise
  }

  function resetCache() {
    rooms.value = []
    initialized.value = false
    loadError.value = false
  }

  function buildDraftFromRoom(room) {
    return {
      name_ar: room.name_ar ?? '',
      name_en: room.name_en ?? '',
      type: room.type ?? '',
      // '' is a real choice here: a room shared by every college.
      faculty_id: room.faculty_id ?? '',
      capacity: room.capacity ?? '',
      resource_ids: Array.isArray(room.resource_ids) ? [...room.resource_ids] : [],
      location_ar: room.location_ar ?? '',
      location_en: room.location_en ?? '',
      status: room.status ?? 'available',
      notes_ar: room.notes_ar ?? '',
      notes_en: room.notes_en ?? '',
    }
  }

  /** The draft as the API expects it, or null when it is not complete. */
  function normalizeDraft(draft) {
    const nameAr = draft.name_ar?.trim() || ''
    const nameEn = draft.name_en?.trim() || ''
    const type = draft.type?.trim() || ''
    const status = draft.status?.trim() || ''
    const capacity = Number(draft.capacity)

    if (!nameAr || !nameEn) return null
    if (!ROOM_TYPES.includes(type)) return null
    if (!ROOM_STATUSES.includes(status)) return null
    if (!Number.isInteger(capacity) || capacity < 1) return null

    return {
      name_ar: nameAr,
      name_en: nameEn,
      type,
      // Sent as null rather than omitted, so clearing a room's college is a
      // change the server carries out instead of one it ignores.
      faculty_id: draft.faculty_id?.trim() || null,
      capacity,
      resource_ids: Array.isArray(draft.resource_ids) ? draft.resource_ids : [],
      location_ar: draft.location_ar?.trim() || '',
      location_en: draft.location_en?.trim() || '',
      status,
      notes_ar: draft.notes_ar?.trim() || '',
      notes_en: draft.notes_en?.trim() || '',
    }
  }

  async function createRoomFromDraft(draft) {
    const normalized = normalizeDraft(draft)
    if (!normalized) return false
    const created = await roomsService.createRoom(normalized)
    rooms.value = [...rooms.value, created]
    return created
  }

  async function updateRoomFromDraft(roomId, draft) {
    const normalized = normalizeDraft(draft)
    if (!normalized) return false
    const updated = await roomsService.updateRoom(roomId, normalized)
    rooms.value = rooms.value.map((item) => (item.id === roomId ? updated : item))
    return updated
  }

  /** Throws the API error on failure; the caller turns it into a message. */
  async function saveRoom(id, draft) {
    return id ? updateRoomFromDraft(id, draft) : createRoomFromDraft(draft)
  }

  async function deleteRoom(roomId) {
    await roomsService.deleteRoom(roomId)
    rooms.value = rooms.value.filter((item) => item.id !== roomId)
    return true
  }

  return {
    rooms,
    initialized,
    loading,
    loadError,
    roomsCount,
    availableRoomsCount,
    unavailableRoomsCount,
    refresh,
    ensureInitialized,
    resetCache,
    createEmptyDraft,
    buildDraftFromRoom,
    createRoomFromDraft,
    updateRoomFromDraft,
    saveRoom,
    deleteRoom,
  }
})

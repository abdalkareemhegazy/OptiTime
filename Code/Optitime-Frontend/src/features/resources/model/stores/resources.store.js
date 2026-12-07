import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { resourcesService } from '@/features/resources/api/resources.service'
import { RESOURCE_STATUSES } from '@/features/resources/lib/resourceInventory'

function createEmptyDraft() {
  return {
    name_ar: '',
    name_en: '',
    type: '',
    quantity: '',
    location_ar: '',
    location_en: '',
    status: 'available',
    notes_ar: '',
    notes_en: '',
    room_ids: [],
  }
}

export const useResourcesStore = defineStore('resources', () => {
  const resources = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const resourcesCount = computed(() => resources.value.length)
  const availableResourcesCount = computed(
    () => resources.value.filter((resource) => resource.status === 'available').length,
  )
  const unavailableResourcesCount = computed(
    () => resourcesCount.value - availableResourcesCount.value,
  )

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      resources.value = await resourcesService.getResources()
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
    resources.value = []
    initialized.value = false
    loadError.value = false
  }

  function buildDraftFromResource(resource) {
    return {
      name_ar: resource.name_ar ?? '',
      name_en: resource.name_en ?? '',
      type: resource.type ?? '',
      // '' is a real choice: equipment held by the central store.
      faculty_id: resource.faculty_id ?? '',
      quantity: resource.quantity ?? '',
      location_ar: resource.location_ar ?? '',
      location_en: resource.location_en ?? '',
      status: resource.status ?? 'available',
      notes_ar: resource.notes_ar ?? '',
      notes_en: resource.notes_en ?? '',
      room_ids: Array.isArray(resource.room_ids) ? [...resource.room_ids] : [],
    }
  }

  /** The draft as the API expects it, or null when it is not complete. */
  function normalizeDraft(draft) {
    const nameAr = draft.name_ar?.trim() || ''
    const nameEn = draft.name_en?.trim() || ''
    const type = draft.type?.trim().toLowerCase() || ''
    const status = draft.status?.trim() || ''
    const quantity = Number(draft.quantity)

    if (!nameAr || !nameEn || !type) return null
    if (!Number.isInteger(quantity) || quantity < 0) return null
    if (!RESOURCE_STATUSES.includes(status)) return null

    return {
      name_ar: nameAr,
      name_en: nameEn,
      type,
      // Null rather than omitted, so returning equipment to the central store
      // is a change the server carries out instead of one it ignores.
      faculty_id: draft.faculty_id?.trim() || null,
      quantity,
      location_ar: draft.location_ar?.trim() || '',
      location_en: draft.location_en?.trim() || '',
      status,
      notes_ar: draft.notes_ar?.trim() || '',
      notes_en: draft.notes_en?.trim() || '',
      room_ids: Array.isArray(draft.room_ids) ? draft.room_ids : [],
    }
  }

  /**
   * Used by the rooms page to add equipment without leaving the room panel.
   * Returns false when the draft is incomplete; throws what the API said.
   */
  async function createResourceFromDraft(draft) {
    const normalized = normalizeDraft(draft)
    if (!normalized) return false
    const created = await resourcesService.createResource(normalized)
    resources.value = [...resources.value, created]
    return created
  }

  async function updateResourceFromDraft(resourceId, draft) {
    const normalized = normalizeDraft(draft)
    if (!normalized) return false
    const updated = await resourcesService.updateResource(resourceId, normalized)
    resources.value = resources.value.map((item) => (item.id === resourceId ? updated : item))
    return updated
  }

  /** Throws the API error on failure; the caller turns it into a message. */
  async function saveResource(id, draft) {
    return id ? updateResourceFromDraft(id, draft) : createResourceFromDraft(draft)
  }

  async function deleteResource(resourceId) {
    await resourcesService.deleteResource(resourceId)
    resources.value = resources.value.filter((item) => item.id !== resourceId)
    return true
  }

  return {
    resources,
    initialized,
    loading,
    loadError,
    resourcesCount,
    availableResourcesCount,
    unavailableResourcesCount,
    refresh,
    ensureInitialized,
    resetCache,
    createEmptyDraft,
    buildDraftFromResource,
    createResourceFromDraft,
    updateResourceFromDraft,
    saveResource,
    deleteResource,
  }
})

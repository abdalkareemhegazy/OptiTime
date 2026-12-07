import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'
import {
  buildResourceIndex,
  decorateRoom,
  directoryTotals,
  filterRooms,
  typeOptions,
} from '@/features/rooms/lib/roomDirectory'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { facultyGroups, inFaculty } from '@/lib/facultyGroups'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useRoomsManagementPage() {
  const store = useRoomsStore()
  const resourcesStore = useResourcesStore()
  const organizationStore = useOrganizationStore()
  const authStore = useAuthStore()
  const { locale, t } = useI18n()
  const { rooms, initialized, loading, loadError } = storeToRefs(store)
  const { resources } = storeToRefs(resourcesStore)

  store.ensureInitialized()
  // The equipment fitted in each room is named from the resources catalogue.
  resourcesStore.ensureInitialized()
  // And the colleges the rooms are divided between.
  if (authStore.hasPermission('faculties.view')) organizationStore.ensureInitialized()

  const can = {
    view: computed(() => authStore.hasPermission('rooms.view')),
    create: computed(() => authStore.hasPermission('rooms.create')),
    update: computed(() => authStore.hasPermission('rooms.update')),
    delete: computed(() => authStore.hasPermission('rooms.delete')),
    createResource: computed(() => authStore.hasPermission('resources.create')),
  }

  const resourceIndex = computed(() => buildResourceIndex(resources.value, locale.value))

  // Without permission there is nothing to show, and the counts must agree with
  // the list rather than reporting rooms the table refuses to render.
  const views = computed(() =>
    can.view.value
      ? rooms.value.map((row) =>
          decorateRoom(row, { locale: locale.value, resourceIndex: resourceIndex.value }),
        )
      : [],
  )

  /**
   * The college being looked at. '' is the gateway itself: no college picked
   * yet, so the page offers the boxes instead of a list.
   */
  const facultyId = ref('')

  const faculties = computed(() => organizationStore.faculties ?? [])
  const canGroupByFaculty = computed(
    () =>
      can.view.value &&
      faculties.value.length > 0 &&
      // Boxes that are all empty are a dead end: with nothing to group, the
      // page goes straight to the list, whose empty state explains what to do.
      views.value.length > 0 &&
      authStore.hasPermission('faculties.view'),
  )

  const groups = computed(() =>
    facultyGroups(views.value, faculties.value, {
      locale: locale.value,
      sharedName: t('common.faculty.shared'),
      countIf: (view) => view.isLab,
    }),
  )

  /** Rooms of the chosen college, before the search and filter boxes apply. */
  const inScope = computed(() => inFaculty(views.value, facultyId.value))

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const status = ref('all') // all | available | maintenance | unavailable
  const type = ref('')
  const usage = ref('all') // all | busy | free | empty | blocked
  const sort = ref('name')

  const visible = computed(() =>
    filterRooms(inScope.value, {
      query: search.value,
      status: status.value,
      type: type.value,
      usage: usage.value,
      sort: sort.value,
    }),
  )

  // The headline numbers describe what is on screen, so a college's page does
  // not report the whole campus back at it.
  const totals = computed(() => directoryTotals(inScope.value))
  const types = computed(() => typeOptions(inScope.value))
  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      status.value !== 'all' ||
      usage.value !== 'all' ||
      Boolean(type.value),
  )

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    usage.value = 'all'
    type.value = ''
  }

  return {
    initialized,
    loading,
    loadError,
    facultyId,
    faculties,
    canGroupByFaculty,
    groups,
    inScope,
    refresh: store.refresh,
    rooms,
    resources,
    resourceIndex,
    views,
    visible,
    totals,
    types,
    search,
    status,
    type,
    usage,
    sort,
    filtered,
    clearFilters,
    can,
  }
}

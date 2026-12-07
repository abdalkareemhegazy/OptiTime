import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  buildRoomIndex,
  decorateResource,
  filterResources,
  inventoryTotals,
  typeOptions,
} from '@/features/resources/lib/resourceInventory'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { facultyGroups, inFaculty } from '@/lib/facultyGroups'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useAuthStore } from '@/store/auth.store'

export function useResourcesManagementPage() {
  const store = useResourcesStore()
  const roomsStore = useRoomsStore()
  const organizationStore = useOrganizationStore()
  const authStore = useAuthStore()
  const { locale, t } = useI18n()
  const { resources, initialized, loading, loadError } = storeToRefs(store)
  const { rooms } = storeToRefs(roomsStore)

  const can = {
    create: computed(() => authStore.hasPermission('resources.create')),
    update: computed(() => authStore.hasPermission('resources.update')),
    delete: computed(() => authStore.hasPermission('resources.delete')),
    viewRooms: computed(() => authStore.hasPermission('rooms.view')),
  }

  store.ensureInitialized()
  // The rooms name where every unit of this equipment is installed — but the
  // coordinator, who keeps the equipment, holds no `rooms.view`, and this was
  // asked for unconditionally: a request that could only ever be refused.
  if (can.viewRooms.value) roomsStore.ensureInitialized()
  // The colleges the equipment is divided between.
  if (authStore.hasPermission('faculties.view')) organizationStore.ensureInitialized()

  const roomIndex = computed(() => buildRoomIndex(rooms.value, locale.value))

  const views = computed(() =>
    resources.value.map((row) =>
      decorateResource(row, { locale: locale.value, roomIndex: roomIndex.value }),
    ),
  )

  /** '' is the gateway: no college picked, so the boxes stand in for the list. */
  const facultyId = ref('')

  const faculties = computed(() => organizationStore.faculties ?? [])
  const canGroupByFaculty = computed(
    () =>
      faculties.value.length > 0 &&
      // Nothing to group means nothing to choose between.
      views.value.length > 0 &&
      authStore.hasPermission('faculties.view'),
  )

  const groups = computed(() =>
    facultyGroups(views.value, faculties.value, {
      locale: locale.value,
      sharedName: t('common.faculty.shared'),
      countIf: (view) => view.status !== 'available',
    }),
  )

  const inScope = computed(() => inFaculty(views.value, facultyId.value))

  const search = ref('')
  const status = ref('all') // all | available | maintenance | unavailable
  const stock = ref('all') // all | spare | full | idle | problem
  const type = ref('')
  const sort = ref('name')

  const visible = computed(() =>
    filterResources(inScope.value, {
      query: search.value,
      status: status.value,
      stock: stock.value,
      type: type.value,
      sort: sort.value,
    }),
  )

  // What is on screen, not the whole store.
  const totals = computed(() => inventoryTotals(inScope.value))
  const types = computed(() => typeOptions(inScope.value))
  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      status.value !== 'all' ||
      stock.value !== 'all' ||
      Boolean(type.value),
  )

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    stock.value = 'all'
    type.value = ''
  }

  return {
    initialized,
    facultyId,
    faculties,
    canGroupByFaculty,
    groups,
    inScope,
    loading,
    loadError,
    refresh: store.refresh,
    resources,
    rooms,
    roomIndex,
    views,
    visible,
    totals,
    types,
    search,
    status,
    stock,
    type,
    sort,
    filtered,
    clearFilters,
    can,
  }
}

<template>
  <RegisterWait v-if="!store.initialized" :rows="6" />

  <AppEmpty
    v-else-if="store.loadError && !views.length"
    error
    icon="bi bi-wifi-off"
    :text="t(`${KEY}.errorText`)"
    :title="t(`${KEY}.errorTitle`)"
  >
    <AppButton icon="bi bi-arrow-clockwise" :loading="store.loading" @click="store.refresh()">
      {{ t(`${KEY}.retry`) }}
    </AppButton>
  </AppEmpty>

  <PlacesPlan v-else-if="shown.side === 'plan' && (places.length || can.campus.create.value)" />

  <AppEmpty
    v-else-if="!groups.length"
    :icon="narrowed ? 'bi bi-search' : KIND_ICONS[about === 'rooms' ? 'room' : 'building']"
    :text="t(`${KEY}.${narrowed ? 'searchText' : `none.${about}Text`}`)"
    :title="t(`${KEY}.${narrowed ? 'searchTitle' : `none.${about}`}`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="(phone ? CARDS : TABLES)[shown.side]"
      v-bind="adding"
      :groups="pageGroups"
      :open-key="shown.open"
      @open="toggle"
    />
    <AppPagination
      class="ot-register__pages"
      :from="from"
      :page="page"
      :page-size="pageSize"
      :to="to"
      :total="total"
      @update:page="turn"
      @update:page-size="setPageSize"
    />
  </template>
</template>

<script setup>
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import PlacesPlan from '@/features/rooms/ui/components/plan/PlacesPlan.vue'
import PlacesCards from '@/features/rooms/ui/components/register/PlacesCards.vue'
import PlacesTable from '@/features/rooms/ui/components/register/PlacesTable.vue'
import RoomsCards from '@/features/rooms/ui/components/register/RoomsCards.vue'
import RoomsTable from '@/features/rooms/ui/components/register/RoomsTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/**
 * The side shown: the whole place drawn, or a page at a time of the rooms
 * under their buildings or the buildings under their campuses; a table on a
 * desk, short cards on a phone.
 */
const KEY = 'pages.roomsManagement.empty'
const TABLES = { rooms: RoomsTable, places: PlacesTable }
const CARDS = { rooms: RoomsCards, places: PlacesCards }

const { t } = useI18n()
const { store, can, views, places, groups, shown, about, asked, narrowed, clear, toggle } =
  usePlaces()
const desk = usePlacesDesk()
const phone = useMedia('(max-width: 720px)')

/** What only the rooms have: a press under each building for a new one in it. */
const adding = computed(() =>
  shown.side === 'rooms'
    ? {
        canCreate: can.room.create.value,
        onCreate: (building) => desk.editor.openCreate('room', { building_id: building }),
      }
    : {},
)

// One made from a list opens there, its row on the page shown: from its details another like it is made.
watch(
  () => desk.editor.kept,
  (one) => {
    if (shown.side !== 'plan' && !shown.open) shown.open = keyOf(one)
  },
)

const { page, pageSize, total, from, to, setPageSize, pageGroups, turn } = usePagedGroups(
  () => groups.value,
  { storageKey: 'places', asked, openId: () => shown.open.split(':')[1] ?? '' },
)
</script>

<template>
  <AppSidePanel
    :open="Boolean(view)"
    :icon="kept ? KIND_ICONS[kept.kind] : ''"
    :title="kept?.name ?? ''"
    :eyebrow="eyebrow"
    :close-label="t('common.actions.close')"
    @close="shown.open = ''"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <PlaceBadge :view="kept" />
    </template>

    <!-- One thing to read has no tabs to go between. -->
    <template v-if="tabs.length > 1" #tools>
      <AppTabs
        v-model="tab"
        flush
        :label="t(`${KEY}.tabs.label`)"
        :panel-id="panelId"
        :tabs="tabs"
      />
    </template>

    <div v-if="kept" :id="panelId" role="tabpanel">
      <Transition name="ot-swap" mode="out-in">
        <component
          :is="PARTS[tab] ?? ABOUT[kept.kind]"
          :key="`${tab} ${keyOf(kept)}`"
          :view="kept"
        />
      </Transition>
    </div>

    <template v-if="kept && can[kept.kind].update.value" #foot>
      <AppButton icon="bi bi-pencil" variant="primary" @click="desk.editor.openRow(kept, { part })">
        {{ t(`${KEY}.edit.${kept.kind}`) }}
      </AppButton>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import PlaceFacts from '@/features/rooms/ui/components/details/PlaceFacts.vue'
import PlaceUnder from '@/features/rooms/ui/components/details/PlaceUnder.vue'
import RoomFacts from '@/features/rooms/ui/components/details/RoomFacts.vue'
import RoomFeatures from '@/features/rooms/ui/components/details/RoomFeatures.vue'
import RoomUpkeep from '@/features/rooms/ui/components/details/RoomUpkeep.vue'
import RoomWeek from '@/features/rooms/ui/components/details/RoomWeek.vue'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'
import { localName } from '@/lib/names'
import { useKept } from '@/lib/useKept'

/**
 * A room, a building or a campus beside the register, a tab each: what it
 * is; a room's week, features and upkeep; what stands in a building or on a
 * campus, where one opens in its place and another is added. Those who only
 * read find everything here.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.details`
const ABOUT = { room: RoomFacts, building: PlaceFacts, campus: PlaceFacts }
const PARTS = { week: RoomWeek, features: RoomFeatures, upkeep: RoomUpkeep, under: PlaceUnder }
/** The tabs of each kind beyond what it is. */
const TABS = { room: ['week', 'features', 'upkeep'], building: ['under'], campus: ['under'] }
/** The part of its file a tab opens at. */
const FILE_PARTS = { features: 'features', week: 'use' }

const props = defineProps({ view: { type: Object, default: null } })

const { t } = useI18n()
const { can, shown, rooms, places } = usePlaces()
const desk = usePlacesDesk()
const panelId = useId()

const tab = ref('about')
const kept = useKept(() => props.view)
// Another row opened from this one starts at what it is.
watch(
  () => props.view && keyOf(props.view),
  (key) => key && (tab.value = 'about'),
)
const part = computed(() => (kept.value?.kind === 'room' ? (FILE_PARTS[tab.value] ?? '') : ''))

const eyebrow = computed(() => {
  const view = kept.value
  if (!view) return ''
  const above = view.kind === 'room' ? localName(view.building) : view.aboveName
  return [t(`${PAGE}.kinds.${view.kind}`), above].filter(Boolean).join(' · ')
})

/** How many each tab holds. */
const COUNTS = {
  features: (view) => view.features.length,
  upkeep: (view) => view.maintenance.length,
  under: (view) =>
    view.kind === 'campus'
      ? places.value.filter((place) => place.above?.id === view.id).length
      : rooms.value.filter((room) => room.branch === view.id).length,
}
/** A building's rooms are for those who may read them. */
const readable = (view) => (view.kind === 'building' && !can.room.view.value ? [] : TABS[view.kind])
const tabs = computed(() => {
  const view = kept.value
  if (!view) return []
  return [
    { key: 'about', label: t(`${KEY}.tabs.about`) },
    ...readable(view).map((key) => ({
      key,
      label: t(`${KEY}.tabs.${key === 'under' ? `under.${view.kind}` : key}`),
      count: COUNTS[key]?.(view),
      wrong:
        key === 'week' && view.lacks.includes('tooSmall') ? t(`${PAGE}.reasons.one.tooSmall`) : '',
    })),
  ]
})
</script>

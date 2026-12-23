<template>
  <div class="ot-about">
    <AppButton
      v-if="canAdd"
      class="ot-facts__press"
      icon="bi bi-plus-lg"
      size="small"
      variant="ghost"
      @click="desk.editor.openCreate(child, preset)"
    >
      {{ t(`${PAGE}.new.${child}`) }}
    </AppButton>

    <AppEmpty
      v-if="!rows.length"
      :icon="KIND_ICONS[child]"
      :text="t(`${KEY}.noneText.${view.kind}`)"
      :title="t(`${KEY}.none.${view.kind}`)"
    />
    <div v-else class="ot-list">
      <button
        v-for="row in rows"
        :key="row.id"
        type="button"
        class="ot-row is-link"
        @click="shown.open = keyOf(row)"
      >
        <span class="ot-row__mark" aria-hidden="true">
          <i :class="row.kind === 'room' ? row.icon : KIND_ICONS.building"></i>
        </span>
        <span class="ot-row__body">
          <span class="ot-row__title">{{ row.name }}</span>
          <span class="ot-row__meta">
            <span dir="ltr">{{ row.code }}</span> · {{ line(row) }}
          </span>
        </span>
        <span class="ot-row__end">
          <PlaceBadge :view="row" />
          <i class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
        </span>
      </button>
    </div>

    <section v-if="loose.length" class="loose">
      <h3 class="ot-form__title">{{ counted(`${KEY}.loose`, loose.length) }}</h3>
      <p class="ot-about__hint">{{ t(`${KEY}.looseHint`) }}</p>
      <div class="ot-list">
        <div v-for="room in loose" :key="room.id" class="ot-row">
          <span class="ot-row__mark" aria-hidden="true"><i :class="room.icon"></i></span>
          <span class="ot-row__body">
            <span class="ot-row__title">{{ room.name }}</span>
            <span class="ot-row__meta">
              <span dir="ltr">{{ room.code }}</span> · {{ line(room) }}
            </span>
          </span>
          <AppButton
            class="ot-row__end"
            icon="bi bi-box-arrow-in-down"
            :loading="desk.busy.value === keyOf(room)"
            size="small"
            @click="desk.move(room, { building_id: view.id }, view.name)"
          >
            {{ t(`${KEY}.place`) }}
          </AppButton>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'
import { compareCodes } from '@/lib/formats'

/**
 * What stands in a place: a campus's buildings, or a building's rooms, each
 * opening in its place, and another added in it from here. An open building
 * also takes in the rooms that are in no building yet, one press each.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.details.under`

const props = defineProps({ view: { type: Object, required: true } })

const { t, counted, kind, seats } = useRoomWords()
const { rooms: roomsIn } = usePlaceWords()
const { can, shown, rooms, places } = usePlaces()
const desk = usePlacesDesk()

const child = computed(() => (props.view.kind === 'campus' ? 'building' : 'room'))
const byCode = (a, b) => compareCodes(a.code, b.code)
const rows = computed(() =>
  props.view.kind === 'campus'
    ? places.value.filter((place) => place.above?.id === props.view.id)
    : rooms.value.filter((room) => room.branch === props.view.id).sort(byCode),
)
const preset = computed(() =>
  props.view.kind === 'campus' ? { campus_id: props.view.id } : { building_id: props.view.id },
)
/** A closed place takes nothing new in it. */
const canAdd = computed(() => props.view.isOpen && can[child.value].create.value)
const loose = computed(() =>
  props.view.kind === 'building' && props.view.isOpen && can.room.update.value
    ? rooms.value.filter((room) => room.branch === NO_BUILDING).sort(byCode)
    : [],
)

const line = (row) => (row.kind === 'room' ? `${kind(row)} · ${seats(row)}` : roomsIn(row))
</script>

<style scoped>
.loose {
  display: grid;
  gap: var(--ot-s-2);
  padding-block-start: var(--ot-s-3);
  border-block-start: 1px solid var(--ot-border);
}
</style>

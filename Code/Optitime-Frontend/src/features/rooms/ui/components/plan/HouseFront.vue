<template>
  <PlanFront
    :facts="facts"
    :faint="faint"
    :floors="floorsOf(place.row.floors_count, house.rooms)"
    :lifted="plan.carried.value?.view.id === place.id"
    :matches="matches"
    :place="place"
    :said="said"
    @click="open"
    @pointerdown="plan.carry($event, place)"
  >
    <PlaceBadge v-if="place.state !== 'ready'" :view="place" />
  </PlanFront>
</template>

<script setup>
import { computed } from 'vue'
import PlanFront from '@/components/plan/PlanFront.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'
import { factLine } from '@/lib/formats'
import { floorsOf } from '@/lib/plan/building'

/**
 * A building as it is seen from its campus, with how many rooms and seats
 * are in it. Pressed, the drawing goes into it; carried, it goes to another
 * campus.
 */
const KEY = 'pages.roomsManagement'

const props = defineProps({
  /** @type {import('vue').PropType<{ place: any, rooms: any[] }>} */
  house: { type: Object, required: true },
})

const { t, counted, rooms: roomsIn, seats } = usePlaceWords()
const { can, narrowed, toggle } = usePlaces()
const plan = usePlan()

const place = computed(() => props.house.place)

/* ---- Narrowed: how many of its rooms answer ---- */

const answering = computed(() => props.house.rooms.filter((room) => !plan.isFaint(room)).length)
const matches = computed(() =>
  narrowed.value && props.house.rooms.length
    ? counted(`${KEY}.plan.matches`, answering.value, { zero: true })
    : '',
)
const faint = computed(() =>
  props.house.rooms.length ? narrowed.value && !answering.value : plan.isFaint(place.value),
)

const high = computed(() => counted(`${KEY}.floors`, place.value.row.floors_count))
const facts = computed(() =>
  place.value.drawn && !props.house.rooms.length
    ? high.value
    : factLine([roomsIn(place.value), seats(place.value)]),
)
const said = computed(() =>
  factLine([
    t(`${KEY}.${can.room.view.value ? 'plan.enter' : 'openDetails'}`, { name: place.value.name }),
    high.value,
    facts.value,
    matches.value,
  ]),
)

/** Those who may not read the rooms have its details instead. */
const open = () => (can.room.view.value ? plan.go(place.value.id) : toggle(keyOf(place.value)))
</script>

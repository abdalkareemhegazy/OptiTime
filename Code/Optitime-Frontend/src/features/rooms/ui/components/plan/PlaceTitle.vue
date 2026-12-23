<template>
  <PlanTitle :code="view.code" :facts="facts" :icon="KIND_ICONS[view.kind]" :name="view.name">
    <template v-if="!view.drawn && view.state !== 'ready'" #badge>
      <PlaceBadge :view="view" />
    </template>
    <template v-if="!view.drawn" #default>
      <slot />
      <AppButton
        v-for="act in acts"
        :key="act.key"
        :aria-label="`${act.label}: ${view.name}`"
        :icon="act.icon"
        size="small"
        :variant="act.variant"
        @click="act.go()"
      >
        {{ act.label }}
      </AppButton>
    </template>
  </PlanTitle>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import PlanTitle from '@/components/plan/PlanTitle.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'
import { factLine } from '@/lib/formats'

/** A campus's or a building's name on the drawing, what it holds, and what may be done to it. */
const KEY = 'pages.roomsManagement'

const props = defineProps({ view: { type: Object, required: true } })

const { t, counted, under, rooms, seats } = usePlaceWords()
const { shown, places } = usePlaces()
const plan = usePlan()
const { can, desk } = plan

const facts = computed(() => {
  const { view } = props
  const floors =
    view.kind === 'building' ? counted(`${KEY}.floors`, view.row.floors_count) : under(view)
  return factLine([
    view.kind === 'building' ? view.aboveName : '',
    floors,
    ...(view.row.rooms_count ? [rooms(view), seats(view)] : []),
  ])
})

/** A building may be put on another campus, where there is another one open. */
const moves = computed(
  () =>
    props.view.kind === 'building' &&
    places.value.some(
      (place) => place.kind === 'campus' && place.isOpen && place.id !== props.view.above?.id,
    ),
)

const acts = computed(() => {
  const { view } = props
  const may = can[view.kind]
  return [
    { key: 'details', icon: 'bi bi-card-text', go: () => (shown.open = keyOf(view)) },
    may.update.value && { key: 'edit', icon: 'bi bi-pencil', go: () => plan.redraw(view) },
    may.update.value &&
      moves.value && { key: 'move', icon: 'bi bi-arrows-move', go: () => plan.pickUp(view) },
    may.delete.value && {
      key: 'delete',
      icon: 'bi bi-trash3',
      variant: 'danger',
      go: () => desk.askDelete(view),
    },
  ]
    .filter(Boolean)
    .map((act) => ({ variant: 'ghost', ...act, label: t(`${KEY}.plan.acts.${act.key}`) }))
})
</script>

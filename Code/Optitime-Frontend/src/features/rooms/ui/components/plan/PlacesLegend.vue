<template>
  <PlanLegend :hint="hint" :label="t(`${KEY}.plan.key`)" :marks="marks" :windows="windows" />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PlanLegend from '@/components/plan/PlanLegend.vue'
import { ROOM_TYPES, iconForType } from '@/features/rooms/lib/roomDirectory'
import { ROOM_STATES } from '@/features/rooms/lib/roomView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlan } from '@/features/rooms/model/composables/usePlan'

/**
 * Over the drawing: what a press on it does here, or what narrowing has done
 * to it; what a room's ink says and how far it is filled, and the marks of
 * the kinds in the building gone into.
 */
const KEY = 'pages.roomsManagement'
const HINT = `${KEY}.plan.hint`

const { t } = useI18n()
const { narrowed, visible } = usePlaces()
const { can, drags, house } = usePlan()

const hint = computed(() => {
  if (narrowed.value) return t(`${HINT}.${visible.value.length ? 'narrowed' : 'nothing'}`)
  if (!can.room.view.value) return t(`${HINT}.places`)
  const [here, draws, moves] = house.value
    ? ['house', can.room.create.value || can.room.update.value, can.room.update.value]
    : ['site', can.campus.create.value || can.building.create.value, can.building.update.value]
  const press = t(`${HINT}.${here}${draws ? 'Draws' : ''}`)
  return drags.value && moves ? `${press} ${t(`${HINT}.${here}Drags`)}` : press
})

const windows = computed(() =>
  can.room.view.value
    ? [
        ...ROOM_STATES.map((state) => ({ state, label: t(`${KEY}.states.rooms.${state}`) })),
        { state: 'ready', use: 60, label: t(`${KEY}.plan.use`) },
      ]
    : [],
)
const marks = computed(() =>
  ROOM_TYPES.filter((type) => house.value?.rooms.some((room) => room.type === type)).map(
    (type) => ({ icon: iconForType(type), label: t(`${KEY}.types.${type}`) }),
  ),
)
</script>

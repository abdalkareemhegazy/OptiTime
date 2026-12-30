<template>
  <div v-if="room" class="chosen">
    <DockHead :icon="room.icon">
      <template #title>
        {{ room.name }}
        <span class="ot-code" dir="ltr">{{ room.code }}</span>
        <PlaceBadge :view="room" />
      </template>
      <span class="ot-card__facts">
        <span v-for="fact in facts" :key="fact">{{ fact }}</span>
      </span>
      <template #end>
        <AppButton
          :aria-label="t(`${KEY}.close`)"
          icon="bi bi-x-lg"
          size="small"
          variant="quiet"
          @click="plan.choose(room)"
        />
      </template>
    </DockHead>

    <div class="chosen__acts">
      <AppButton
        v-for="act in acts"
        :key="act.key"
        :aria-label="`${act.label}: ${room.name}`"
        :icon="act.icon"
        :loading="act.waits && desk.busy.value === keyOf(room)"
        size="small"
        :variant="act.variant ?? 'ghost'"
        @click="act.go()"
      >
        {{ act.label }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import DockHead from '@/components/register/DockHead.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import PlaceBadge from '@/features/rooms/ui/components/register/PlaceBadge.vue'

/** The room chosen on the drawing: what it is, and everything that may be done to it from there. */
const PLAN = 'pages.roomsManagement.plan'
const KEY = `${PLAN}.dock`
const DETAILS = 'pages.roomsManagement.details'

const { t, kind, owner, seats, week, left, spot } = useRoomWords()
const { shown } = usePlaces()
const plan = usePlan()
const { can, desk, before } = plan

const room = computed(() => plan.chosen.value)
const facts = computed(() =>
  [kind, seats, owner, week, left].map((say) => say(room.value)).filter(Boolean),
)

const acts = computed(() => {
  const one = room.value
  const { create, update } = can.room
  const was = before.value?.id === one.id ? before.value : null
  return [
    was && {
      key: 'back',
      icon: 'bi bi-arrow-counterclockwise',
      label: was.house
        ? t(`${KEY}.putBack`, { place: spot(was.house, was.floor, one.branch) })
        : t(`${KEY}.putOut`),
      variant: 'primary',
      go: () => plan.putBack(one),
    },
    {
      key: 'details',
      icon: 'bi bi-card-text',
      label: t(`${PLAN}.acts.details`),
      go: () => (shown.open = keyOf(one)),
    },
    update.value && {
      key: 'edit',
      icon: 'bi bi-pencil',
      label: t(`${PLAN}.acts.edit`),
      go: () => plan.redraw(one),
    },
    update.value && {
      key: 'move',
      icon: 'bi bi-arrows-move',
      label: t(`${PLAN}.acts.move`),
      go: () => plan.pickUp(one),
    },
    create.value && {
      key: 'like',
      icon: 'bi bi-copy',
      label: t(`${DETAILS}.like`),
      go: () => plan.drawLike(one),
    },
    update.value && {
      key: 'open',
      icon: one.isOpen ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise',
      label: t(`${DETAILS}.${one.isOpen ? 'close' : 'reopen'}.room`),
      waits: true,
      go: () => desk.setOpen(one, !one.isOpen),
    },
    can.room.delete.value && {
      key: 'delete',
      icon: 'bi bi-trash3',
      label: t(`${PLAN}.acts.delete`),
      variant: 'danger',
      go: () => desk.askDelete(one),
    },
  ].filter(Boolean)
})
</script>

<style scoped>
.chosen {
  display: grid;
  gap: var(--ot-s-3);
}

.chosen__acts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

/* On a phone each line of presses is filled, their words whole. */
@container register (max-width: 560px) {
  .chosen__acts > * {
    flex: 1 1 auto;
  }
}
</style>

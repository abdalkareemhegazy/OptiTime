<template>
  <section class="loose" :aria-label="title">
    <header>
      <h3 class="loose__title">{{ title }}</h3>
      <p v-if="plan.can.room.update.value" class="loose__hint">
        {{ t(`pages.roomsManagement.plan.${plan.drags.value ? 'looseDrags' : 'looseHint'}`) }}
      </p>
    </header>
    <PlanCells>
      <RoomCell v-for="room in rooms" :key="room.id" :view="room" />
    </PlanCells>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import PlanCells from '@/components/plan/PlanCells.vue'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import RoomCell from '@/features/rooms/ui/components/plan/RoomCell.vue'

/** The rooms in no building, over the drawing until each is put on its floor. */
const props = defineProps({ rooms: { type: Array, required: true } })

const { t, counted } = useRoomWords()
const plan = usePlan()
const title = computed(() =>
  counted('pages.roomsManagement.details.under.loose', props.rooms.length),
)
</script>

<style scoped>
.loose {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
  padding: var(--ot-s-4);
  border: 1px dashed var(--ot-danger);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.loose__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.loose__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}
</style>

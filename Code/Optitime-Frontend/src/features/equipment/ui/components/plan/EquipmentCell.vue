<template>
  <PlanCell
    :id="room.id"
    :chosen="plan.chosen.value?.key === key"
    :door="doorOf(room.code, room.building?.code ?? '')"
    :drop-key="key"
    :faint="look.faint"
    :said="look.title"
    :span="spanOf(room.capacity)"
    :state="look.state"
    :target="plan.takes(key)"
    :use="look.use"
    @click="plan.choose(key)"
  >
    <template #mark>
      <Transition name="count" mode="out-in">
        <b v-if="hold.count" :key="hold.count" class="count">{{ number(hold.count) }}</b>
      </Transition>
    </template>
    <span v-if="hold.count" class="kinds" aria-hidden="true">
      <i v-for="icon in icons" :key="icon" :class="icon"></i>
    </span>
    <template v-else>{{ t('pages.equipment.plan.empty') }}</template>
  </PlanCell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PlanCell from '@/components/plan/PlanCell.vue'
import { roomKey } from '@/features/equipment/lib/equipmentSite'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { number } from '@/lib/formats'
import { doorOf, spanOf } from '@/lib/plan/building'

/**
 * A room on its floor, with how many devices are in it and the marks of what
 * they are, filled the higher the more there are. Pressed, it says what is in
 * it; what is in the hand may be put there.
 */
/** The marks there is room for: those of the most. */
const MARKS = 4

const props = defineProps({ room: { type: Object, required: true } })

const { t } = useI18n()
const plan = useEquipmentPlan()

const key = computed(() => roomKey(props.room.id))
const hold = computed(() => plan.held.value(key.value))
const look = computed(() => plan.lookOf(props.room))
const icons = computed(() =>
  [...new Set(hold.value.kinds.map((kind) => kind.icon))].slice(0, MARKS),
)
</script>

<style scoped>
.count {
  font: 700 var(--ot-t-sm) / 1 var(--ot-font-en);
  color: var(--tone);
}

.kinds {
  display: flex;
  gap: var(--ot-s-1);
  font-size: var(--ot-t-xs);
}

/* Another number where one was: it comes up as the old one goes. */
.count-enter-active,
.count-leave-active {
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.count-enter-from {
  opacity: 0;
  transform: translateY(0.5em) scale(1.2);
}

.count-leave-to {
  opacity: 0;
  transform: translateY(-0.5em);
}
</style>

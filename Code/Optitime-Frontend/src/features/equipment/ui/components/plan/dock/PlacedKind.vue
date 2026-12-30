<template>
  <AppLine :open="open" @toggle="emit('toggle')">
    <template #before>
      <component
        :is="goes ? 'button' : 'span'"
        class="grip"
        v-bind="goes && grip"
        v-on="goes ? { click: () => plan.pickUp(batch), pointerdown: take } : {}"
      >
        <i :class="kind.icon" aria-hidden="true"></i>{{ number(kind.count) }}
      </component>
    </template>

    <span class="ot-line__said">
      <b>{{ kind.name }}</b>
      <small>{{ condition(kind) }}</small>
    </span>

    <template #more>
      <UnitActs class="acts" :units="kind.units">
        <AppButton
          :icon="one ? 'bi bi-card-text' : 'bi bi-list-ul'"
          size="small"
          variant="quiet"
          @click="one ? openUnit(one) : show('units', asOnList)"
        >
          {{ t(`${KEY}.${one ? 'details' : 'each'}`) }}
        </AppButton>
      </UnitActs>
    </template>
  </AppLine>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import { STORE } from '@/features/equipment/lib/unitView'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import UnitActs from '@/features/equipment/ui/components/acts/UnitActs.vue'
import { number } from '@/lib/formats'

/**
 * A kind in the place chosen: how many of it are there, held by the hand to
 * be put somewhere else, and whether they work; the line opens on everything
 * that may be done to them.
 */
const KEY = 'pages.equipment.plan.dock'

const props = defineProps({
  kind: { type: Object, required: true },
  /** The place it is in, by its key. */
  from: { type: String, required: true },
  open: { type: Boolean, default: false },
})
const emit = defineEmits(['toggle'])

const { t, condition } = useEquipmentWords()
const { can, show, open: openUnit } = useEquipment()
const plan = useEquipmentPlan()

const one = computed(() => (props.kind.count === 1 ? props.kind.units[0] : null))
const asOnList = computed(() => {
  const { room } = props.kind.units[0]
  return { kind: props.kind.id, ...(room ? { room: room.id } : { branch: STORE }) }
})

/* ---- Taken by the hand ---- */

const batch = computed(() => plan.batchOf(props.kind.units, props.from))
const goes = computed(() => can.update.value && batch.value.units.length > 0)
const grip = computed(() => ({
  type: 'button',
  'aria-label': t(`${KEY}.take`, { name: props.kind.name }),
  title: t(`${KEY}.${plan.drags.value ? 'takeDrags' : 'takeHint'}`),
}))
const take = (event) => plan.carry(event, batch.value)
</script>

<style scoped>
.grip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--ot-s-2);
  min-inline-size: 4.25rem;
  block-size: var(--ot-control);
  padding-inline: var(--ot-s-2);
  border: 1px solid transparent;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, var(--ot-surface));
  font: 700 var(--ot-t-sm) / 1 var(--ot-font-en);
  color: var(--ot-text);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-out);
}

.grip i {
  color: var(--ot-brand-500);
}

button.grip {
  border-color: color-mix(in srgb, var(--ot-brand-500) 40%, var(--ot-surface));
  cursor: grab;
  user-select: none;
}

button.grip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) {
  button.grip:hover {
    border-color: var(--ot-brand-600);
    box-shadow: var(--ot-shadow-md);
    transform: translateY(-1px);
  }
}

.acts {
  grid-column: 1 / -1;
}
</style>

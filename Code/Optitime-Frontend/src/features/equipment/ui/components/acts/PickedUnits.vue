<template>
  <RegisterDock :label="t(`${KEY}.label`)" :part="units.length ? 'picked' : ''">
    <div v-if="kept" class="picked">
      <DockHead icon="bi bi-check2-square">
        <template #title>{{ counted(`${KEY}.title`, kept.length) }}</template>
        {{ of }}
        <template #end>
          <AppButton
            :aria-label="t(`${KEY}.none`)"
            icon="bi bi-x-lg"
            size="small"
            variant="quiet"
            @click="none()"
          />
        </template>
      </DockHead>
      <UnitActs :units="kept" @done="none()">
        <AppButton v-if="kept.length < visible.length" size="small" variant="quiet" @click="all()">
          {{ t(`${KEY}.all`, { devices: devices(visible.length) }) }}
        </AppButton>
      </UnitActs>
    </div>
  </RegisterDock>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import DockHead from '@/components/register/DockHead.vue'
import RegisterDock from '@/components/register/RegisterDock.vue'
import { kindsOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { usePickedUnits } from '@/features/equipment/model/composables/usePickedUnits'
import UnitActs from '@/features/equipment/ui/components/acts/UnitActs.vue'
import { listFormat } from '@/lib/formats'
import { useKept } from '@/lib/useKept'

/**
 * The units ticked on the list, in a card at its foot: how many and of which
 * kinds, and everything that may be done to them at once. What was done, the
 * ticks are taken off; lent ones stay ticked for the paper signed for them.
 */
const KEY = 'pages.equipment.picked'
/** Kinds called by their names; the rest are counted. */
const NAMED = 3

const { t, locale, counted, devices } = useEquipmentWords()
const { visible } = useEquipment()
const { units, all, none } = usePickedUnits()
const kept = useKept(() => (units.value.length ? units.value : null))

const of = computed(() => {
  const kinds = kindsOf(kept.value)
  const rest = kinds.length - NAMED
  return listFormat(locale.value).format([
    ...kinds.slice(0, NAMED).map((kind) => kind.name),
    ...(rest > 0 ? [counted(`${KEY}.otherKinds`, rest)] : []),
  ])
})
</script>

<style scoped>
.picked {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
}
</style>

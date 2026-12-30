<template>
  <div v-if="batch" class="moving">
    <DockHead :icon="batch.units[0].icon">
      <template #title>{{ t(`${KEY}.moves`, { what: batchName(batch) }) }}</template>
      {{ t(`${KEY}.movesHint.${plan.house.value ? 'inside' : 'outside'}`) }}
    </DockHead>
    <div class="ot-presses">
      <AppButton
        v-if="toStore"
        icon="bi bi-archive"
        size="small"
        variant="ghost"
        @click="plan.putDown(toStore.key)"
      >
        {{ t(`${KEY}.toStore`, { name: toStore.name }) }}
      </AppButton>
      <AppButton icon="bi bi-x-lg" size="small" @click="plan.cancel()">
        {{ t(`${KEY}.movesCancel`) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import DockHead from '@/components/register/DockHead.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useKept } from '@/lib/useKept'

/** What was picked up, and where it may be put: a room pressed on the drawing, or its store. */
const KEY = 'pages.equipment.plan.dock'

const { t, batchName } = useEquipmentWords()
const plan = useEquipmentPlan()
const batch = useKept(() => plan.moving.value)
const toStore = computed(() => plan.stores.value.find((one) => plan.takes(one.key)))
</script>

<style scoped>
.moving {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: var(--ot-s-3);
}

@container register (max-width: 560px) {
  .moving {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>

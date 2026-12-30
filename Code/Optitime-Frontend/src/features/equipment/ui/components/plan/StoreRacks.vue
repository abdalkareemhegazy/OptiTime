<template>
  <section v-if="stores.length" class="stores" :aria-label="t(`${KEY}.stores`)">
    <PlanTitle :facts="t(`${KEY}.storesText`)" icon="bi bi-archive" :name="t(`${KEY}.stores`)" />
    <div class="stores__racks">
      <StoreRack v-for="(one, at) in stores" :key="one.key" :store="one" :style="{ '--i': at }" />
    </div>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import PlanTitle from '@/components/plan/PlanTitle.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import StoreRack from '@/features/equipment/ui/components/plan/StoreRack.vue'

/** What is in no room, on the shelves of its owner's store: one rack for each owner. */
const KEY = 'pages.equipment.plan'

const { t } = useI18n()
const { stores } = useEquipmentPlan()
</script>

<style scoped>
.stores {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 72%, transparent);
}

.stores__racks {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
  gap: var(--ot-s-4);
}

@container register (max-width: 560px) {
  .stores {
    padding: var(--ot-s-3);
  }
}
</style>

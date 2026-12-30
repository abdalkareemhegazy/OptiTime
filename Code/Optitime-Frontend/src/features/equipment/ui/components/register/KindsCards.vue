<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': tintOf(group) }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ heading(group) }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown.kinds`, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(kind, index) in group.rows" :key="kind.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openKey === keyOf(kind) }"
          :data-row="kind.id"
          @click="emit('open', keyOf(kind))"
        >
          <span class="ot-card__top">
            <i :class="kind.icon" aria-hidden="true"></i>
            <span class="ot-card__name">{{ kind.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ devices(kind.count) }}</span>
            <span>{{ owner(kind) }}</span>
            <span>{{ spread(kind) }}</span>
          </span>
          <span class="state">
            <StateBar :states="kind.states" />
            <span>{{ condition(kind) }}</span>
          </span>
        </button>
      </li>
      <li v-if="canCreate && group.as === 'category'" class="ot-cards__more">
        <AppButton
          :aria-label="t(`${KEY}.newIn`, { name: heading(group) })"
          icon="bi bi-plus-lg"
          size="small"
          @click="emit('create', { category: group.key })"
        >
          {{ t(`${KEY}.newKind`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import StateBar from '@/features/equipment/ui/components/register/StateBar.vue'

/** The kinds on a phone: a short card each, the table's values in a sentence. */
const KEY = 'pages.equipment'

defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, heading, tintOf, owner, devices, spread, condition } = useEquipmentWords()
</script>

<style scoped>
.ot-card__top > i {
  color: var(--ot-brand-500);
}

.state {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.state > :first-child {
  flex: 0 1 6rem;
}
</style>

<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col">{{ t(`${KEY}.facts.kind`) }}</th>
        <th scope="col" class="is-owner is-more">{{ t(`${KEY}.facts.owner`) }}</th>
        <th scope="col" class="is-count">{{ t(`${KEY}.facts.count`) }}</th>
        <th scope="col" class="is-where is-more">{{ t(`${KEY}.facts.where`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="5" scope="rowgroup" :style="{ '--tint': tintOf(group) }">
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <span class="ot-reg__heading">{{ heading(group) }}</span>
            <span class="ot-reg__tally">{{ counted(`${KEY}.shown.kinds`, group.size) }}</span>
            <AppButton
              v-if="canCreate && group.as === 'category'"
              :aria-label="t(`${KEY}.newIn`, { name: heading(group) })"
              icon="bi bi-plus-lg"
              size="small"
              @click="emit('create', { category: group.key })"
            >
              {{ t(`${KEY}.newKind`) }}
            </AppButton>
          </div>
        </th>
      </tr>
      <tr
        v-for="(kind, index) in group.rows"
        :key="kind.id"
        class="ot-reg__row"
        :class="{ 'is-open': openKey === keyOf(kind) }"
        :data-row="kind.id"
        :style="{ '--i': index }"
        @click="emit('open', keyOf(kind))"
      >
        <td>
          <button type="button" class="kind ot-reg__title">
            <i :class="kind.icon" aria-hidden="true"></i>{{ kind.name }}
          </button>
          <span class="ot-reg__under kind__under">{{ made(kind) }}</span>
        </td>
        <td class="is-more">{{ owner(kind) }}</td>
        <td class="kind__count">{{ devices(kind.count) }}</td>
        <td class="is-more">{{ spread(kind) }}</td>
        <td>
          <StateBar :states="kind.states" />
          <span class="ot-reg__under">{{ condition(kind) }}</span>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import StateBar from '@/features/equipment/ui/components/register/StateBar.vue'

/**
 * The kinds as a table, under what kind of thing they are: how many there
 * are of each, where, and how many of them work. A row pressed opens the
 * kind beside the table.
 */
const KEY = 'pages.equipment'

defineProps({
  /** @type {Array<{ key: string, as: string, rows: any[], size: number }>} */
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, heading, tintOf, made, owner, devices, spread, condition } = useEquipmentWords()
</script>

<style scoped>
.is-owner {
  inline-size: 190px;
}

.is-count {
  inline-size: 116px;
}

.is-where {
  inline-size: 244px;
}

.is-state {
  inline-size: 200px;
}

/* Its name opens it: a button that reads as the name it is. */
.kind {
  display: flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-weight: 600;
  text-align: start;
  cursor: pointer;
}

.kind:focus-visible {
  border-radius: var(--ot-r-xs);
  outline: none;
  box-shadow: var(--ot-ring);
}

.kind > i {
  flex: none;
  inline-size: var(--ot-s-4);
  color: var(--ot-brand-500);
}

.kind__under {
  padding-inline-start: var(--ot-s-6);
}

.kind__count {
  font-weight: 600;
}

@container register (max-width: 960px) {
  .is-more {
    display: none;
  }
}
</style>

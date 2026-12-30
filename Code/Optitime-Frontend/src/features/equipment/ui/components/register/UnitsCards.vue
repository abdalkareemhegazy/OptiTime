<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head head" :style="{ '--tint': tintOf(group) }">
      <UnitTick
        :units="ofGroup(group)"
        :label="t(`${KEY}.picked.group`, { name: heading(group) })"
      />
      <span class="ot-reg__heading">{{ heading(group) }}</span>
      <span class="ot-reg__tally">{{ devices(group.size) }}</span>
      <HolderStatement v-if="group.as === 'holder'" :loan="group.loan" />
    </h3>
    <ul class="ot-cards__list">
      <li
        v-for="(unit, index) in group.rows"
        :key="unit.id"
        class="unit"
        :class="{ 'is-picked': picked.has(unit.id) }"
        :style="{ '--i': index }"
      >
        <UnitTick
          class="unit__tick"
          :units="[unit]"
          :label="t(`${KEY}.picked.one`, { tag: unit.tag })"
        />
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openKey === keyOf(unit) }"
          :data-row="unit.id"
          @click="emit('open', keyOf(unit))"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ unit.tag }}</span>
            <span class="ot-card__name">{{ unit.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ place(unit) }}</span>
            <span v-if="unit.lot.device">{{ unit.lot.device }}</span>
            <span v-if="unit.loan && group.as !== 'holder'">
              {{ t(`${KEY}.with`, { name: unit.loan.name }) }}
            </span>
            <span v-else-if="unit.loan && !unit.loan.overdue">{{ due(unit.loan) }}</span>
          </span>
          <span class="ot-card__badges">
            <UnitBadge :unit="unit" />
            <span
              v-for="lack in unit.lacks"
              :key="lack"
              class="ot-badge is-plain"
              :class="LOOKS[lack]"
            >
              {{ lack === 'overdue' ? due(unit.loan) : t(`${KEY}.reasons.one.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { keyOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { usePickedUnits } from '@/features/equipment/model/composables/usePickedUnits'
import HolderStatement from '@/features/equipment/ui/components/register/HolderStatement.vue'
import UnitBadge from '@/features/equipment/ui/components/register/UnitBadge.vue'
import UnitTick from '@/features/equipment/ui/components/register/UnitTick.vue'

/** The units on a phone: a short card each with its box to tick, the table's values in a sentence. */
const KEY = 'pages.equipment'
/** What somebody must do something about is in red; the rest is only worth knowing. */
const LOOKS = { overdue: 'is-danger', unreported: 'is-danger' }

defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, heading, tintOf, devices, place, due } = useEquipmentWords()
const { ids: picked, ofGroup } = usePickedUnits()
</script>

<style scoped>
.unit {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
}

.unit.is-picked {
  background: color-mix(in srgb, var(--ot-brand-50) 55%, var(--ot-surface));
}

/* Its box stands over those of its units. */
.head {
  flex-wrap: wrap;
  justify-content: end;
  gap: var(--ot-s-1);
  padding-inline-start: var(--ot-s-2);
}

.unit__tick {
  margin-block-start: var(--ot-s-2);
  margin-inline-start: var(--ot-s-2);
}

.unit .ot-card {
  padding-inline-start: var(--ot-s-1);
}
</style>

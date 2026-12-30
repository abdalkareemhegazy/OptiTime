<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-tick">
          <UnitTick :units="pageUnits" :label="t(`${KEY}.picked.page`)" />
        </th>
        <th scope="col" class="is-tag">{{ t(`${KEY}.facts.tag`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.unit`) }}</th>
        <th scope="col" class="is-place">{{ t(`${KEY}.facts.place`) }}</th>
        <th scope="col" class="is-warranty is-more">{{ t(`${KEY}.facts.warranty`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group" :style="{ '--tint': tintOf(group) }">
        <td v-if="group.as === 'holder'">
          <UnitTick
            :units="ofGroup(group)"
            :label="t(`${KEY}.picked.group`, { name: heading(group) })"
          />
        </td>
        <th :colspan="group.as === 'holder' ? 5 : 6" scope="rowgroup">
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <span class="ot-reg__heading">{{ heading(group) }}</span>
            <span v-if="beside(group)" class="ot-reg__sub">{{ beside(group) }}</span>
            <span class="ot-reg__tally">{{ devices(group.size) }}</span>
            <HolderStatement v-if="group.as === 'holder'" :loan="group.loan" />
          </div>
        </th>
      </tr>
      <tr
        v-for="(unit, index) in group.rows"
        :key="unit.id"
        class="ot-reg__row"
        :class="{ 'is-open': openKey === keyOf(unit), 'is-picked': picked.has(unit.id) }"
        :data-row="unit.id"
        :style="{ '--i': index }"
        @click="emit('open', keyOf(unit))"
      >
        <td @click.stop>
          <UnitTick :units="[unit]" :label="t(`${KEY}.picked.one`, { tag: unit.tag })" />
        </td>
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openDetails`, { name: `${unit.tag} ${unit.name}` })"
          >
            {{ unit.tag }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ unit.name }}</span>
          <span class="ot-reg__under">{{ unit.lot.device }}</span>
        </td>
        <td>
          {{ place(unit) }}
          <span class="ot-reg__under">{{ placeIn(unit) }}</span>
        </td>
        <td class="is-more">
          {{ warranty(unit.lot) }}
          <span class="ot-reg__under" :class="{ 'ot-lack': unit.lot.warranty === 'soon' }">
            {{ warrantyLeft(unit.lot) }}
          </span>
        </td>
        <td>
          <UnitBadge :unit="unit" />
          <span v-if="lackOf(unit, group)" class="ot-reg__under ot-lack" :title="unit.loan?.name">
            {{ lackOf(unit, group) }}
          </span>
          <span v-else-if="unit.loan" class="ot-reg__under" :title="unit.loan.name">
            {{ group.as === 'holder' ? due(unit.loan) : unit.loan.name }}
          </span>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { computed } from 'vue'
import { keyOf } from '@/features/equipment/lib/equipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { usePickedUnits } from '@/features/equipment/model/composables/usePickedUnits'
import HolderStatement from '@/features/equipment/ui/components/register/HolderStatement.vue'
import UnitBadge from '@/features/equipment/ui/components/register/UnitBadge.vue'
import UnitTick from '@/features/equipment/ui/components/register/UnitTick.vue'

/**
 * The units as a table, under where they are, what they are or who has them:
 * each with its tag, the device it is, its place, its warranty, and its state
 * with who has it when it is lent. Ticked, several are done something to at
 * once from the card at the foot; pressed, a row opens the unit beside the
 * table; and beside somebody's name, all they have is ticked, or goes on a
 * paper.
 */
const KEY = 'pages.equipment'

const props = defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, heading, tintOf, beside, devices, place, placeIn, warranty, warrantyLeft, due } =
  useEquipmentWords()
const { ids: picked, ofGroup } = usePickedUnits()

const pageUnits = computed(() => props.groups.flatMap((group) => group.rows))

/** What is wrong with the state it is in, the gravest first. Who has it is said before that they have not confirmed it. */
function lackOf({ lacks, loan }, { as }) {
  if (lacks.includes('overdue')) return due(loan)
  if (lacks.includes('unreported')) return t(`${KEY}.reasons.one.unreported`)
  return as === 'holder' && lacks.includes('unconfirmed') ? t(`${KEY}.reasons.one.unconfirmed`) : ''
}
</script>

<style scoped>
.is-tick {
  inline-size: 48px;
}

/* Its press is larger than a line of the head, which keeps the height of every other. */
.is-tick .ot-tick {
  margin-block: calc(var(--ot-s-2) * -1);
}

.is-tag {
  inline-size: 122px;
}

.is-place {
  inline-size: 220px;
}

.is-warranty {
  inline-size: 170px;
}

.is-state {
  inline-size: 170px;
}

.ot-reg__row.is-picked:not(.is-open) {
  background: color-mix(in srgb, var(--ot-brand-50) 55%, var(--ot-surface));
}

@container register (max-width: 960px) {
  .is-more {
    display: none;
  }
}
</style>

<template>
  <div class="ot-about">
    <section v-for="house in houses" :key="house.key" class="house">
      <h3 class="ot-form__title">{{ house.name }}</h3>
      <div class="ot-list">
        <button
          v-for="place in house.places"
          :key="place.key"
          type="button"
          class="ot-row is-link"
          @click="show('units', { kind: view.id, ...place.asked })"
        >
          <span class="ot-row__mark" aria-hidden="true">{{ number(place.units.length) }}</span>
          <span class="ot-row__body">
            <span class="ot-row__title">{{ place.name }}</span>
            <span class="ot-row__meta">{{ condition(place) }}</span>
          </span>
          <span class="ot-row__end">
            <i class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
          </span>
        </button>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { grouped, kindWith } from '@/features/equipment/lib/equipmentRegister'
import { STORE } from '@/features/equipment/lib/unitView'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { factLine, number } from '@/lib/formats'

/**
 * Where a kind's units are: how many in each room, under its building, and
 * in what state; one pressed shows those there, unit by unit.
 */
const props = defineProps({ view: { type: Object, required: true } })

const { t, heading, floor, room, condition } = useEquipmentWords()
const { show, buildings } = useEquipment()

/** The rooms of a building with some of it, or its store. */
function placesIn(group) {
  const rooms = new Map()
  for (const unit of group.rows) {
    const key = unit.room?.id ?? STORE
    if (!rooms.has(key)) rooms.set(key, [])
    rooms.get(key).push(unit)
  }
  return [...rooms].map(([key, units]) => ({
    ...kindWith(units),
    key,
    name:
      key === STORE ? heading(group) : factLine([room(units[0].room), floor(units[0].room.floor)]),
    asked: key === STORE ? { branch: STORE } : { room: key },
  }))
}

const houses = computed(() =>
  grouped(props.view.units, { side: 'units', sort: 'place', buildings: buildings.value }).map(
    (group) => {
      const places = placesIn(group)
      const name = places[0].key === STORE ? t('pages.equipment.stores') : heading(group)
      return { key: group.key, name, places }
    },
  ),
)
</script>

<style scoped>
.house {
  display: grid;
  gap: var(--ot-s-2);
}
</style>

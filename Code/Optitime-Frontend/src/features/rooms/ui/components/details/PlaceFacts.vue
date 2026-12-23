<template>
  <div class="ot-about">
    <p v-for="lack in view.lacks" :key="lack" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
      {{ t(`${KEY}.lacks.${lack}.${view.kind}`) }}
    </p>

    <ShowOnPlan :view="view" />
    <AppFacts :facts="facts" />

    <section v-if="view.houses.length" class="houses">
      <h3 class="ot-form__title">{{ t(`${KEY}.houses`) }}</h3>
      <ul class="houses__list">
        <li
          v-for="house in view.houses"
          :key="`${house.kind} ${house.id}`"
          class="ot-badge is-plain"
        >
          <i
            :class="house.kind === 'faculty' ? 'bi bi-bank' : 'bi bi-building'"
            aria-hidden="true"
          ></i>
          {{ localName(house) }}
        </li>
      </ul>
    </section>

    <OpenActions :view="view" />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFacts from '@/components/common/AppFacts.vue'
import { mapLinkOf } from '@/features/rooms/lib/placeView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlaceWords } from '@/features/rooms/model/composables/usePlaceWords'
import OpenActions from '@/features/rooms/ui/components/details/OpenActions.vue'
import ShowOnPlan from '@/features/rooms/ui/components/details/ShowOnPlan.vue'
import { listFormat, number } from '@/lib/formats'
import { localName, localText } from '@/lib/names'

/**
 * What a campus or a building is and holds, a line each, with what an open
 * one lacks said first: a building's campus opens from here, its point on
 * the map beside the page, and whom it houses is named under.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.details`
const FAMILIES = ['class', 'hall', 'lab', 'other']

const props = defineProps({ view: { type: Object, required: true } })

const { locale } = useI18n()
const { t, counted, rooms, seats, offline } = usePlaceWords()
const { shown } = usePlaces()

const said = (value) => value || t(`${KEY}.notSaid`)

/** A building's rooms by family: «24 قاعة صفية، 6 مختبرات». */
const mix = (families) =>
  listFormat(locale.value).format(
    FAMILIES.filter((family) => families[family]).map((family) =>
      counted(`${PAGE}.family.${family}`, families[family]),
    ),
  )

/** What only one kind has to say of itself. */
const OWN = {
  campus: (row) => [
    ['address', said(localText(row, 'address'))],
    ['buildings', counted(`${PAGE}.buildings`, row.buildings_count, { zero: true })],
  ],
  building: (row, view) => [
    ['campus', view.aboveName, { go: () => (shown.open = `campus:${row.campus_id}`) }],
    ['floors', counted(`${PAGE}.floors`, row.floors_count)],
    ...(row.rooms_count ? [['mix', mix(row.families)]] : []),
    ...(offline(view) ? [['offline', offline(view)]] : []),
    [
      'map',
      mapLinkOf(row)
        ? `${number(row.latitude, 5)}, ${number(row.longitude, 5)}`
        : t(`${KEY}.noPoint`),
      mapLinkOf(row) ? { href: mapLinkOf(row), ltr: true } : {},
    ],
  ],
}

const facts = computed(() => {
  const { view } = props
  return [
    ...OWN[view.kind](view.row, view),
    ['rooms', rooms(view)],
    ['seats', seats(view)],
    ...(view.altName ? [['altName', view.altName]] : []),
  ].map(([key, value, more = {}]) => ({ label: t(`${KEY}.facts.${key}`), value, ...more }))
})
</script>

<style scoped>
.houses {
  display: grid;
  gap: var(--ot-s-2);
}

.houses__list {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>

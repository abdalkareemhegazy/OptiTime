<template>
  <div class="ot-about">
    <p v-for="lack in view.lacks" :key="lack" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
      {{ t(`${KEY}.lacks.${lack}`) }}
    </p>
    <p v-if="why" class="ot-note" :class="why.look">
      <i :class="why.icon" aria-hidden="true"></i>{{ why.text }}
    </p>

    <ShowOnPlan :view="view" />
    <AppFacts :facts="facts" />
    <OpenActions :view="view" />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppFacts from '@/components/common/AppFacts.vue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import OpenActions from '@/features/rooms/ui/components/details/OpenActions.vue'
import ShowOnPlan from '@/features/rooms/ui/components/details/ShowOnPlan.vue'
import { factLine, number } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * What a room is, a line each: what it lacks said first, and why it is out
 * of the week when it is; its building opens from here.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.details`

const props = defineProps({ view: { type: Object, required: true } })

const { t, counted, floor, owner, seats, exam } = useRoomWords()
const { shown } = usePlaces()

/** Why it carries no lecture, when it is out of service or kept off the week. */
const why = computed(() => {
  const { closedBy, schedulable, maintenance } = props.view
  if (closedBy) {
    const held = maintenance.find((log) => log.in_effect)
    const text = t(`${KEY}.closedBy.${closedBy}`)
    return {
      look: 'is-warning',
      icon: 'bi bi-tools',
      text: held ? `${text} ${t(`${KEY}.heldBy`, { reference: held.reference })}` : text,
    }
  }
  return schedulable ? null : { look: '', icon: 'bi bi-calendar-x', text: t(`${KEY}.asideText`) }
})

const said = (value) => value || t(`${KEY}.notSaid`)

const facts = computed(() => {
  const { view } = props
  const { building } = view
  const map = view.seatRows && view.seatColumns
  return [
    ['kind', t(`${PAGE}.types.${view.type}`)],
    [
      'building',
      building ? `${building.code} · ${localName(building)}` : t(`${PAGE}.noBuilding`),
      building ? { go: () => (shown.open = `building:${building.id}`) } : {},
    ],
    ['where', said(factLine([floor(view.floor), view.spot]))],
    ['owner', owner(view)],
    ['seats', `${seats(view)} · ${exam(view)}`],
    [
      'seatMap',
      map
        ? t(`${KEY}.seatMap`, { rows: number(view.seatRows), columns: number(view.seatColumns) })
        : t(`${KEY}.noSeatMap`),
    ],
    ['access', t(`${KEY}.access.${view.accessible ? 'yes' : 'no'}`)],
    ['booking', t(`${KEY}.booking.${view.bookable ? 'yes' : 'no'}`)],
    ['equipment', counted(`${PAGE}.equipment`, view.equipment, { zero: true })],
    ...(view.notes ? [['notes', view.notes]] : []),
    ...(view.altName ? [['altName', view.altName]] : []),
  ].map(([key, value, more = {}]) => ({ label: t(`${KEY}.facts.${key}`), value, ...more }))
})
</script>

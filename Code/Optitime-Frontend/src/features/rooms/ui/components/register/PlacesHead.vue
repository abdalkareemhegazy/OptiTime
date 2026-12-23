<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-buildings" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <PlacesGuide />
        <AppButton
          v-if="can.room.view.value"
          icon="bi bi-stars"
          variant="ghost"
          @click="emit('catalogue')"
        >
          {{ t(`${KEY}.catalogue.open`) }}
        </AppButton>
        <AppButton
          v-if="about === 'rooms' && can.imports.value && can.room.create.value"
          icon="bi bi-file-earmark-arrow-up"
          tag="RouterLink"
          :to="{ name: 'import-center', query: { type: 'rooms' } }"
          variant="ghost"
        >
          {{ t(`${KEY}.importRooms`) }}
        </AppButton>
        <AppButton
          v-for="(kind, index) in adds"
          :key="kind"
          icon="bi bi-plus-lg"
          :variant="index === adds.length - 1 ? 'primary' : 'ghost'"
          @click="emit('create', kind)"
        >
          {{ t(`${KEY}.new.${kind}`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="elsewhere" #press>
      <div>
        <AppButton arrow size="small" variant="quiet" @click="seeIt">
          {{ t(`${KEY}.head.see.${elsewhere}`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="store.initialized && views.length">
      <RegisterFigures
        :chosen="shown.state || 'all'"
        :figures="figures"
        :label="t(`${KEY}.figures.label.${about}`)"
        @pick="pick('state', $event === 'all' ? '' : $event)"
      />
      <RegisterReasons
        :chosen="shown.reason"
        :reasons="said"
        :title="t(`${KEY}.reasons.title`)"
        @pick="pick('reason', $event)"
      />
    </template>
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterReasons from '@/components/register/RegisterReasons.vue'
import { homelessOf, onTheWeek } from '@/features/rooms/lib/roomView'
import { LACKS, usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import PlacesGuide from '@/features/rooms/ui/components/register/PlacesGuide.vue'
import { number } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the page: whether the largest section has a room to go to,
 * whether every room the timetable may use is fit for it and every open
 * place holds something, how many stand where on the side shown, and what
 * is missing.
 */
const KEY = 'pages.roomsManagement'
const LOOKS = {
  ready: { icon: 'bi bi-check2-circle', tone: 'var(--ot-success)' },
  lacking: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  aside: { icon: 'bi bi-calendar-x', tone: 'var(--ot-text-faint)' },
  closed: { icon: 'bi bi-slash-circle', tone: 'var(--ot-warning)' },
}
const ALL = { rooms: 'bi bi-door-open', places: 'bi bi-buildings' }
/** What is made from the head on each side; on the drawing, places are made where they stand. */
const ADDS = { plan: ['room'], rooms: ['room'], places: ['campus', 'building'] }

const emit = defineEmits(['create', 'catalogue'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, views, rooms, week, shown, about, pick, turnTo, states, reasons } = usePlaces()

const adds = computed(() => ADDS[shown.side].filter((kind) => can[kind].create.value))

/** The whole answer, whichever side is shown: the gravest first. */
const found = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length) return { side: '', key: 'none', icon: 'bi bi-buildings', tone: 'quiet' }
  const homeless = homelessOf(rooms.value, week.value)
  if (homeless) {
    const { section, room, aside } = homeless
    const words = { count: number(room), name: aside?.name, code: aside?.code }
    const text = aside ? 'homelessAside' : 'homeless'
    return { side: 'rooms', key: 'homeless', text, count: section, words }
  }
  for (const side of ['rooms', 'places']) {
    for (const key of LACKS[side]) {
      const count = views.value.filter(
        (view) => view.side === side && view.lacks.includes(key),
      ).length
      if (count) return { side, key, count }
    }
  }
  return { side: '', key: rooms.value.length ? 'ready' : 'readyPlaces', tone: 'ready' }
})

const answer = computed(() => {
  const one = found.value
  if (!one) return null
  if (one.tone) return { ...one, icon: one.icon ?? 'bi bi-check-lg', ...calm(one.key) }
  return {
    key: one.key,
    tone: 'held',
    icon: 'bi bi-exclamation-lg',
    title: counted(`${KEY}.head.${one.key}`, one.count),
    text: t(`${KEY}.head.${one.text ?? one.key}Text`, one.words ?? {}),
  }
})

/** The week as the rooms on it carry it, and the rooms out of service now. */
function calm(key) {
  const on = rooms.value.filter(onTheWeek)
  const open = on.reduce((sum, view) => sum + view.openHours, 0)
  const booked = on.reduce((sum, view) => sum + Math.min(view.bookedHours, view.openHours), 0)
  const closed = rooms.value.filter((view) => view.closedBy).length
  const text = t(`${KEY}.head.${key}Text`, { percent: number(open ? (booked / open) * 100 : 0, 0) })
  return {
    title: t(`${KEY}.head.${key}`),
    text: key === 'ready' && closed ? `${text} ${counted(`${KEY}.head.closedNow`, closed)}` : text,
  }
}

/** The answer is of the other side, or of a reason not chosen: a press goes to it. */
const elsewhere = computed(() => {
  const one = found.value
  if (!one?.side) return ''
  // The larger rooms are put in order on their list; what is lacking is lit on the drawing too.
  if (one.key === 'homeless') return shown.side === 'rooms' ? '' : one.key
  return about.value !== one.side || shown.reason !== one.key ? one.key : ''
})

function seeIt() {
  const { side, key } = found.value
  if (key === 'homeless') {
    turnTo('rooms')
    shown.sort = 'capacity'
    return
  }
  if (about.value !== side) turnTo(side)
  if (shown.reason !== key) pick('reason', key)
}

const figures = computed(() =>
  [
    { key: 'all', count: states.value.reduce((sum, { count }) => sum + count, 0) },
    ...states.value,
  ].map(({ key, count }) => ({
    key,
    count,
    icon: LOOKS[key]?.icon ?? ALL[about.value],
    tone: LOOKS[key]?.tone,
    label: t(key === 'all' ? `${KEY}.figures.all` : `${KEY}.states.${about.value}.${key}`),
    note: t(`${KEY}.figures.${about.value}.${key}Note`),
    loud: key === 'lacking' && count > 0,
  })),
)
const said = computed(() =>
  reasons.value.map((reason) => ({ ...reason, label: t(`${KEY}.reasons.${reason.key}`) })),
)
</script>

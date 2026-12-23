<template>
  <div class="ot-about">
    <p v-if="view.lacks.includes('tooSmall')" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
      {{ t(`${KEY}.tooSmall`) }}
    </p>

    <figure v-if="view.use" class="meter">
      <figcaption class="meter__words">
        <b>{{ t(`${PAGE}.week.share`, { percent: number(view.percent) }) }}</b>
        <span>{{
          t(`${KEY}.of`, { booked: number(view.bookedHours), open: number(view.openHours) })
        }}</span>
      </figcaption>
      <div
        class="meter__bar"
        :class="{ 'is-full': view.use === 'full' }"
        role="meter"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="view.percent"
        :aria-label="t(`${KEY}.label`)"
      >
        <span :style="{ inlineSize: `${view.percent}%` }"></span>
      </div>
    </figure>
    <p v-else class="ot-note">
      <i class="bi bi-calendar-x" aria-hidden="true"></i>{{ weekWords(view) }}
    </p>

    <AppFacts :facts="facts" />

    <div v-if="can.occupancy.value" class="ot-about__more">
      <AppButton
        icon="bi bi-calendar-week"
        tag="RouterLink"
        :to="{ name: 'room-occupancy', query: { room: view.id } }"
        variant="quiet"
      >
        {{ t(`${KEY}.occupancy`) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppFacts from '@/components/common/AppFacts.vue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import { number } from '@/lib/formats'

/**
 * How much of the teaching week a room carries: the share booked, as a
 * line and in hours, its lectures, and what is left; its week, day by day,
 * is on the occupancy page.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.details.week`

const props = defineProps({ view: { type: Object, required: true } })

const { t, counted, week: weekWords, left } = useRoomWords()
const { can, week } = usePlaces()

const facts = computed(() =>
  [
    ['lectures', counted(`${KEY}.lectures`, props.view.sessions, { zero: true })],
    ['left', left(props.view)],
    ['days', counted(`${KEY}.days`, Number(week.value.study_days) || 0, { zero: true })],
  ]
    .filter(([, value]) => value)
    .map(([key, value]) => ({ label: t(`${KEY}.facts.${key}`), value })),
)
</script>

<style scoped>
.meter {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
}

.meter__words {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.meter__words b {
  font-size: var(--ot-t-lg);
  color: var(--ot-text);
}

.meter__bar {
  block-size: var(--ot-s-2);
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.meter__bar span {
  display: block;
  block-size: 100%;
  border-radius: inherit;
  background: var(--ot-brand-500);
  animation: ot-fill var(--ot-d-scene) var(--ot-ease-out) both;
}

.meter__bar.is-full span {
  background: var(--ot-warning);
}
</style>

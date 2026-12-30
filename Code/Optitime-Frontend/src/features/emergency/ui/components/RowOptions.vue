<template>
  <div class="rop">
    <section class="rop__lecture">
      <p class="rop__when">
        <i class="bi bi-calendar-event" aria-hidden="true"></i>
        {{ sayDate(row.sitting.date) }}
        <bdi dir="ltr">{{ row.sitting.start }}–{{ row.sitting.end }}</bdi>
      </p>
      <p class="rop__course">
        <bdi class="rop__code">{{ row.sitting.course?.code }}</bdi>
        {{ localName(row.sitting.course) }}
      </p>
      <p class="rop__meta">
        <span v-if="row.sitting.section">{{ row.sitting.section }}</span>
        <span v-if="row.sitting.teacher"
          ><i class="bi bi-person" aria-hidden="true"></i>{{ localName(row.sitting.teacher) }}</span
        >
        <span
          ><i class="bi bi-people" aria-hidden="true"></i
          >{{ t(`${KEY}.panel.size`, { n: number(row.sitting.size, locale) }) }}</span
        >
        <span class="rop__from"
          ><i class="bi bi-door-closed" aria-hidden="true"></i
          >{{ t(`${KEY}.panel.from`, { room: row.sitting.room?.code || '' }) }}</span
        >
      </p>
    </section>

    <h3 class="rop__title">{{ t(`${KEY}.panel.places`) }}</h3>
    <p v-if="!row.options?.length" class="rop__none">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ t(`${KEY}.row.nowhere`) }}
    </p>
    <ol v-else class="rop__list">
      <li v-for="(place, index) in row.options" :key="`p${index}`">
        <button
          type="button"
          class="ropt"
          :class="[`is-${place.kind}`, { 'is-on': choice === `p${index}` }]"
          :disabled="readOnly"
          :aria-pressed="choice === `p${index}` ? 'true' : 'false'"
          @click="$emit('choose', `p${index}`)"
        >
          <span class="ropt__score" :class="`is-${band(place.score)}`">{{ place.score }}</span>
          <span class="ropt__body">
            <span class="ropt__where">
              <i :class="OUTCOME_ICONS[place.kind]" aria-hidden="true"></i>
              {{ placeText(place, t, locale) }}
            </span>
            <span class="ropt__room">
              {{ localName(place.room) }}
              <small v-if="place.room?.building">· {{ localName(place.room.building) }}</small>
              <small
                >· {{ t(`${KEY}.panel.seats`, { n: number(place.room?.capacity, locale) }) }}</small
              >
            </span>
            <span class="ropt__chips">
              <span v-for="reason in place.reasons" :key="reason" class="is-good">{{
                t(`pages.termSessions.sitting.alternatives.reasons.${reason}`)
              }}</span>
              <span v-if="place.kind === 'move' && place.impact?.students_busy" class="is-warn">
                {{
                  t(`${KEY}.row.studentsBusy`, { n: number(place.impact.students_busy, locale) })
                }}
              </span>
            </span>
          </span>
          <i
            v-if="choice === `p${index}`"
            class="bi bi-check-circle-fill ropt__tick"
            aria-hidden="true"
          ></i>
        </button>
      </li>
    </ol>

    <div class="rop__other">
      <button
        type="button"
        class="ropx is-off"
        :class="{ 'is-on': choice === 'call_off' }"
        :disabled="readOnly"
        :aria-pressed="choice === 'call_off' ? 'true' : 'false'"
        @click="$emit('choose', 'call_off')"
      >
        <i class="bi bi-x-octagon" aria-hidden="true"></i>{{ t(`${KEY}.outcomes.off`) }}
      </button>
      <button
        type="button"
        class="ropx is-skip"
        :class="{ 'is-on': choice === 'skip' }"
        :disabled="readOnly"
        :aria-pressed="choice === 'skip' ? 'true' : 'false'"
        @click="$emit('choose', 'skip')"
      >
        <i class="bi bi-dash-circle" aria-hidden="true"></i>{{ t(`${KEY}.outcomes.skip`) }}
      </button>
    </div>
  </div>
</template>

<script setup>
/**
 * One lecture of a closure plan in the side panel: what it is, and every
 * place offered for it with its score, reasons and what it costs; or calling
 * it off, or leaving it. The decision is marked.
 */
import { useI18n } from 'vue-i18n'
import { KEY, OUTCOME_ICONS, number, placeText } from '@/features/emergency/lib/emergency'
import { localName } from '@/lib/names'
import { sayDate } from '@/lib/formats'

defineProps({
  row: { type: Object, required: true },
  choice: { type: String, default: '' },
  readOnly: { type: Boolean, default: false },
})

defineEmits(['choose'])
const { t, locale } = useI18n()

function band(score) {
  if (score >= 75) return 'high'
  if (score >= 50) return 'mid'
  return 'low'
}
</script>

<style scoped>
.rop {
  display: grid;
  gap: 14px;
}

.rop__lecture {
  display: grid;
  gap: 4px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.rop__lecture p {
  margin: 0;
}

.rop__when {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.rop__course {
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.rop__code {
  margin-inline-end: 6px;
  color: #be123c;
}

.rop__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rop__meta span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.rop__from {
  color: #9f1239;
  font-weight: 600;
}

.rop__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.rop__none {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #b45309;
}

.rop__list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ropt {
  --tone: #10b981;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.ropt.is-move {
  --tone: #8b5cf6;
}

.ropt:hover {
  border-color: color-mix(in srgb, var(--tone) 45%, transparent);
}

.ropt.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 8%, var(--ot-surface));
}

.ropt:focus-visible,
.ropx:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ropt__score {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  border: 3px solid var(--ring, #94a3b8);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.ropt__score.is-high {
  --ring: #059669;
}

.ropt__score.is-mid {
  --ring: #d97706;
}

.ropt__body {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.ropt__where {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 75%, #0f172a);
}

.ropt__room {
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.ropt__room small {
  color: var(--ot-text-muted);
}

.ropt__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.ropt__chips span {
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.ropt__chips .is-good {
  background: color-mix(in srgb, #059669 10%, transparent);
  color: #047857;
}

.ropt__chips .is-warn {
  background: color-mix(in srgb, #d97706 12%, transparent);
  color: #92400e;
}

.ropt__tick {
  font-size: var(--ot-t-md);
  color: var(--tone);
}

.rop__other {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.ropx {
  --tone: #f43f5e;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border: 1px solid color-mix(in srgb, var(--tone) 35%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  cursor: pointer;
}

.ropx.is-skip {
  --tone: #64748b;
}

.ropx.is-on {
  border-color: transparent;
  background: var(--tone);
  color: #fff;
}
</style>

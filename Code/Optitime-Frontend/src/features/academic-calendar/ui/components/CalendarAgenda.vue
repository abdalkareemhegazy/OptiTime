<template>
  <div class="ag">
    <ol v-if="days.length" class="ag__days">
      <li
        v-for="(day, index) in days"
        :key="day.key"
        class="ag__day"
        :class="{ 'is-today': day.isToday, 'is-past': day.key < today }"
        :style="{ '--i': index }"
      >
        <div class="ag__date" :aria-label="sayDay(day.key, locale)">
          <span class="ag__wd">{{ sayDay(day.key, locale, { weekday: 'short' }) }}</span>
          <span class="ag__num">{{ Number(day.key.slice(8, 10)) }}</span>
          <span class="ag__mon">{{ sayDay(day.key, locale, { month: 'short' }) }}</span>
        </div>

        <ul class="ag__events">
          <li v-for="event in day.events" :key="event.id">
            <button
              type="button"
              class="ag__event"
              :class="{
                'is-cancelled': event.details.cancelled,
                'is-lecture': event.kind === 'lecture',
              }"
              :style="{ '--tone': event.look.tone }"
              @click="$emit('event', event)"
            >
              <span class="ag__icon" aria-hidden="true"><i :class="event.look.icon"></i></span>
              <span class="ag__text">
                <strong>{{ localText(event, 'title') }}</strong>
                <small>
                  <span v-if="event.ongoing" class="ag__tag">{{ t(`${KEY}.ongoing`) }}</span>
                  {{ sayWhen(event, locale) }}
                  <template v-if="['lecture', 'booking'].includes(event.kind) && roomOf(event)">
                    · {{ roomOf(event) }}</template
                  >
                </small>
              </span>
              <span v-if="badgeOf(event)" class="ag__badge" :class="`is-${badgeOf(event).tone}`">
                {{ badgeOf(event).text }}
              </span>
            </button>
          </li>
        </ul>
      </li>
    </ol>

    <div v-else class="ag__empty">
      <span class="ag__empty-icon" aria-hidden="true"><i class="bi bi-calendar2-x"></i></span>
      <p>{{ t(`${KEY}.empty`) }}</p>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { sayDay, sayWhen } from '@/features/academic-calendar/lib/calendarEvents'
import { localText } from '@/lib/names'

const KEY = 'pages.academicCalendar.agenda'

defineProps({
  days: { type: Array, required: true },
  today: { type: String, required: true },
})

defineEmits(['event'])

const { t, locale } = useI18n()

function roomOf(event) {
  return locale.value === 'ar' ? event.details.room_ar : event.details.room_en
}

/** A word about where the event stands, when it has one worth saying. */
function badgeOf(event) {
  const d = event.details
  // Moved to another date (Phase 6, step 9): not held here, held elsewhere.
  if (event.kind === 'lecture' && d.rescheduled)
    return { tone: 'info', text: t(`${KEY}.rescheduled`) }
  if (event.kind === 'lecture' && d.cancelled)
    return { tone: 'danger', text: t(`${KEY}.cancelled`) }
  if (event.kind === 'lecture' && d.moved_in) return { tone: 'info', text: t(`${KEY}.movedIn`) }
  if (event.kind === 'lecture' && d.makeup) return { tone: 'info', text: t(`${KEY}.makeup`) }
  // Held in another room that day, after a problem with its own.
  if (event.kind === 'lecture' && d.moved) return { tone: 'info', text: t(`${KEY}.moved`) }
  // A booking the coordinator has still to confirm.
  if (event.kind === 'booking' && d.pending) return { tone: 'warn', text: t(`${KEY}.awaiting`) }
  if (event.kind === 'window' && d.state === 'open')
    return { tone: 'ok', text: t(`${KEY}.openNow`) }
  if (event.kind === 'window' && d.state === 'suspended') {
    return { tone: 'muted', text: t(`${KEY}.suspended`) }
  }
  if (event.kind === 'exam_period' && d.suspends_classes) {
    return { tone: 'warn', text: t(`${KEY}.noLectures`) }
  }
  if (event.kind === 'holiday' && d.affects_classes)
    return { tone: 'warn', text: t(`${KEY}.noClasses`) }
  return null
}
</script>

<style scoped>
.ag__days {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ag__day {
  display: grid;
  grid-template-columns: 58px minmax(0, 1fr);
  gap: 12px;
  padding: 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 88%, transparent);
  animation: ot-settle 380ms var(--ot-ease-out) backwards;
  animation-delay: calc(min(var(--i), 12) * 30ms);
}

.ag__day.is-past {
  opacity: 0.72;
}

.ag__day.is-today {
  border-color: #e11d48;
  box-shadow: 0 0 0 1px #e11d48 inset;
}

/* A torn-off calendar leaf. */
.ag__date {
  align-self: start;
  display: grid;
  justify-items: center;
  padding: 6px 0;
  border-radius: 12px;
  background: linear-gradient(180deg, #0f766e 0 16px, var(--ot-surface-2) 16px);
  box-shadow: inset 0 0 0 1px var(--ot-border-soft);
}

.ag__day.is-today .ag__date {
  background: linear-gradient(180deg, #e11d48 0 16px, var(--ot-surface-2) 16px);
}

.ag__wd {
  margin-top: -4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #fff;
}

.ag__num {
  margin-top: 3px;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: 1.1;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ag__mon {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ag__events {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ag__event {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px 10px;
  border: 1px solid color-mix(in srgb, var(--tone) 22%, var(--ot-border-soft));
  border-inline-start: 3px solid var(--tone);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 6%, var(--ot-surface));
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.ag__event:hover {
  background: color-mix(in srgb, var(--tone) 12%, var(--ot-surface));
  transform: translateY(-1px);
}

.ag__event:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ag__event.is-lecture {
  padding-block: 6px;
}

.ag__event.is-cancelled strong {
  text-decoration: line-through;
  opacity: 0.7;
}

.ag__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 9px;
  background: color-mix(in srgb, var(--tone) 15%, transparent);
  color: var(--tone);
  font-size: 13px;
}

.ag__text {
  flex: 1;
  display: grid;
  gap: 1px;
  min-width: 0;
}

.ag__text strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.ag__text small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.ag__tag {
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-weight: 600;
}

.ag__badge {
  flex: none;
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.ag__badge.is-ok {
  background: color-mix(in srgb, #059669 14%, transparent);
  color: #047857;
}

.ag__badge.is-warn {
  background: color-mix(in srgb, #d97706 14%, transparent);
  color: #92400e;
}

.ag__badge.is-danger {
  background: color-mix(in srgb, #e11d48 12%, transparent);
  color: #be123c;
}

.ag__badge.is-info {
  background: color-mix(in srgb, #0284c7 12%, transparent);
  color: #075985;
}

.ag__badge.is-muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.ag__empty {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 40px 16px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  text-align: center;
}

.ag__empty-icon {
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 14px;
  background: color-mix(in srgb, #0d9488 12%, transparent);
  color: #0f766e;
  font-size: 20px;
}

.ag__empty p {
  margin: 0;
  max-width: 360px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

@media (max-width: 560px) {
  .ag__day {
    grid-template-columns: 48px minmax(0, 1fr);
    gap: 8px;
    padding: 8px;
  }

  .ag__event {
    flex-wrap: wrap;
    gap: 8px;
  }

  .ag__badge {
    margin-inline-start: 38px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ag__day {
    animation: none;
  }
}
</style>

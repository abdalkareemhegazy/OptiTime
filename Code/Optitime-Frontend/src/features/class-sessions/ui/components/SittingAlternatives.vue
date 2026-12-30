<template>
  <section class="alt" :aria-label="t(`${KEY}.sitting.alternatives.title`)">
    <header class="alt__head">
      <h3>
        <i class="bi bi-lightning-charge" aria-hidden="true"></i>
        {{ t(`${KEY}.sitting.alternatives.title`) }}
      </h3>
      <button
        v-if="!state.loaded || state.error"
        type="button"
        class="alt__go"
        :disabled="state.loading"
        @click="$emit('suggest')"
      >
        <i
          :class="state.loading ? 'bi bi-arrow-repeat alt__spin' : 'bi bi-magic'"
          aria-hidden="true"
        ></i>
        {{
          state.loading
            ? t(`${KEY}.sitting.alternatives.loading`)
            : t(`${KEY}.sitting.alternatives.suggest`)
        }}
      </button>
      <span v-else class="alt__took">{{ took }}</span>
    </header>

    <p v-if="!state.loaded && !state.loading && !state.error" class="alt__hint">
      {{ t(`${KEY}.sitting.alternatives.hint`) }}
    </p>
    <p v-if="state.error" class="alt__hint is-error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ state.error }}
    </p>
    <p v-else-if="state.loaded && !state.items.length" class="alt__hint">
      <i class="bi bi-calendar-x" aria-hidden="true"></i>{{ t(`${KEY}.sitting.alternatives.none`) }}
    </p>

    <ol v-if="state.items.length" class="alt__list">
      <li
        v-for="(place, index) in state.items"
        :key="`${place.kind}-${place.date}-${place.start}-${place.room?.id}`"
        class="opt"
        :class="[`is-${place.kind}`, { 'is-best': index === 0 }]"
        :style="{ '--i': index }"
      >
        <span class="opt__score" :class="`is-${band(place.score)}`" aria-hidden="true">{{
          place.score
        }}</span>
        <span class="opt__body">
          <span class="opt__when">
            <i
              :class="place.kind === 'room' ? 'bi bi-door-open' : 'bi bi-calendar-event'"
              aria-hidden="true"
            ></i>
            <template v-if="place.kind === 'room'">{{
              t(`${KEY}.sitting.alternatives.sameTime`)
            }}</template>
            <template v-else>
              {{ sayDate(place.date) }}
              <bdi dir="ltr">{{ place.start }}–{{ place.end }}</bdi>
            </template>
          </span>
          <span class="opt__room">
            <bdi>{{ place.room?.code }}</bdi>
            <small v-if="place.room?.building">{{ localName(place.room.building) }}</small>
            <small>{{
              t(`${KEY}.sitting.alternatives.seats`, { n: place.room?.capacity ?? 0 })
            }}</small>
          </span>
          <span class="opt__chips">
            <span v-for="reason in place.reasons" :key="reason" class="is-good">{{
              t(`${KEY}.sitting.alternatives.reasons.${reason}`)
            }}</span>
            <span v-if="place.kind === 'move' && place.impact?.students_busy" class="is-warn">
              <i class="bi bi-people" aria-hidden="true"></i
              >{{
                t(`${KEY}.sitting.alternatives.studentsBusy`, {
                  n: place.impact.students_busy,
                  of: place.impact.students,
                })
              }}
            </span>
          </span>
        </span>
        <button type="button" class="opt__pick" @click="$emit('pick', place)">
          {{ t(`${KEY}.sitting.alternatives.pick`) }}
        </button>
      </li>
    </ol>
  </section>
</template>

<script setup>
/**
 * The best places for a lecture on its date, the rest of the timetable kept
 * (Phase 6, step 9, part 4): another room at its own time, or another time in
 * the coming days, each scored with what it costs the students and the
 * teacher. Picking one opens the change's form filled in with it, checked
 * again before anything is saved.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { numberFormat, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.termSessions'

const props = defineProps({
  /** `{ loading, loaded, error, items, tookMs }` */
  state: { type: Object, required: true },
})

defineEmits(['suggest', 'pick'])
const { t, locale } = useI18n()

const took = computed(() =>
  t(`${KEY}.sitting.alternatives.took`, {
    seconds: numberFormat(locale.value, {
      maximumFractionDigits: 1,
    }).format((Number(props.state.tookMs) || 0) / 1000),
  }),
)

function band(score) {
  if (score >= 75) return 'high'
  if (score >= 50) return 'mid'
  return 'low'
}
</script>

<style scoped>
.alt {
  display: grid;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid color-mix(in srgb, #7c3aed 22%, var(--ot-border-soft));
  border-radius: var(--ot-r-lg);
  background: linear-gradient(
    135deg,
    color-mix(in srgb, #7c3aed 6%, var(--ot-surface)),
    var(--ot-surface) 70%
  );
}

.alt__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.alt__head h3 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #5b21b6;
}

.alt__go {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 14px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, #7c3aed, #6d28d9);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
}

.alt__go:disabled {
  opacity: 0.7;
  cursor: progress;
}

.alt__go:focus-visible,
.opt__pick:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.alt__spin {
  animation: ot-spin 0.9s linear infinite;
}

.alt__took {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.alt__hint {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.alt__hint.is-error {
  color: #b91c1c;
}

.alt__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.opt {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 8px 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  animation: ot-settle 0.3s var(--ot-ease) both;
  animation-delay: calc(var(--i) * 45ms);
}

.opt.is-best {
  border-color: color-mix(in srgb, #7c3aed 40%, var(--ot-border-soft));
}

.opt__score {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  border: 3px solid var(--tone, #94a3b8);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.opt__score.is-high {
  --tone: #059669;
}

.opt__score.is-mid {
  --tone: #d97706;
}

.opt__body {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.opt__when {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.opt__room {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.opt__room small {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.opt__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.opt__chips span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.opt__chips .is-good {
  background: color-mix(in srgb, #059669 10%, transparent);
  color: #047857;
}

.opt__chips .is-warn {
  background: color-mix(in srgb, #d97706 12%, transparent);
  color: #92400e;
}

.opt__pick {
  padding: 6px 12px;
  border: 1px solid color-mix(in srgb, #7c3aed 35%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #5b21b6;
  cursor: pointer;
  white-space: nowrap;
}

.opt__pick:hover {
  background: color-mix(in srgb, #7c3aed 8%, var(--ot-surface));
}

@media (max-width: 520px) {
  .opt {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .opt__pick {
    grid-column: 1 / -1;
    justify-self: stretch;
  }
}

@media (prefers-reduced-motion: reduce) {
  .alt__spin,
  .opt {
    animation: none;
  }
}
</style>

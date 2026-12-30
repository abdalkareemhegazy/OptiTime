<template>
  <section class="sm" :aria-label="t(`${KEY}.smart.title`)">
    <header class="sm__head">
      <span class="sm__icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
      <div>
        <h4>{{ t(`${KEY}.smart.title`) }}</h4>
        <p>
          {{
            open
              ? t(countKey(`${KEY}.smart.open`, open, { hundred: true }), { count: open })
              : t(`${KEY}.smart.none`)
          }}
        </p>
      </div>
    </header>

    <ol v-if="places.length" class="sm__list">
      <li v-for="place in places" :key="place.rank">
        <button
          type="button"
          class="sm__place"
          :class="{ 'is-hot': hot === place.rank }"
          :disabled="!movable"
          @mouseenter="$emit('hover', place.rank)"
          @mouseleave="$emit('hover', 0)"
          @focus="$emit('hover', place.rank)"
          @blur="$emit('hover', 0)"
          @click="$emit('pick', place)"
        >
          <b class="sm__rank">{{ place.rank }}</b>
          <span class="sm__when">
            <strong>{{ dayName(place.day) }}</strong>
            <span dir="ltr">{{ place.start }}–{{ place.end }}</span>
          </span>
          <span class="sm__room">
            <i class="bi bi-door-open" aria-hidden="true"></i>
            {{ place.roomName }}
            <small v-if="place.rooms > 1">{{
              t(`${KEY}.smart.moreRooms`, { count: place.rooms - 1 })
            }}</small>
          </span>
          <span class="sm__why">
            <span v-for="reason in place.reasons" :key="reason" class="sm__chip">
              {{ t(`${KEY}.smart.reasons.${reason}`) }}
            </span>
          </span>
          <i class="bi bi-box-arrow-in-down-left sm__go" aria-hidden="true"></i>
        </button>
      </li>
    </ol>
    <p v-if="!movable && places.length" class="sm__note">{{ t(`${KEY}.smart.readOnly`) }}</p>
  </section>
</template>

<script setup>
/**
 * Smart placement for the lecture picked: every place it could go without a
 * clash, counted, and the best of them ranked with why — a room its size,
 * the same room, a lighter day for its teacher, its group's week spread out,
 * close to where it is. Pointing at one shows it on the board; choosing one
 * moves the lecture there.
 */
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'

const KEY = 'pages.timetableStudio'

defineProps({
  places: { type: Array, default: () => [] },
  open: { type: Number, default: 0 },
  hot: { type: Number, default: 0 },
  movable: { type: Boolean, default: false },
  dayName: { type: Function, default: (day) => day },
})

defineEmits(['hover', 'pick'])

const { t } = useI18n()
</script>

<style scoped>
.sm {
  display: grid;
  gap: 10px;
  padding: 14px;
  border-top: 1px solid var(--ot-border);
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface)),
    var(--ot-surface)
  );
}

.sm__head {
  display: flex;
  align-items: center;
  gap: 10px;
}

.sm__head h4 {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.sm__head p {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sm__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
}

.sm__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sm__place {
  display: grid;
  grid-template-columns: auto 1fr auto;
  grid-template-areas:
    'rank when go'
    'rank room go'
    'rank why go';
  gap: 2px 10px;
  align-items: center;
  width: 100%;
  padding: 8px 10px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.sm__place:hover:not(:disabled),
.sm__place.is-hot {
  border-color: var(--ot-brand-300);
  box-shadow: 0 8px 20px -14px rgba(74, 50, 207, 0.7);
  transform: translateY(-1px);
}

.sm__place:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sm__place:disabled {
  cursor: default;
}

.sm__rank {
  grid-area: rank;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  background: var(--ot-brand-500);
  color: #fff;
  font-size: var(--ot-t-xs);
}

.sm__when {
  grid-area: when;
  display: flex;
  flex-wrap: wrap;
  gap: 0 8px;
  font-size: var(--ot-t-sm);
}

.sm__when span {
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.sm__room {
  grid-area: room;
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sm__room small {
  font-weight: 600;
  color: var(--ot-text-faint);
}

.sm__why {
  grid-area: why;
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.sm__chip {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-50);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
}

.sm__go {
  grid-area: go;
  color: var(--ot-brand-500);
}

.sm__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

@media (prefers-reduced-motion: reduce) {
  .sm__place {
    transition: none;
  }
}
</style>

<template>
  <div class="wp">
    <div class="wp__strip" role="img" :aria-label="summary">
      <template v-for="(slot, index) in shape.slots" :key="slot.start">
        <span
          v-if="index > 0 && gapMinutes > 0"
          class="wp__gap"
          :style="{ flex: gapMinutes }"
        ></span>
        <span
          class="wp__slot"
          :class="{ 'is-blocked': slot.blocked }"
          :title="`${slot.start} – ${slot.end}`"
        >
          <span class="wp__slot-time">{{ slot.start }}</span>
        </span>
      </template>
      <p v-if="!shape.slots.length" class="wp__none">{{ t(`${KEY}.preview.noSlots`) }}</p>
    </div>

    <p class="wp__legend">
      <span class="wp__key"><i class="wp__swatch"></i>{{ t(`${KEY}.preview.open`) }}</span>
      <span class="wp__key"
        ><i class="wp__swatch wp__swatch--blocked"></i>{{ t(`${KEY}.preview.break`) }}</span
      >
      <span v-if="gapMinutes > 0" class="wp__key"
        ><i class="wp__swatch wp__swatch--gap"></i
        >{{ t(`${KEY}.preview.gap`, { count: gapMinutes }) }}</span
      >
    </p>

    <ul class="wp__facts">
      <li>
        <strong>{{ shape.teachingHoursPerDay }}</strong>
        <span>{{ t(`${KEY}.preview.perDay`) }}</span>
      </li>
      <li>
        <strong>{{ shape.dayCount }}</strong>
        <span>{{ t(`${KEY}.preview.days`) }}</span>
      </li>
      <li>
        <strong>{{ shape.teachingHoursPerWeek }}</strong>
        <span>{{ t(`${KEY}.preview.perWeek`) }}</span>
      </li>
      <li>
        <strong>{{ longestLecture }}</strong>
        <span>{{ t(`${KEY}.preview.longest`) }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.constraintsManagement'

const props = defineProps({
  /** The week shape from weekShape(): start times, days and the hours they make. */
  shape: { type: Object, required: true },
  gapMinutes: { type: Number, default: 0 },
})

const { t } = useI18n()

const summary = computed(() =>
  t(`${KEY}.preview.summary`, {
    open: props.shape.teachingHoursPerDay,
    blocked: props.shape.blockedStarts,
  }),
)

/** The longest single lecture this day could hold, in hours. */
const longestLecture = computed(
  () => Math.round((props.shape.longestLectureMinutes / 60) * 10) / 10,
)
</script>

<style scoped>
.wp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

/* One day of the week, drawn to scale; every study day has this same shape. */
.wp__strip {
  display: flex;
  align-items: stretch;
  gap: 0;
  min-height: 46px;
  padding: 5px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  overflow: hidden;
}

.wp__slot {
  position: relative;
  display: grid;
  place-items: center;
  min-width: 0;
  border-radius: 6px;
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
  color: #065f46;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  animation: slot-in 420ms var(--ot-ease-out) backwards;
}

.wp__slot.is-blocked {
  background: repeating-linear-gradient(135deg, #fde68a 0 5px, #fef3c7 5px 10px);
  color: #92400e;
}

@keyframes slot-in {
  from {
    opacity: 0;
    transform: scaleY(0.5);
  }
}

.wp__slot-time {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  padding-inline: 2px;
}

.wp__gap {
  min-width: 2px;
}

.wp__none {
  margin: 0;
  padding: 10px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.wp__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.wp__key {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.wp__swatch {
  width: 12px;
  height: 8px;
  border-radius: 3px;
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
}

.wp__swatch--blocked {
  background: repeating-linear-gradient(135deg, #fde68a 0 4px, #fef3c7 4px 8px);
}

.wp__swatch--gap {
  background: var(--ot-border);
}

.wp__facts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.wp__facts li {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.wp__facts strong {
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.wp__facts span {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

@media (max-width: 560px) {
  .wp__facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .wp__slot-time {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .wp__slot {
    animation: none;
  }
}
</style>

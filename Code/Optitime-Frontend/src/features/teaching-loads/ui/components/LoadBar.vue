<template>
  <span class="lbar" :class="[`is-${status}`, { 'is-large': large }]">
    <span class="lbar__track" role="img" :aria-label="label">
      <span
        v-if="band"
        class="lbar__band"
        :style="{ insetInlineStart: `${band.from}%`, inlineSize: `${band.size}%` }"
      ></span>
      <span class="lbar__fill" :style="{ inlineSize: `${share(load)}%` }"></span>
      <span
        v-if="scheduled !== null"
        class="lbar__tick"
        :style="{ insetInlineStart: `${share(scheduled)}%` }"
      ></span>
    </span>
    <span class="lbar__text">
      <b>{{ hoursText(load) }}</b>
      <small>{{ rangeText }}</small>
    </span>
  </span>
</template>

<script setup>
/**
 * A teacher's week as a bar against their limits: the allowed range shaded,
 * the load as a bar in its status's colour, and a tick where the published
 * timetable's hours reach. Every bar of a list shares one scale, so they
 * read against each other.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/teaching-loads/model/composables/useTeachingLoadsPage'
import { number } from '@/lib/formats'
import { hoursOf } from '@/lib/clock'

const props = defineProps({
  /** Minutes a week. */
  load: { type: Number, default: 0 },
  /** Minutes the published timetable places, or null with nothing published. */
  scheduled: { type: Number, default: null },
  /** Hours a week, or null. */
  min: { type: Number, default: null },
  max: { type: Number, default: null },
  /** The minutes the whole track stands for. */
  scale: { type: Number, default: 60 },
  status: { type: String, default: 'unset' },
  large: { type: Boolean, default: false },
})

const { t } = useI18n()

function share(minutes) {
  return Math.max(0, Math.min(100, ((Number(minutes) || 0) / Math.max(props.scale, 1)) * 100))
}

const band = computed(() => {
  if (!props.min && !props.max) return null
  const from = share((props.min || 0) * 60)
  const to = props.max ? share(props.max * 60) : 100
  return { from, size: Math.max(0.8, to - from) }
})

function hoursText(minutes) {
  return t(`${KEY}.units.hours`, { n: number(hoursOf(minutes)) })
}

const rangeText = computed(() => {
  // "2–4" kept left to right inside Arabic, as the app writes its times.
  if (props.min && props.max)
    return t(`${KEY}.range.both`, {
      range: `⁦${number(props.min)}–${number(props.max)}⁩`,
    })
  if (props.max) return t(`${KEY}.range.max`, { max: number(props.max) })
  if (props.min) return t(`${KEY}.range.min`, { min: number(props.min) })
  return t(`${KEY}.range.none`)
})

const label = computed(() =>
  [
    t(`${KEY}.bar.load`, { n: hoursText(props.load) }),
    rangeText.value,
    props.scheduled !== null ? t(`${KEY}.bar.scheduled`, { n: hoursText(props.scheduled) }) : '',
    t(`${KEY}.statuses.${props.status}`),
  ]
    .filter(Boolean)
    .join(' · '),
)
</script>

<style scoped>
.lbar {
  --tone: #64748b;
  display: grid;
  grid-template-columns: minmax(80px, 1fr) auto;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.lbar.is-over {
  --tone: #e11d48;
}

.lbar.is-under {
  --tone: #d97706;
}

.lbar.is-within {
  --tone: #059669;
}

.lbar__track {
  position: relative;
  display: block;
  height: 14px;
  border-radius: 7px;
  background: var(--ot-surface-2);
  overflow: hidden;
}

.lbar.is-large .lbar__track {
  height: 20px;
  border-radius: 10px;
}

/* The allowed range: a quiet band behind the bar. */
.lbar__band {
  position: absolute;
  inset-block: 0;
  background: repeating-linear-gradient(
    135deg,
    color-mix(in srgb, #059669 16%, transparent) 0 5px,
    color-mix(in srgb, #059669 8%, transparent) 5px 10px
  );
  border-inline: 1.5px solid color-mix(in srgb, #059669 45%, transparent);
}

.lbar__fill {
  position: absolute;
  inset-block: 3px;
  inset-inline-start: 0;
  border-radius: 0 4px 4px 0;
  background: linear-gradient(90deg, color-mix(in srgb, var(--tone) 70%, #fff), var(--tone));
  transition: inline-size var(--ot-d-base) var(--ot-ease);
}

html[dir='rtl'] .lbar__fill {
  border-radius: 4px 0 0 4px;
  background: linear-gradient(270deg, color-mix(in srgb, var(--tone) 70%, #fff), var(--tone));
}

.lbar.is-large .lbar__fill {
  inset-block: 4px;
}

/* Where the published timetable's hours reach. */
.lbar__tick {
  position: absolute;
  inset-block: 0;
  width: 2px;
  margin-inline-start: -1px;
  border-radius: 1px;
  background: var(--ot-text);
  box-shadow: 0 0 0 1.5px var(--ot-surface);
}

.lbar__text {
  display: grid;
  justify-items: end;
  min-width: 64px;
  line-height: 1.2;
  font-variant-numeric: tabular-nums;
  text-align: end;
}

.lbar__text b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.lbar.is-large .lbar__text b {
  font-size: var(--ot-t-md);
}

.lbar__text small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

@media (prefers-reduced-motion: reduce) {
  .lbar__fill {
    transition: none;
  }
}
</style>

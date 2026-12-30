<template>
  <section class="kpi" :aria-label="t(`${KEY}.kpis.label`)">
    <button
      v-for="(item, index) in items"
      :key="item.key"
      type="button"
      class="kpi__tile"
      :class="[`is-${item.tone || 'neutral'}`, { 'is-hero': index === 0 }]"
      :style="{ '--i': index }"
      :title="item.hint || undefined"
      @click="$emit('open', item.key)"
    >
      <span v-if="index === 0" class="kpi__ring" aria-hidden="true">
        <svg viewBox="0 0 44 44">
          <circle class="kpi__ring-track" cx="22" cy="22" r="18" />
          <circle
            class="kpi__ring-fill"
            cx="22"
            cy="22"
            r="18"
            pathLength="100"
            :style="{ strokeDashoffset: 100 - Math.max(0, Math.min(100, Number(item.value) || 0)) }"
          />
        </svg>
        <i :class="item.icon"></i>
      </span>
      <span v-else class="kpi__icon" aria-hidden="true"><i :class="item.icon"></i></span>

      <span class="kpi__text">
        <span class="kpi__label">{{ item.label }}</span>
        <span class="kpi__value">
          {{ item.value }}<small v-if="item.suffix">{{ item.suffix }}</small>
        </span>
        <span v-if="item.note" class="kpi__note">
          <i v-if="item.noteIcon" :class="item.noteIcon" aria-hidden="true"></i>
          {{ item.note }}
        </span>
      </span>

      <span v-if="item.meter !== undefined" class="kpi__meter" aria-hidden="true"
        ><span
          :style="{ width: `${Math.round(Math.max(0, Math.min(1, item.meter)) * 100)}%` }"
        ></span
      ></span>
    </button>
  </section>
</template>

<script setup>
/**
 * The studio's figures, at a glance: the week's quality, what is placed, what
 * clashes, how full the rooms are, how the teachers' loads sit, what the
 * soft rules say. Each tile opens what explains it.
 */
import { useI18n } from 'vue-i18n'

const KEY = 'pages.timetableStudio'

defineProps({
  /**
   * [{ key, icon, label, value, suffix?, note?, noteIcon?, tone?, meter?, hint? }];
   * the first is the quality score, drawn as a ring.
   */
  items: { type: Array, default: () => [] },
})

defineEmits(['open'])

const { t } = useI18n()
</script>

<style scoped>
.kpi {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(168px, 1fr));
  gap: 10px;
}

.kpi__tile {
  --tone: var(--ot-brand-500);
  --tone-soft: color-mix(in srgb, var(--tone) 12%, var(--ot-surface));

  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  padding: 12px 14px 14px;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background:
    radial-gradient(
      circle at 100% 0%,
      color-mix(in srgb, var(--tone) 10%, transparent),
      transparent 60%
    ),
    var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  box-shadow: var(--ot-shadow-xs);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 60ms);
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.kpi__tile:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--tone) 40%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
}

.kpi__tile:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.kpi__tile.is-good {
  --tone: #0ca30c;
}

.kpi__tile.is-warning {
  --tone: #d97706;
}

.kpi__tile.is-critical {
  --tone: #d03b3b;
}

.kpi__tile.is-neutral {
  --tone: var(--ot-text-muted);
}

.kpi__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: var(--tone-soft);
  color: var(--tone);
  font-size: var(--ot-t-md);
}

.kpi__ring {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: 48px;
  height: 48px;
  color: var(--tone);
}

.kpi__ring svg {
  position: absolute;
  inset: 0;
  transform: rotate(-90deg);
}

.kpi__ring-track,
.kpi__ring-fill {
  fill: none;
  stroke-width: 5;
}

.kpi__ring-track {
  stroke: var(--tone-soft);
}

.kpi__ring-fill {
  stroke: var(--tone);
  stroke-linecap: round;
  stroke-dasharray: 100;
  transition: stroke-dashoffset var(--ot-d-slow) var(--ot-ease-out);
}

.kpi__text {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.kpi__label {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.kpi__value {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: 1.15;
  color: var(--ot-text);
}

.kpi__tile.is-hero .kpi__value {
  font-size: var(--ot-t-xl);
}

.kpi__value small {
  margin-inline-start: 3px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.kpi__note {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.kpi__meter {
  position: absolute;
  inset-inline: 14px;
  bottom: 7px;
  height: 3px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--tone-soft);
}

.kpi__meter span {
  display: block;
  height: 100%;
  border-radius: 2px;
  background: var(--tone);
  transition: width var(--ot-d-slow) var(--ot-ease-out);
}

/* A phone shows every figure, two across: a strip that scrolled sideways
   hid four of the six behind the edge, with nothing to say they were there. */
@media (max-width: 760px) {
  .kpi {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
  }

  .kpi__tile {
    min-width: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .kpi__tile {
    animation: none;
    transition: none;
  }
}
</style>

<template>
  <article class="qc" :class="{ 'is-flat': flat }">
    <header class="qc__head">
      <h3>{{ title || t(`${KEY}.analytics.score`) }}</h3>
      <span v-if="measured" class="qc__status" :class="`is-${tone}`">
        <i :class="TONE_ICON[tone]" aria-hidden="true"></i>
        {{ t(`${KEY}.analytics.tone.${tone}`) }}
      </span>
    </header>

    <p class="qc__hero">{{ measured ? number(quality.score, 0) : '—' }}<small>/100</small></p>
    <p v-if="hasMinimum" class="qc__minimum" :class="{ 'is-below': below }">
      <i :class="below ? 'bi bi-x-circle' : 'bi bi-check-circle'" aria-hidden="true"></i>
      {{
        below
          ? t(`${KEY}.quality.below`, { minimum: number(quality.minimum, 0) })
          : t(`${KEY}.quality.minimum`, { minimum: number(quality.minimum, 0) })
      }}
    </p>
    <slot name="lead" />

    <ul class="qc__rules">
      <li
        v-for="rule in quality.rules || []"
        :key="rule.key"
        class="qc__rule"
        :class="{ 'is-out': !rule.counts }"
      >
        <span class="qc__label">
          {{ ruleName(rule.key) }}
          <small>{{ ruleState(rule) }}</small>
        </span>
        <span class="qc__value">{{ number(rule.score, 0) }}</span>
        <span class="qc__track" aria-hidden="true"
          ><span
            :style="{ width: `${Math.max(0, Math.min(100, Number(rule.score) || 0))}%` }"
          ></span
        ></span>
        <span v-if="rule.counts && figures(rule)" class="qc__figures">{{ figures(rule) }}</span>
      </li>
    </ul>
    <p class="qc__note">{{ t(`${KEY}.quality.note`) }}</p>
    <slot />
  </article>
</template>

<script setup>
/**
 * A week's quality out of 100 from the eight soft rules (Phase 6, step 8):
 * the score and what it means, the minimum a version is submitted with when
 * one is set, and each rule with its weight, its own score and the figures
 * behind it. The board's analytics and the versions page show the same card.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { qualityTone, ruleFigures } from '@/features/coordinator-schedule/lib/conflictText'
import { numberFormat } from '@/lib/formats'

const KEY = 'pages.timetableStudio'
const TONE_ICON = {
  good: 'bi bi-check-circle-fill',
  warning: 'bi bi-exclamation-triangle-fill',
  critical: 'bi bi-x-octagon-fill',
  neutral: 'bi bi-dash-circle',
}

const props = defineProps({
  /** { score, minimum, rules: [{ key, enabled, weight, counts, score, units, figures }] } */
  quality: { type: Object, required: true },
  /** The names the figures need (`conflictText`'s reader); without it no figures show. */
  names: { type: Object, default: null },
  title: { type: String, default: '' },
  /** Without its own frame, inside another card. */
  flat: { type: Boolean, default: false },
})

const { t, te, locale } = useI18n()

const measured = computed(() => props.quality.score !== null && props.quality.score !== undefined)
const hasMinimum = computed(
  () => props.quality.minimum !== null && props.quality.minimum !== undefined,
)
const below = computed(
  () => measured.value && hasMinimum.value && props.quality.score < props.quality.minimum,
)
const tone = computed(() => qualityTone(props.quality.score))

function number(value, digits = 2) {
  return numberFormat(locale.value, { maximumFractionDigits: digits }).format(Number(value) || 0)
}

function ruleState(rule) {
  if (!rule.enabled || !rule.weight) return t(`${KEY}.quality.off`)
  if (!rule.units) return t(`${KEY}.quality.nothing`)
  return t(`${KEY}.quality.weight`, { weight: number(rule.weight) })
}

/** A rule by the name the constraints page gives it. */
function ruleName(key) {
  const own = `pages.constraintsManagement.rules.soft.${key}.name`
  return te(own) ? t(own) : key
}

function figures(rule) {
  return props.names ? ruleFigures(rule, props.names) : ''
}
</script>

<style scoped>
.qc {
  display: grid;
  gap: 8px;
  padding: 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.qc.is-flat {
  padding: 0;
  border: 0;
  background: none;
}

.qc__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.qc__head h3 {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.qc__status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.qc__status.is-good {
  background: #ecfdf3;
}

.qc__status.is-good i {
  color: #0ca30c;
}

.qc__status.is-warning {
  background: #fff7e6;
}

.qc__status.is-warning i {
  color: #d97706;
}

.qc__status.is-critical {
  background: #fff1f2;
}

.qc__status.is-critical i {
  color: #d03b3b;
}

.qc__hero {
  margin: 0;
  font-size: 3rem;
  font-weight: 700;
  line-height: 1;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.qc__hero small {
  margin-inline-start: 4px;
  font-size: var(--ot-t-base);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.qc__minimum {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #067647;
}

.qc__minimum.is-below {
  color: #b42318;
}

.qc__rules {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.qc__rule {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 3px 8px;
  align-items: center;
}

.qc__rule.is-out {
  opacity: 0.55;
}

.qc__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.qc__label small {
  margin-inline-start: 6px;
  font-weight: 600;
  color: var(--ot-text-faint);
}

.qc__value {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.qc__track {
  grid-column: 1 / -1;
  height: 6px;
  overflow: hidden;
  border-radius: 3px;
  background: #e6effc;
}

.qc__track span {
  display: block;
  height: 100%;
  border-radius: 3px;
  background: #2a78d6;
}

.qc__figures {
  grid-column: 1 / -1;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.qc__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}
</style>

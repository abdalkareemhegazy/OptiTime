<template>
  <AppSidePanel
    :close-label="t(`${KEY}.forecast.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`, { term: termName })"
    icon="bi bi-graph-up-arrow"
    :open="open"
    :title="t(`${KEY}.forecast.title`)"
    tone="violet"
    @close="$emit('close')"
  >
    <div class="fp">
      <!-- The formula, as the estimate applies it -->
      <ol class="fp__formula" :aria-label="t(`${KEY}.forecast.formulaLabel`)">
        <li class="fp__term is-plan">
          <i class="bi bi-journals" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.formula.plans`) }}
        </li>
        <li class="fp__op" aria-hidden="true">+</li>
        <li class="fp__term is-returning">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.formula.returning`, { percent: percentText }) }}
        </li>
        <li class="fp__op" aria-hidden="true">=</li>
        <li class="fp__term is-total">
          <i class="bi bi-people-fill" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.formula.expected`) }}
        </li>
        <li class="fp__op" aria-hidden="true">÷</li>
        <li class="fp__term is-seats">
          <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.formula.seats`) }}
        </li>
        <li class="fp__op" aria-hidden="true">=</li>
        <li class="fp__term is-sections">
          <i class="bi bi-collection-fill" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.formula.sections`) }}
        </li>
      </ol>

      <!-- What the run assumes -->
      <form class="fp__params" novalidate @submit.prevent="$emit('preview')">
        <div class="fp__param fp__param--wide">
          <label for="forecast-repeat" class="fp__label">
            {{ t(`${KEY}.forecast.repeat`) }}
            <output for="forecast-repeat" class="fp__out">{{ shownPercent }}%</output>
          </label>
          <input
            id="forecast-repeat"
            class="fp__range"
            type="range"
            min="0"
            max="100"
            step="5"
            :value="forecast.options.repeat_percent"
            :style="{ '--p': `${shownPercent}%` }"
            @input="$emit('option', 'repeat_percent', Number($event.target.value))"
          />
          <small class="fp__hint">{{ t(`${KEY}.forecast.repeatHint`) }}</small>
        </div>
        <div v-for="kind in ['theory', 'lab']" :key="kind" class="fp__param">
          <label :for="`forecast-${kind}`" class="fp__label">
            {{ t(`${KEY}.forecast.capacity.${kind}`) }}
          </label>
          <input
            :id="`forecast-${kind}`"
            class="fp__input"
            type="number"
            inputmode="numeric"
            min="1"
            :max="LIMITS.capacity"
            :placeholder="t(`${KEY}.forecast.capacityPlaceholder`)"
            :value="forecast.options[`${kind}_capacity`]"
            @input="$emit('option', `${kind}_capacity`, $event.target.value)"
          />
          <small class="fp__hint">
            {{
              t(`${KEY}.forecast.capacityHint`, { seats: defaults?.[`${kind}_capacity`] ?? '—' })
            }}
          </small>
        </div>
        <div class="fp__run">
          <AppButton
            icon="bi bi-arrow-repeat"
            :loading="forecast.loading"
            :disabled="forecast.applying"
            type="submit"
          >
            {{ t(`${KEY}.forecast.preview`) }}
          </AppButton>
        </div>
      </form>

      <p v-if="forecast.error" class="fp__error" role="alert">{{ forecast.error }}</p>

      <template v-if="result">
        <p v-if="ahead > 0" class="fp__note">
          <i class="bi bi-calendar-plus" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.ahead`) }}
        </p>
        <p v-if="result.position?.type === 'summer'" class="fp__note">
          <i class="bi bi-sun" aria-hidden="true"></i>
          {{ t(`${KEY}.forecast.summer`) }}
        </p>

        <!-- What applying would do -->
        <ul class="fp__summary" :class="{ 'is-busy': forecast.loading }">
          <li
            v-for="(action, index) in ACTIONS"
            :key="action"
            class="fp__count"
            :class="`is-${action}`"
            :style="{ '--s': index }"
          >
            <i :class="ACTION_ICONS[action]" aria-hidden="true"></i>
            <span>{{ t(`${KEY}.forecast.actions.${action}`) }}</span>
            <b>{{ result.summary?.[action] ?? 0 }}</b>
          </li>
        </ul>

        <p v-if="!result.proposals.length" class="fp__empty">
          {{ t(`${KEY}.forecast.empty`) }}
        </p>
        <p v-else-if="!writable" class="fp__empty">{{ t(`${KEY}.forecast.nothing`) }}</p>

        <div class="fp__groups" :class="{ 'is-busy': forecast.loading }">
          <component
            :is="WRITES.includes(group.action) ? 'section' : 'details'"
            v-for="group in groups"
            :key="group.action"
            class="fp__group"
            :class="`is-${group.action}`"
          >
            <component
              :is="WRITES.includes(group.action) ? 'h3' : 'summary'"
              class="fp__group-head"
            >
              <i :class="ACTION_ICONS[group.action]" aria-hidden="true"></i>
              {{ t(`${KEY}.forecast.groups.${group.action}`, { count: group.items.length }) }}
            </component>
            <ul class="fp__list">
              <li
                v-for="item in group.items"
                :key="item.course.id"
                class="fp__item"
                :class="{ 'is-skipped': item.skipped || skipped(item) }"
              >
                <label v-if="WRITES.includes(group.action)" class="fp__check">
                  <input
                    type="checkbox"
                    :checked="!skipped(item)"
                    :aria-label="t(`${KEY}.forecast.include`, { course: item.course.code })"
                    @change="$emit('toggle', item.course.id)"
                  />
                  <span class="fp__box" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                </label>
                <span class="fp__course">
                  <code dir="ltr">{{ item.course.code }}</code>
                  <span class="fp__course-name">{{ localName(item.course) }}</span>
                </span>
                <span class="fp__changes">
                  <span v-for="change in changes(item)" :key="change.key" class="fp__change">
                    <small>{{ t(`${KEY}.forecast.figures.${change.key}`) }}</small>
                    <template v-if="change.before !== null">
                      <s>{{ change.before }}</s>
                      <i class="bi bi-arrow-right fp__arrow" aria-hidden="true"></i>
                    </template>
                    <b>{{ change.after }}</b>
                  </span>
                  <span v-if="group.action === 'keep'" class="fp__why">
                    {{
                      t(
                        `${KEY}.forecast.keepWhy.${item.status === 'confirmed' ? 'confirmed' : 'adjusted'}`,
                      )
                    }}
                  </span>
                  <span
                    v-if="group.action === 'update' && item.first_estimate"
                    class="fp__why is-first"
                  >
                    <i class="bi bi-stars" aria-hidden="true"></i>
                    {{ t(`${KEY}.forecast.firstEstimate`) }}
                  </span>
                  <span
                    v-else-if="group.action === 'update' && !changes(item).length"
                    class="fp__why is-first"
                  >
                    <i class="bi bi-diagram-3" aria-hidden="true"></i>
                    {{ t(`${KEY}.forecast.breakdownChanged`) }}
                  </span>
                  <span v-if="item.estimate?.source === 'catalogue'" class="fp__why is-catalogue">
                    <i class="bi bi-book" aria-hidden="true"></i>
                    {{ t(`${KEY}.source.catalogue`) }}
                  </span>
                </span>
              </li>
            </ul>
          </component>
        </div>
      </template>

      <p v-else-if="forecast.loading" class="fp__wait">
        <i class="bi bi-arrow-repeat fp__spin" aria-hidden="true"></i>
        {{ t(`${KEY}.forecast.previewing`) }}
      </p>
    </div>

    <template #foot>
      <div class="fp__foot">
        <AppButton variant="quiet" @click="$emit('close')">
          {{ t(`${KEY}.forecast.close`) }}
        </AppButton>
        <AppButton
          :disabled="!toWrite || forecast.loading"
          icon="bi bi-check2-all"
          :loading="forecast.applying"
          variant="primary"
          @click="$emit('apply')"
        >
          {{ t(`${KEY}.forecast.apply`, { count: toWrite }) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * The estimate for a term: the formula it applies, what it assumes (the
 * share of earlier failures expected back, and a section's seats when every
 * course should use the same), and a preview of what applying it would do
 * to each course: added, updated, kept as people decided, unchanged, or
 * left cancelled. Courses to add or update can be left out one by one.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import {
  ACTION_ICONS,
  ACTIONS,
  changes,
  groupProposals,
  KEY,
  LIMITS,
  WRITES,
} from '@/features/offerings/lib/offerings'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  term: { type: Object, default: null },
  /** The panel's state: options, result, skipped courses, loading and applying. */
  forecast: { type: Object, required: true },
  toWrite: { type: Number, default: 0 },
  defaults: { type: Object, default: null },
})

defineEmits(['close', 'option', 'preview', 'toggle', 'apply'])

const { t } = useI18n()

const termName = computed(() => localName(props.term))
const result = computed(() => props.forecast.result)
const groups = computed(() => groupProposals(result.value?.proposals ?? []))
const writable = computed(() =>
  (result.value?.proposals ?? []).some((item) => WRITES.includes(item.action)),
)
const ahead = computed(() => Number(result.value?.position?.years_ahead) || 0)
/** Kept left to right inside an Arabic sentence, as the slider shows it. */
const percentText = computed(() => `\u2066${shownPercent.value}%\u2069`)
const shownPercent = computed(() =>
  Math.min(100, Math.max(0, Math.trunc(Number(props.forecast.options.repeat_percent) || 0))),
)

function skipped(item) {
  return props.forecast.skip.includes(item.course.id)
}
</script>

<style scoped>
.fp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

/* ---- The formula ---------------------------------------------------------------------- */

.fp__formula {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 12px;
  border-radius: 14px;
  background:
    radial-gradient(circle at 0 0, color-mix(in srgb, #a78bfa 22%, transparent), transparent 60%),
    linear-gradient(135deg, #f5f3ff, #eef2ff);
  list-style: none;
}

.fp__term {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: 0 1px 0 color-mix(in srgb, #6d28d9 12%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #4c1d95;
  animation: pop 380ms var(--ot-ease-out) backwards;
}

.fp__term.is-returning {
  color: #92400e;
}

.fp__term.is-total,
.fp__term.is-sections {
  background: #4f46e5;
  color: #fff;
}

.fp__op {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: color-mix(in srgb, #6d28d9 12%, transparent);
  font-family: system-ui, sans-serif;
  font-size: var(--ot-t-base);
  font-weight: 600;
  line-height: 1;
  color: #5b21b6;
}

@keyframes pop {
  from {
    opacity: 0;
    transform: scale(0.9);
  }
}

/* ---- The parameters -------------------------------------------------------------------- */

.fp__params {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  padding: 14px 16px;
  border: 1px solid var(--ot-border);
  border-radius: 14px;
  background: var(--ot-surface);
}

.fp__param {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.fp__param--wide {
  grid-column: 1 / -1;
}

.fp__label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.fp__out {
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 16%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #92400e;
  font-variant-numeric: tabular-nums;
}

.fp__range {
  width: 100%;
  height: 8px;
  border-radius: 99px;
  background: linear-gradient(
    90deg,
    #f59e0b var(--p),
    color-mix(in srgb, var(--ot-amber) 16%, var(--ot-surface-3)) var(--p)
  );
  appearance: none;
  cursor: pointer;
}

html[dir='rtl'] .fp__range {
  background: linear-gradient(
    -90deg,
    #f59e0b var(--p),
    color-mix(in srgb, var(--ot-amber) 16%, var(--ot-surface-3)) var(--p)
  );
}

.fp__range::-webkit-slider-thumb {
  width: 20px;
  height: 20px;
  border: 3px solid #fff;
  border-radius: 50%;
  background: #d97706;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
  appearance: none;
}

.fp__range::-moz-range-thumb {
  width: 16px;
  height: 16px;
  border: 3px solid #fff;
  border-radius: 50%;
  background: #d97706;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
}

.fp__range:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.fp__input {
  width: 100%;
  height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.fp__input:focus {
  outline: none;
  border-color: #6366f1;
  box-shadow: var(--ot-ring);
}

.fp__hint {
  font-size: var(--ot-t-2xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

.fp__run {
  grid-column: 1 / -1;
  display: flex;
  justify-content: flex-end;
}

.fp__error {
  margin: 0;
  padding: 10px 13px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  color: #be123c;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.fp__note {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-cyan) 9%, var(--ot-surface));
  color: #0e7490;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

/* ---- What applying would do ---------------------------------------------------------- */

.fp__summary {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.fp__count {
  display: grid;
  justify-items: center;
  gap: 2px;
  padding: 9px 6px;
  border-radius: 12px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-align: center;
  animation: pop 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 50ms);
}

.fp__count b {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.fp__count.is-add {
  background: color-mix(in srgb, var(--ot-emerald) 12%, var(--ot-surface));
  color: #047857;
}

.fp__count.is-update {
  background: color-mix(in srgb, #6366f1 11%, var(--ot-surface));
  color: #4338ca;
}

.fp__count.is-keep {
  background: color-mix(in srgb, var(--ot-violet) 10%, var(--ot-surface));
  color: #6d28d9;
}

.fp__empty,
.fp__wait {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.fp__spin {
  animation: ot-spin 900ms linear infinite;
}

.fp__groups {
  display: grid;
  gap: 10px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.fp__groups.is-busy,
.fp__summary.is-busy {
  opacity: 0.55;
  pointer-events: none;
}

.fp__group {
  border: 1px solid var(--ot-border);
  border-radius: 14px;
  background: var(--ot-surface);
  overflow: hidden;
}

.fp__group-head {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  padding: 10px 14px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

summary.fp__group-head {
  cursor: pointer;
}

summary.fp__group-head:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.fp__group.is-add .fp__group-head {
  color: #047857;
}

.fp__group.is-update .fp__group-head {
  color: #4338ca;
}

.fp__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.fp__item {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 4px 10px;
  padding: 9px 14px;
  border-top: 1px solid var(--ot-border-soft);
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.fp__item:first-child {
  border-top: none;
}

.fp__item.is-skipped .fp__course,
.fp__item.is-skipped .fp__changes {
  opacity: 0.45;
}

.fp__check {
  position: relative;
  display: grid;
  place-items: center;
  grid-row: span 2;
  cursor: pointer;
}

.fp__check input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}

.fp__box {
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border: 2px solid var(--ot-border-strong);
  border-radius: 6px;
  background: var(--ot-surface);
  color: transparent;
  font-size: 12px;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.fp__check input:checked + .fp__box {
  border-color: #4f46e5;
  background: #4f46e5;
  color: #fff;
}

.fp__check input:focus-visible + .fp__box {
  box-shadow: var(--ot-ring);
}

.fp__item:not(:has(.fp__check)) {
  grid-template-columns: minmax(0, 1fr);
}

.fp__course {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.fp__course code {
  flex: none;
  padding: 1px 7px;
  border-radius: 6px;
  background: #eef2ff;
  color: #3730a3;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.fp__course-name {
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.fp__changes {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
}

.fp__change {
  display: inline-flex;
  align-items: baseline;
  gap: 4px;
  font-size: var(--ot-t-xs);
  font-variant-numeric: tabular-nums;
  color: var(--ot-text-muted);
}

.fp__change small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.fp__change s {
  color: var(--ot-text-faint);
}

.fp__change b {
  font-weight: 700;
  color: var(--ot-text);
}

/* The arrow points the way the language reads. */
html[dir='rtl'] .fp__arrow {
  display: inline-block;
  transform: scaleX(-1);
}

.fp__why {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-violet) 11%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
}

.fp__why.is-first {
  background: color-mix(in srgb, #6366f1 12%, transparent);
  color: #4338ca;
}

.fp__why.is-catalogue {
  background: color-mix(in srgb, var(--ot-cyan) 12%, transparent);
  color: #0e7490;
}

.fp__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 520px) {
  .fp__params {
    grid-template-columns: minmax(0, 1fr);
  }

  .fp__summary {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .fp__term,
  .fp__count,
  .fp__spin {
    animation: none;
  }
}
</style>

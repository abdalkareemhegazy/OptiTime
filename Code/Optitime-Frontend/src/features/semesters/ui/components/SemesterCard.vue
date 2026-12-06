<template>
  <li
    class="mcard"
    :class="[`is-${view.state}`, { 'is-quiet': view.phase === 'finished' && !view.isCurrent }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <header class="mcard__head">
      <span class="mcard__emblem" aria-hidden="true">
        <span class="mcard__emblem-band"></span>
        <span class="mcard__emblem-year">{{ view.start.slice(0, 4) || '—' }}</span>
      </span>
      <div class="mcard__titles">
        <h3 class="mcard__name">
          <!-- Stretched over the card, so it opens from anywhere. -->
          <button type="button" class="mcard__open" @click="$emit('open')">{{ view.name }}</button>
        </h3>
        <p class="mcard__meta">
          <code class="mcard__code" dir="ltr">{{ view.code }}</code>
          <span v-if="view.academicYear" class="mcard__year" dir="ltr">{{
            view.academicYear
          }}</span>
        </p>
      </div>
      <span class="state" :class="`state--${view.state}`">
        <i :class="STATE_ICONS[view.state]" aria-hidden="true"></i>
        {{ t(`${KEY}.state.${view.state}`) }}
      </span>
    </header>

    <div class="term">
      <div class="term__bar" :class="`is-${view.phase}`" aria-hidden="true">
        <span class="term__fill" :style="{ width: `${view.percent}%` }"></span>
      </div>
      <p class="term__line">
        <span class="term__dates" dir="ltr">{{ view.start }} → {{ view.end }}</span>
        <span class="term__gap">{{ timing }}</span>
      </p>
    </div>

    <div class="mcard__chips">
      <span class="chip">
        <i class="bi bi-journals" aria-hidden="true"></i>
        {{ t(`${KEY}.card.offerings`, { count: view.offerings }) }}
      </span>
      <span class="chip">
        <i class="bi bi-calendar3-week" aria-hidden="true"></i>
        {{ t(`${KEY}.card.plans`, { count: view.plans }) }}
      </span>
      <span v-if="view.lectures" class="chip chip--work">
        <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
        {{ t(`${KEY}.card.lectures`, { count: view.lectures }) }}
      </span>
      <span v-if="view.graded" class="chip chip--marks">
        <i class="bi bi-journal-check" aria-hidden="true"></i>
        {{ t(`${KEY}.card.graded`, { count: view.graded }) }}
      </span>
    </div>

    <p v-if="headline" class="mcard__note">
      <i :class="headlineIcon" aria-hidden="true"></i>
      {{ headline }}
    </p>

    <div class="mcard__actions">
      <button
        v-if="canUpdate && !view.isCurrent"
        type="button"
        class="mcard__make"
        :disabled="busy"
        @click="$emit('make-current')"
      >
        <i class="bi bi-pin-map" aria-hidden="true"></i>
        {{ t(`${KEY}.card.makeCurrent`) }}
      </button>
      <button
        v-if="canDelete"
        type="button"
        class="mcard__act"
        :class="{ 'is-guarded': view.deleteBlocked }"
        :aria-label="deleteLabel"
        :title="deleteLabel"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.semestersManagement'

const STATE_ICONS = {
  current: 'bi bi-pin-angle-fill',
  running: 'bi bi-play-circle',
  upcoming: 'bi bi-hourglass-top',
  finished: 'bi bi-check2-circle',
  undated: 'bi bi-question-circle',
}

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canUpdate: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})

defineEmits(['open', 'delete', 'make-current'])

const { t } = useI18n()

/** Where today sits in the term, in the plainest words the state allows. */
const timing = computed(() => {
  if (props.view.phase === 'running') {
    return t(`${KEY}.card.daysLeft`, { count: props.view.remaining })
  }
  if (props.view.phase === 'upcoming') {
    return t(`${KEY}.card.weeksLong`, { count: props.view.weeks })
  }
  if (props.view.phase === 'finished') return t(`${KEY}.card.ended`)
  return t(`${KEY}.card.undated`)
})

/** The one line that matters most about this term right now. */
const headline = computed(() => {
  if (props.view.currentEnded) return t(`${KEY}.notes.currentEnded`)
  if (props.view.currentNotStarted) return t(`${KEY}.notes.currentNotStarted`)
  if (props.view.overlapCodes.length) {
    return t(`${KEY}.notes.overlap`, { codes: props.view.overlapCodes.join(' · ') })
  }
  if (props.view.currentEmpty) return t(`${KEY}.notes.currentEmpty`)
  return ''
})

const headlineIcon = computed(() =>
  props.view.currentEnded || props.view.overlapCodes.length
    ? 'bi bi-exclamation-triangle-fill'
    : 'bi bi-info-circle',
)

const deleteLabel = computed(() => {
  if (props.view.isCurrent) return t(`${KEY}.card.deleteCurrent`)
  if (props.view.hasContent) return t(`${KEY}.card.deleteHasContent`)
  return t(`${KEY}.actions.delete`)
})
</script>

<style scoped>
.mcard {
  --tone: #0d9488;
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: card-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

.mcard:hover {
  border-color: color-mix(in srgb, var(--tone) 38%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
  transform: translateY(-2px);
}

/* The term everything else is planned inside. */
.mcard.is-current {
  border-color: color-mix(in srgb, var(--tone) 42%, transparent);
  box-shadow:
    var(--ot-shadow-sm),
    inset 0 0 0 1px color-mix(in srgb, var(--tone) 18%, transparent);
}

.mcard.is-upcoming {
  --tone: #6366f1;
}

.mcard.is-finished {
  --tone: #64748b;
}

.mcard.is-quiet {
  background: var(--ot-surface-2);
}

/* ---- Head ------------------------------------------------------------------------- */

.mcard__head {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  min-width: 0;
  padding-inline-end: 26px;
}

/* A desk-calendar tile: a coloured band over the term's year. */
.mcard__emblem {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid color-mix(in srgb, var(--tone) 28%, var(--ot-border));
  box-shadow: 0 6px 14px color-mix(in srgb, var(--tone) 18%, transparent);
  overflow: hidden;
}

.mcard__emblem-band {
  position: absolute;
  inset-block-start: 0;
  inset-inline: 0;
  height: 11px;
  background: linear-gradient(135deg, color-mix(in srgb, var(--tone) 70%, #fff), var(--tone));
}

.mcard__emblem-year {
  margin-top: 9px;
  font-size: 0.7rem;
  font-weight: 900;
  color: color-mix(in srgb, var(--tone) 75%, #0f172a);
  font-variant-numeric: tabular-nums;
}

.mcard__titles {
  flex: 1;
  min-width: 0;
}

.mcard__name {
  margin: 0;
  font-size: var(--ot-t-sm);
}

.mcard__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-weight: 800;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  overflow-wrap: anywhere;
}

.mcard__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  border-radius: inherit;
}

.mcard__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.mcard__meta {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  margin: 3px 0 0;
  min-width: 0;
}

.mcard__code {
  padding: 1px 7px;
  border-radius: 6px;
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 78%, #0f172a);
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.66rem;
  font-weight: 800;
}

.mcard__year {
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.state {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.62rem;
  font-weight: 800;
  white-space: nowrap;
}

.state i {
  font-size: 9px;
}

.state--current {
  background: color-mix(in srgb, #0d9488 14%, transparent);
  color: #0f766e;
}

.state--running {
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
}

.state--upcoming {
  background: color-mix(in srgb, #6366f1 12%, transparent);
  color: #4338ca;
}

.state--finished,
.state--undated {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

/* ---- The term itself ---------------------------------------------------------------- */

.term {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
}

.term__bar {
  position: relative;
  height: 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.term__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--tone), color-mix(in srgb, var(--tone) 60%, #22d3ee));
  animation: fill-in 620ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms + 120ms);
}

.term__bar.is-upcoming .term__fill {
  background: repeating-linear-gradient(135deg, var(--tone) 0 5px, transparent 5px 10px);
}

@keyframes fill-in {
  from {
    width: 0 !important;
  }
}

.term__line {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.term__dates {
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.68rem;
  color: var(--ot-text);
}

.term__gap {
  font-weight: 700;
}

/* ---- Chips and note ------------------------------------------------------------------ */

.mcard__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.64rem;
  font-weight: 700;
  white-space: nowrap;
}

.chip i {
  font-size: 9px;
}

.chip--work {
  background: color-mix(in srgb, #0d9488 11%, transparent);
  color: #0f766e;
}

.chip--marks {
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #6d28d9;
}

.mcard__note {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  line-height: 1.45;
}

.mcard__note i {
  margin-top: 2px;
  font-size: 11px;
}

.mcard.is-current .mcard__note {
  color: #92400e;
  font-weight: 700;
}

/* ---- Actions --------------------------------------------------------------------------- */

.mcard__actions {
  position: absolute;
  z-index: 2;
  inset-block-start: 10px;
  inset-inline-end: 10px;
  display: flex;
  align-items: center;
  gap: 6px;
}

.mcard__make {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 10px;
  border: 1px solid color-mix(in srgb, var(--tone) 35%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  font: inherit;
  font-size: 0.62rem;
  font-weight: 800;
  cursor: pointer;
  opacity: 0;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.mcard__make i {
  font-size: 9px;
}

.mcard__make:hover:not(:disabled) {
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
}

.mcard__make:disabled {
  cursor: progress;
  opacity: 0.6;
}

.mcard__act {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
  cursor: pointer;
  opacity: 0;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.mcard:hover .mcard__act,
.mcard:hover .mcard__make,
.mcard__act:focus-visible,
.mcard__make:focus-visible {
  opacity: 1;
}

@media (hover: none) {
  .mcard__act,
  .mcard__make {
    opacity: 1;
  }
}

.mcard__act:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.mcard__act.is-guarded {
  opacity: 0.45;
}

.mcard:hover .mcard__act.is-guarded {
  opacity: 0.6;
}

.mcard__act:focus-visible,
.mcard__make:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (prefers-reduced-motion: reduce) {
  .mcard,
  .term__fill {
    animation: none;
    transition: none;
  }
}
</style>

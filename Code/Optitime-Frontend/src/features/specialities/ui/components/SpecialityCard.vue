<template>
  <li
    class="scard"
    :class="[`is-${view.state}`, { 'is-quiet': !view.isActive }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <header class="scard__head">
      <span class="scard__emblem" aria-hidden="true">
        <span class="scard__emblem-face">{{ initials }}</span>
      </span>
      <div class="scard__titles">
        <h3 class="scard__name">
          <!-- Stretched over the card, so it opens from anywhere. -->
          <button type="button" class="scard__open" @click="$emit('open')">{{ view.name }}</button>
        </h3>
        <p class="scard__meta">
          <code class="scard__code" dir="ltr">{{ view.code }}</code>
          <span v-if="view.altName" class="scard__alt">{{ view.altName }}</span>
        </p>
      </div>
      <span class="state" :class="`state--${view.state}`">
        <i :class="STATE_ICONS[view.state]" aria-hidden="true"></i>
        {{ t(`${KEY}.state.${view.state}`) }}
      </span>
    </header>

    <div class="staff">
      <div class="staff__bar" :class="{ 'is-empty': !view.instructors }" aria-hidden="true">
        <!-- No live account means no fill: a sliver would read as "somebody". -->
        <span
          v-if="view.activeInstructors"
          class="staff__fill"
          :style="{ width: `${Math.max(view.staffedPercent, 6)}%` }"
        ></span>
      </div>
      <p class="staff__line">
        <template v-if="view.instructors">
          <strong>{{ t(`${KEY}.card.staff`, { count: view.instructors }) }}</strong>
          <span v-if="view.offInstructors">
            {{ t(`${KEY}.card.staffOff`, { count: view.offInstructors }) }}
          </span>
          <span v-else>{{ t(`${KEY}.card.allStaffOn`) }}</span>
        </template>
        <strong v-else class="staff__none">{{ t(`${KEY}.card.noStaff`) }}</strong>
      </p>
    </div>

    <div class="scard__chips">
      <span class="chip">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ t(`${KEY}.card.sections`, { count: view.sections }) }}
      </span>
      <span class="chip">
        <i class="bi bi-calendar2-week" aria-hidden="true"></i>
        {{ t(`${KEY}.card.lectures`, { count: view.lectures }) }}
      </span>
      <span v-if="view.graded" class="chip chip--marks">
        <i class="bi bi-journal-check" aria-hidden="true"></i>
        {{ t(`${KEY}.card.graded`, { count: view.graded }) }}
      </span>
    </div>

    <p v-if="headline" class="scard__note">
      <i :class="headlineIcon" aria-hidden="true"></i>
      {{ headline }}
    </p>

    <div class="scard__actions">
      <button
        v-if="canDelete"
        type="button"
        class="scard__act"
        :class="{ 'is-guarded': view.needsMove }"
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

const KEY = 'pages.specialitiesManagement'

const STATE_ICONS = {
  staffed: 'bi bi-people-fill',
  empty: 'bi bi-person-dash',
  retired: 'bi bi-archive',
  stranded: 'bi bi-exclamation-octagon-fill',
}

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'delete'])

const { t } = useI18n()

/** Two letters off the code, so each card is recognisable at a glance. */
const initials = computed(() => {
  const source = props.view.code || props.view.name || '?'
  return (
    source
      .replace(/[^\p{L}\p{N}]/gu, '')
      .slice(0, 2)
      .toUpperCase() || '?'
  )
})

/** The one line that matters most about this speciality right now. */
const headline = computed(() => {
  if (props.view.state === 'stranded') {
    return t(`${KEY}.notes.stranded`, { count: props.view.instructors })
  }
  if (props.view.allStaffOff)
    return t(`${KEY}.notes.allStaffOff`, { count: props.view.instructors })
  if (props.view.state === 'empty') return t(`${KEY}.notes.empty`)
  if (props.view.state === 'retired') return t(`${KEY}.notes.retired`)
  return ''
})

const headlineIcon = computed(() =>
  props.view.state === 'stranded' || props.view.allStaffOff
    ? 'bi bi-exclamation-triangle-fill'
    : 'bi bi-info-circle',
)

const deleteLabel = computed(() =>
  props.view.needsMove ? t(`${KEY}.card.deleteNeedsMove`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.scard {
  --tone: #7c3aed;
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

.scard:hover {
  border-color: color-mix(in srgb, var(--tone) 38%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
  transform: translateY(-2px);
}

.scard.is-staffed {
  --tone: var(--ot-emerald);
}

.scard.is-stranded {
  --tone: var(--ot-danger);
  border-color: color-mix(in srgb, var(--ot-danger) 32%, transparent);
}

.scard.is-quiet {
  background: var(--ot-surface-2);
}

/* ---- Head ------------------------------------------------------------------------- */

.scard__head {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  min-width: 0;
  padding-inline-end: 26px;
}

/* A small tile with depth, so the row has an anchor without a photo. */
.scard__emblem {
  flex: none;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 13px;
  background: linear-gradient(145deg, color-mix(in srgb, var(--tone) 78%, #fff), var(--tone));
  box-shadow:
    inset 0 1px 0 color-mix(in srgb, #fff 55%, transparent),
    0 6px 14px color-mix(in srgb, var(--tone) 32%, transparent);
  color: #fff;
  font-size: 0.82rem;
  font-weight: 900;
  letter-spacing: 0.02em;
}

.scard.is-quiet .scard__emblem {
  background: linear-gradient(145deg, #e2e8f0, #cbd5e1);
  box-shadow: none;
  color: #475569;
}

.scard__titles {
  flex: 1;
  min-width: 0;
}

.scard__name {
  margin: 0;
  font-size: var(--ot-t-sm);
}

.scard__open {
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

.scard__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  border-radius: inherit;
}

.scard__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.scard__meta {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  margin: 3px 0 0;
  min-width: 0;
}

.scard__code {
  padding: 1px 7px;
  border-radius: 6px;
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 72%, #1e1b4b);
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.66rem;
  font-weight: 800;
}

.scard__alt {
  min-width: 0;
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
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

.state--staffed {
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
}

.state--empty {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.state--retired {
  background: color-mix(in srgb, #64748b 14%, transparent);
  color: #475569;
}

.state--stranded {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

/* ---- Staff ------------------------------------------------------------------------- */

.staff {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
}

.staff__bar {
  position: relative;
  height: 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.staff__bar.is-empty {
  background: repeating-linear-gradient(135deg, var(--ot-surface-3) 0 6px, transparent 6px 12px);
}

.staff__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  border-radius: inherit;
  background: linear-gradient(
    90deg,
    var(--ot-emerald),
    color-mix(in srgb, var(--ot-emerald) 70%, #22d3ee)
  );
  animation: fill-in 620ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms + 120ms);
}

@keyframes fill-in {
  from {
    width: 0 !important;
  }
}

.staff__line {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.staff__line strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.staff__none {
  color: var(--ot-text-muted) !important;
}

/* ---- Chips and note ----------------------------------------------------------------- */

.scard__chips {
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

.chip--marks {
  background: color-mix(in srgb, #7c3aed 11%, transparent);
  color: #6d28d9;
}

.scard__note {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  line-height: 1.45;
}

.scard__note i {
  margin-top: 2px;
  font-size: 11px;
}

.scard.is-stranded .scard__note {
  color: #be123c;
  font-weight: 700;
}

/* ---- Actions --------------------------------------------------------------------------- */

.scard__actions {
  position: absolute;
  z-index: 2;
  inset-block-start: 10px;
  inset-inline-end: 10px;
}

.scard__act {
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

.scard:hover .scard__act,
.scard__act:focus-visible {
  opacity: 1;
}

@media (hover: none) {
  .scard__act {
    opacity: 1;
  }
}

.scard__act:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.scard__act.is-guarded {
  opacity: 0.45;
}

.scard:hover .scard__act.is-guarded {
  opacity: 0.6;
}

.scard__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (prefers-reduced-motion: reduce) {
  .scard,
  .staff__fill {
    animation: none;
    transition: none;
  }
}
</style>

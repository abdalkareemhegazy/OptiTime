<template>
  <li
    class="ccard"
    :class="[`is-${view.state}`, { 'is-quiet': !view.offered }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <header class="ccard__head">
      <span class="ccard__code" dir="ltr">{{ view.code }}</span>
      <div class="ccard__titles">
        <h3 class="ccard__name">
          <!-- Stretched over the card, so it opens from anywhere. -->
          <button type="button" class="ccard__open" @click="$emit('open')">{{ view.name }}</button>
        </h3>
        <p v-if="view.altName" class="ccard__alt">{{ view.altName }}</p>
      </div>
    </header>

    <div class="ccard__bar">
      <p v-if="view.departmentName" class="ccard__place">
        <span
          class="ccard__dot"
          :style="{ background: view.facultyColor || 'var(--ot-brand-500)' }"
          aria-hidden="true"
        ></span>
        <span class="ccard__place-text">
          {{ view.departmentName
          }}<template v-if="view.facultyName"> · {{ view.facultyName }}</template>
        </span>
      </p>

      <button
        v-if="canToggle"
        type="button"
        class="offer"
        :class="{ 'is-on': view.offered }"
        role="switch"
        :aria-checked="view.offered ? 'true' : 'false'"
        :aria-label="t(`${KEY}.card.offerToggle`, { course: view.code })"
        :disabled="toggling || !semesterReady"
        :title="semesterReady ? '' : t(`${KEY}.semester.none`)"
        @click="$emit('toggle-offering')"
      >
        <span class="offer__track" aria-hidden="true"><span class="offer__thumb"></span></span>
        <span class="offer__label">{{
          view.offered ? t(`${KEY}.card.offered`) : t(`${KEY}.card.notOffered`)
        }}</span>
      </button>
      <span v-else class="offer offer--static" :class="{ 'is-on': view.offered }">
        <span class="offer__label">{{
          view.offered ? t(`${KEY}.card.offered`) : t(`${KEY}.card.notOffered`)
        }}</span>
      </span>
    </div>

    <div class="ccard__chips">
      <span class="chip">
        <i class="bi bi-clock" aria-hidden="true"></i>
        {{ t(`${KEY}.card.hours`, { count: view.requiredHours }) }}
      </span>
      <span class="chip chip--kind">
        <i :class="COMPOSITION_ICONS[view.composition]" aria-hidden="true"></i>
        {{ t(`${KEY}.composition.${view.composition}`) }}
      </span>
      <span class="chip">
        <i class="bi bi-mortarboard" aria-hidden="true"></i>
        {{ yearsLabel }}
      </span>
      <span class="chip chip--weekly">
        <i class="bi bi-calendar2-week" aria-hidden="true"></i>
        {{ t(`${KEY}.card.weekly`, { count: view.weeklySessions }) }}
      </span>
    </div>

    <ul v-if="view.sections.length" class="ccard__sections">
      <li
        v-for="section in shownSections"
        :key="section.id"
        class="sec"
        :class="{ 'is-flag': section.noTeacher || section.tooBig || section.teachersOff }"
      >
        <i
          :class="section.type === 'lab' ? 'bi bi-pc-display-horizontal' : 'bi bi-easel2'"
          class="sec__icon"
          aria-hidden="true"
        ></i>
        <span class="sec__name">{{ section.name }}</span>
        <span class="sec__seats">{{ t(`${KEY}.card.seats`, { count: section.capacity }) }}</span>
        <span class="sec__teachers">{{ teacherLine(section) }}</span>
      </li>
      <li v-if="hiddenSections > 0" class="sec sec--more">
        {{ t(`${KEY}.card.moreSections`, { count: hiddenSections }) }}
      </li>
    </ul>

    <div class="ccard__state">
      <span class="state" :class="`state--${view.state}`">
        <i :class="STATE_ICONS[view.state]" aria-hidden="true"></i>
        {{ t(`${KEY}.state.${view.state}`) }}
      </span>
      <span v-if="headline" class="ccard__reason">{{ headline }}</span>
    </div>

    <div v-if="view.prerequisites.length || view.requiredBy" class="ccard__prereq">
      <template v-if="view.prerequisites.length">
        <span class="ccard__prereq-label">{{ t(`${KEY}.card.prerequisites`) }}</span>
        <span
          v-for="item in view.prerequisites"
          :key="item.id"
          class="pre"
          dir="ltr"
          :title="item.name"
          >{{ item.code }}</span
        >
      </template>
      <span v-if="view.requiredBy" class="ccard__required">
        {{ t(`${KEY}.card.requiredBy`, { count: view.requiredBy }) }}
      </span>
    </div>

    <div class="ccard__actions">
      <button
        v-if="canDelete"
        type="button"
        class="ccard__act"
        :class="{ 'is-blocked': view.deleteBlocked }"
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

const KEY = 'pages.coursesManagement'
/** Beyond this the section list stops being a glance. */
const SECTIONS_SHOWN = 3

const STATE_ICONS = {
  ready: 'bi bi-check2-circle',
  blocked: 'bi bi-exclamation-octagon-fill',
  notOffered: 'bi bi-pause-circle',
}

const COMPOSITION_ICONS = {
  roomOnly: 'bi bi-easel2',
  roomAndLab: 'bi bi-layers',
  labOnly: 'bi bi-pc-display-horizontal',
  none: 'bi bi-dash-circle',
}

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canToggle: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
  toggling: { type: Boolean, default: false },
  semesterReady: { type: Boolean, default: true },
})

defineEmits(['open', 'delete', 'toggle-offering'])

const { t, locale } = useI18n()

const shownSections = computed(() => props.view.sections.slice(0, SECTIONS_SHOWN))
const hiddenSections = computed(() => Math.max(0, props.view.sections.length - SECTIONS_SHOWN))

const yearsLabel = computed(() => {
  const { minYear, maxYear } = props.view
  if (minYear !== null && maxYear !== null) {
    return minYear === maxYear
      ? t(`${KEY}.card.yearOnly`, { count: minYear })
      : t(`${KEY}.card.years`, { min: minYear, max: maxYear })
  }
  if (minYear !== null) return t(`${KEY}.card.yearsFrom`, { count: minYear })
  if (maxYear !== null) return t(`${KEY}.card.yearsTo`, { count: maxYear })
  return t(`${KEY}.card.anyYear`)
})

function teacherLine(section) {
  if (section.noTeacher) return t(`${KEY}.card.noTeacher`)
  const names = section.teachers.map((teacher) => teacher.name).filter(Boolean)
  // Teachers may not be loaded for someone without access to them.
  if (!names.length) return t(`${KEY}.card.teachersCount`, { count: section.teachers.length })
  const separator = locale.value === 'ar' ? '، ' : ', '
  const shown = names.slice(0, 2).join(separator)
  return names.length > 2 ? `${shown} +${names.length - 2}` : shown
}

/** The one line that says what matters most about this course right now. */
const headline = computed(() => {
  const [blocker] = props.view.blockers
  if (blocker) return t(`${KEY}.blockers.${blocker.key}`, { count: blocker.count ?? 0 })
  if (props.view.state === 'notOffered') return t(`${KEY}.card.notOfferedHint`)
  const [warning] = props.view.warnings
  if (warning) return t(`${KEY}.warnings.${warning.key}`, { count: warning.count ?? 0 })
  return ''
})

const deleteLabel = computed(() =>
  props.view.deleteBlocked ? t(`${KEY}.card.deleteBlocked`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.ccard {
  --tone: #0284c7;
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: card-in 480ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

.ccard:hover {
  border-color: color-mix(in srgb, var(--tone) 38%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
  transform: translateY(-2px);
}

/* Offered but unplaceable: a course the timetable will silently leave out. */
.ccard.is-blocked:not(.is-quiet) {
  --tone: var(--ot-danger);
  border-color: color-mix(in srgb, var(--ot-danger) 32%, transparent);
}

.ccard.is-ready {
  --tone: var(--ot-emerald);
}

.ccard.is-quiet {
  background: var(--ot-surface-2);
}

/* ---- Head ------------------------------------------------------------------------ */

.ccard__head {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  min-width: 0;
  padding-inline-end: 26px;
}

.ccard__code {
  flex: none;
  padding: 4px 8px;
  border-radius: 8px;
  background: color-mix(in srgb, #0284c7 12%, transparent);
  color: #075985;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.02em;
}

.ccard__titles {
  flex: 1;
  min-width: 0;
}

.ccard__name {
  margin: 0;
  font-size: var(--ot-t-sm);
}

.ccard__open {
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

.ccard__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  border-radius: inherit;
}

.ccard__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.ccard__alt {
  margin: 1px 0 0;
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ---- Place and offering switch ----------------------------------------------------- */

.ccard__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  min-width: 0;
}

.ccard__place {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  min-width: 0;
  font-size: 0.68rem;
  color: var(--ot-text-muted);
}

.ccard__dot {
  flex: none;
  width: 8px;
  height: 8px;
  border-radius: 50%;
}

.ccard__place-text {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.offer {
  position: relative;
  z-index: 2;
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 3px 9px 3px 4px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: 0.64rem;
  font-weight: 800;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.offer--static {
  cursor: default;
  padding-inline: 9px;
}

.offer.is-on {
  border-color: color-mix(in srgb, var(--ot-emerald) 45%, var(--ot-border));
  color: #047857;
}

.offer:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.offer:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.offer__track {
  position: relative;
  width: 26px;
  height: 15px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.offer.is-on .offer__track {
  background: var(--ot-emerald);
}

.offer__thumb {
  position: absolute;
  inset-block-start: 2px;
  inset-inline-start: 2px;
  width: 11px;
  height: 11px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.25);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.offer.is-on .offer__thumb {
  transform: translateX(11px);
}

html[dir='rtl'] .offer.is-on .offer__thumb {
  transform: translateX(-11px);
}

/* ---- Chips ------------------------------------------------------------------------ */

.ccard__chips {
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

.chip--kind {
  background: color-mix(in srgb, #0284c7 11%, transparent);
  color: #075985;
}

.chip--weekly {
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #6d28d9;
}

/* ---- Sections ------------------------------------------------------------------------ */

.ccard__sections {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sec {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  grid-template-areas:
    'icon name seats'
    'icon teachers teachers';
  align-items: center;
  gap: 0 8px;
  padding: 6px 9px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.ccard.is-quiet .sec {
  background: var(--ot-surface);
}

.sec.is-flag {
  background: color-mix(in srgb, var(--ot-danger) 7%, transparent);
}

.sec__icon {
  grid-area: icon;
  font-size: 12px;
  color: #0369a1;
}

.sec.is-flag .sec__icon {
  color: #be123c;
}

.sec__name {
  grid-area: name;
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sec__seats {
  grid-area: seats;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.sec__teachers {
  grid-area: teachers;
  font-size: 0.64rem;
  color: var(--ot-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sec.is-flag .sec__teachers {
  color: #be123c;
}

.sec--more {
  display: block;
  padding-block: 2px;
  background: transparent;
  font-size: 0.64rem;
  color: var(--ot-text-faint);
}

/* ---- State and prerequisites ---------------------------------------------------------- */

.ccard__state {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
  min-width: 0;
}

.state {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.64rem;
  font-weight: 800;
  white-space: nowrap;
}

.state i {
  font-size: 10px;
}

.state--ready {
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
}

.state--blocked {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.state--notOffered {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.ccard__reason {
  flex: 1;
  min-width: 0;
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  line-height: 1.4;
}

.ccard.is-blocked .ccard__reason {
  color: #be123c;
}

.ccard__prereq {
  position: relative;
  z-index: 2;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px;
  padding-top: 8px;
  border-top: 1px dashed var(--ot-border-soft);
}

.ccard__prereq-label {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.pre {
  padding: 1px 7px;
  border-radius: 6px;
  background: color-mix(in srgb, #0284c7 9%, transparent);
  color: #075985;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.62rem;
  font-weight: 700;
}

.ccard__required {
  margin-inline-start: auto;
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- Actions --------------------------------------------------------------------------- */

.ccard__actions {
  position: absolute;
  z-index: 2;
  inset-block-start: 10px;
  inset-inline-end: 10px;
}

.ccard__act {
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

.ccard:hover .ccard__act,
.ccard__act:focus-visible {
  opacity: 1;
}

@media (hover: none) {
  .ccard__act {
    opacity: 1;
  }
}

.ccard__act:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.ccard__act.is-blocked {
  opacity: 0.4;
}

.ccard:hover .ccard__act.is-blocked {
  opacity: 0.55;
}

.ccard__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (prefers-reduced-motion: reduce) {
  .ccard {
    animation: none;
    transition: none;
  }
}
</style>

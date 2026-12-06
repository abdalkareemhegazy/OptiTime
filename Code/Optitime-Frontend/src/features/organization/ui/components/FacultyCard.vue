<template>
  <article
    class="fc"
    :class="{ 'is-inactive': !view.isActive, 'is-hover': hovering }"
    :style="{ '--tone': view.color, '--i': Math.min(index, 10) }"
    @pointerenter="hovering = true"
    @pointerleave="hovering = false"
    @focusin="hovering = true"
    @focusout="hovering = false"
  >
    <span class="fc__glow" aria-hidden="true"></span>

    <header class="fc__head">
      <OrgEmblem
        :color="view.color"
        fallback-icon="bi bi-bank"
        :icon="view.icon"
        :initials="view.initials"
        :lifted="hovering"
        :muted="!view.isActive"
        size="lg"
      />
      <div class="fc__titles">
        <h3 class="fc__name">
          <!-- Stretched over the card, so it opens from anywhere. -->
          <button type="button" class="fc__open" @click="$emit('open')">{{ view.name }}</button>
        </h3>
        <p class="fc__alt">{{ view.altName || NBSP }}</p>
        <div class="fc__tags">
          <code class="fc__code" dir="ltr">{{ view.code }}</code>
          <span v-if="!view.isActive" class="fc__tag fc__tag--off">
            <i class="bi bi-pause-circle-fill" aria-hidden="true"></i>
            {{ t(`${KEY}.status.inactive`) }}
          </span>
        </div>
      </div>
      <i class="bi bi-arrow-right fc__go" aria-hidden="true"></i>
    </header>

    <dl class="fc__metrics">
      <div class="metric">
        <dt>{{ t(`${KEY}.metrics.departments`) }}</dt>
        <dd>
          {{ view.departments.length }}
          <small v-if="view.activeDepartments !== view.departments.length">
            ({{ t(`${KEY}.metrics.activeOf`, { count: view.activeDepartments }) }})
          </small>
        </dd>
      </div>
      <div class="metric">
        <dt>{{ t(`${KEY}.metrics.courses`) }}</dt>
        <dd>{{ view.courses }}</dd>
      </div>
      <div class="metric">
        <dt>{{ t(`${KEY}.metrics.members`) }}</dt>
        <dd>{{ view.members }}</dd>
      </div>
      <div class="metric">
        <dt>{{ t(`${KEY}.metrics.plan`) }}</dt>
        <dd>
          {{ t(`${KEY}.metrics.years`, { count: view.years }) }}
          <small>· {{ t(`${KEY}.metrics.hours`, { count: view.graduationHours }) }}</small>
        </dd>
      </div>
    </dl>

    <section class="fc__departments">
      <header class="fc__dep-head">
        <h4 class="fc__dep-title">{{ t(`${KEY}.card.departments`) }}</h4>
        <button
          v-if="canCreateDepartment"
          type="button"
          class="fc__add"
          @click="$emit('add-department')"
        >
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          {{ t(`${KEY}.actions.newDepartment`) }}
        </button>
      </header>

      <ul v-if="visibleDepartments.length" class="fc__dep-list">
        <li
          v-for="department in visibleDepartments"
          :key="department.id"
          class="dep"
          :class="{ 'is-inactive': !department.isActive }"
        >
          <OrgEmblem
            :color="view.color"
            fallback-icon="bi bi-diagram-2"
            :icon="department.icon"
            :initials="department.initials"
            :muted="!department.isActive"
            size="sm"
          />
          <div class="dep__text">
            <button type="button" class="dep__name" @click="$emit('open-department', department)">
              {{ department.name }}
            </button>
            <span class="dep__meta">
              <code dir="ltr">{{ department.code }}</code>
              <span>· {{ t(`${KEY}.metrics.courses`) }} {{ department.courses }}</span>
              <span>· {{ t(`${KEY}.metrics.members`) }} {{ department.members }}</span>
            </span>
          </div>
          <button
            v-if="canDeleteDepartment"
            type="button"
            class="dep__act"
            :aria-label="t(`${KEY}.actions.deleteDepartment`)"
            :title="t(`${KEY}.actions.deleteDepartment`)"
            @click="$emit('delete-department', department)"
          >
            <i class="bi bi-trash3" aria-hidden="true"></i>
          </button>
        </li>
      </ul>

      <p v-else class="fc__dep-empty">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ view.hiddenDepartments ? t(`${KEY}.card.allFiltered`) : t(`${KEY}.card.noDepartments`) }}
      </p>

      <button v-if="moreCount" type="button" class="fc__more" @click="$emit('show-tree')">
        {{ t(`${KEY}.card.showAll`, { count: moreCount }) }}
        <i class="bi bi-arrow-right" aria-hidden="true"></i>
      </button>
    </section>

    <footer class="fc__foot">
      <span class="fc__foot-note">
        <i class="bi bi-mortarboard" aria-hidden="true"></i>
        {{ t(`${KEY}.card.plan`, { years: view.years, hours: view.graduationHours }) }}
      </span>
      <div class="fc__actions">
        <button
          v-if="canDelete"
          type="button"
          class="fc__act fc__act--danger"
          :class="{ 'is-blocked': blocked }"
          :aria-label="deleteLabel"
          :title="deleteLabel"
          @click="$emit('delete')"
        >
          <i class="bi bi-trash3" aria-hidden="true"></i>
        </button>
      </div>
    </footer>
  </article>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import OrgEmblem from '@/features/organization/ui/components/OrgEmblem.vue'

const KEY = 'pages.organization'
// Keeps the line when a faculty has no second name, so cards stay even.
const NBSP = String.fromCharCode(0xa0)
const PREVIEW = 3

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canCreateDepartment: { type: Boolean, default: false },
  canDeleteDepartment: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
})

defineEmits([
  'open',
  'open-department',
  'add-department',
  'delete',
  'delete-department',
  'show-tree',
])

const { t } = useI18n()
const hovering = ref(false)

const visibleDepartments = computed(() => props.view.departments.slice(0, PREVIEW))
const moreCount = computed(() => Math.max(0, props.view.departments.length - PREVIEW))

// What the delete would take with it; the dialog explains in full.
const blocked = computed(() => props.view.courses > 0 || props.view.members > 0)
const deleteLabel = computed(() =>
  blocked.value ? t(`${KEY}.card.deleteBlocked`) : t(`${KEY}.actions.deleteFaculty`),
)
</script>

<style scoped>
.fc {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 20px 20px 0;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  isolation: isolate;
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: fc-in 620ms var(--ot-ease-out) backwards;
  animation-delay: calc(120ms + var(--i) * 70ms);
}

@keyframes fc-in {
  from {
    opacity: 0;
    transform: translateY(16px);
  }
}

.fc.is-hover {
  transform: translateY(-3px);
  border-color: color-mix(in srgb, var(--tone) 32%, var(--ot-border));
  box-shadow:
    var(--ot-shadow-lg),
    0 18px 40px -24px color-mix(in srgb, var(--tone) 70%, transparent);
}

.fc__glow {
  position: absolute;
  inset: 0;
  z-index: -1;
  background:
    linear-gradient(
        90deg,
        var(--tone),
        color-mix(in srgb, var(--tone) 22%, transparent) 72%,
        transparent
      )
      top / 100% 3px no-repeat,
    radial-gradient(
      110% 62% at 0% 0%,
      color-mix(in srgb, var(--tone) 12%, transparent),
      transparent 62%
    );
}

html[dir='rtl'] .fc__glow {
  background:
    linear-gradient(
        270deg,
        var(--tone),
        color-mix(in srgb, var(--tone) 22%, transparent) 72%,
        transparent
      )
      top / 100% 3px no-repeat,
    radial-gradient(
      110% 62% at 100% 0%,
      color-mix(in srgb, var(--tone) 12%, transparent),
      transparent 62%
    );
}

/* ---- Head ------------------------------------------------------------------ */

.fc__head {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.fc__titles {
  flex: 1;
  min-width: 0;
}

.fc__name {
  margin: 0;
  font-size: 1.08rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--ot-lh-tight);
}

.fc__open {
  display: block;
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.fc__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.fc__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.fc__alt {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.fc__tags {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
}

.fc__code {
  padding: 2px 8px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.7rem;
  font-weight: 700;
}

.fc__tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.68rem;
  font-weight: 800;
}

.fc__tag i {
  font-size: 10px;
}

.fc__tag--off {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

.fc__go {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 10%, transparent);
  color: var(--tone);
  font-size: 14px;
  opacity: 0;
  transform: translateX(-6px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .fc__go {
  transform: translateX(6px) scaleX(-1);
}

.fc.is-hover .fc__go {
  opacity: 1;
  transform: none;
}

html[dir='rtl'] .fc.is-hover .fc__go {
  transform: scaleX(-1);
}

/* ---- Metrics: four equal cells divided by hairlines --------------------------- */

.fc__metrics {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  margin: 0;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.metric {
  display: grid;
  /* An implicit auto column is sized to its widest child and never shrinks, so
     a long label or a three-digit hour count was drawn past the card's edge.
     The declared track lets the cell give way instead. */
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  padding-inline: 10px;
  border-inline-start: 1px solid var(--ot-border-soft);
  min-width: 0;
}

.metric:first-child {
  padding-inline-start: 0;
  border-inline-start: none;
}

.metric dt {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.metric dd {
  /* The figure keeps its own line; the note beside it drops below rather than
     being drawn past the edge of the card. A quarter-width cell cannot hold
     "5 years · 160 hours" on one line whatever the language. */
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  margin: 0;
  min-width: 0;
  font-size: 1.12rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
  overflow-wrap: anywhere;
}

.metric dd small {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- Departments -------------------------------------------------------------- */

.fc__departments {
  display: grid;
  align-content: start;
  gap: 8px;
  min-height: 168px;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.fc__dep-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.fc__dep-title {
  margin: 0;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.fc__add,
.fc__more {
  position: relative;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 10px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 11%, transparent);
  color: color-mix(in srgb, var(--tone) 82%, #000);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.fc__add:hover,
.fc__more:hover {
  background: color-mix(in srgb, var(--tone) 18%, transparent);
  transform: translateY(-1px);
}

.fc__add:focus-visible,
.fc__more:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.fc__more {
  justify-self: start;
  height: 28px;
}

html[dir='rtl'] .fc__more i {
  transform: scaleX(-1);
}

.fc__dep-list {
  display: grid;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.dep {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 7px 8px;
  border-radius: 10px;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.dep:hover {
  background: var(--ot-surface-2);
}

.dep.is-inactive {
  opacity: 0.65;
}

.dep__text {
  display: grid;
  gap: 1px;
  flex: 1;
  min-width: 0;
}

.dep__name {
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.dep__name:hover {
  color: var(--tone);
}

.dep__name:focus-visible {
  outline: none;
  text-decoration: underline;
}

.dep__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-text-faint);
}

.dep__meta code {
  color: var(--ot-text-muted);
  font-weight: 700;
}

.dep__act,
.fc__act {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  flex-shrink: 0;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 13px;
  cursor: pointer;
  opacity: 0;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.dep:hover .dep__act,
.dep__act:focus-visible,
.fc.is-hover .fc__act,
.fc__act:focus-visible {
  opacity: 1;
}

.dep__act:hover,
.fc__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.fc__act.is-blocked {
  opacity: 0.45;
}

.fc.is-hover .fc__act.is-blocked {
  opacity: 0.6;
}

.dep__act:focus-visible,
.fc__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.fc__dep-empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 14px 10px;
  border-radius: 10px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- Foot -------------------------------------------------------------------- */

.fc__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: auto;
  margin-inline: -20px;
  padding: 10px 20px;
  border-top: 1px solid var(--ot-border-soft);
  background: color-mix(in srgb, var(--ot-surface-2) 80%, transparent);
}

.fc__foot-note {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.fc__foot-note i {
  color: var(--tone);
}

.fc__actions {
  position: relative;
  z-index: 2;
  display: flex;
  gap: 4px;
}

.fc.is-inactive .fc__glow {
  opacity: 0.4;
}

@media (hover: none) {
  .dep__act,
  .fc__act {
    opacity: 1;
    width: 38px;
    height: 38px;
  }

  .fc__go {
    display: none;
  }
}

@media (max-width: 520px) {
  .fc__metrics {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 0;
  }

  .metric:nth-child(3) {
    padding-inline-start: 0;
    border-inline-start: none;
  }
}
</style>

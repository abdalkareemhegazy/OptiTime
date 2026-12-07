<template>
  <li
    class="irow"
    :class="{ 'is-off': !view.isActive, 'is-over': view.loadState === 'over' }"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <UserAvatar
      :active="view.isActive"
      :avatar="view.avatar"
      color="#059669"
      :initials="view.initials"
      show-status
    />

    <div class="irow__identity">
      <p class="irow__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="irow__open" @click="$emit('open')">{{ view.name }}</button>
      </p>
      <a class="irow__email" :href="`mailto:${view.email}`" dir="ltr" @click.stop>{{
        view.email
      }}</a>
    </div>

    <div class="irow__where">
      <span v-if="view.specializationName" class="chip">
        <i class="bi bi-bookmark-star" aria-hidden="true"></i>
        {{ view.specializationName }}
      </span>
      <span v-else class="irow__none">{{ t(`${KEY}.row.noSpecialization`) }}</span>
      <span v-if="view.departmentName" class="irow__department">{{ view.departmentName }}</span>
    </div>

    <div class="irow__load">
      <LoadBar
        :max-hours="view.maxHours"
        :min-hours="view.minHours"
        :over-by="view.overBy"
        :planned-hours="view.plannedHours"
        :ratio="view.loadRatio"
        :state="view.loadState"
      />
      <span class="irow__sections">
        {{ t(`${KEY}.row.sections`, { count: view.plannedSections }) }}
      </span>
    </div>

    <div class="irow__grid">
      <span v-if="view.hasAvailability" class="tag tag--grid" :title="t(`${KEY}.row.blockedHint`)">
        <i class="bi bi-calendar2-check" aria-hidden="true"></i>
        {{ t(`${KEY}.row.blocked`, { count: formatHours(view.blockedHours) }) }}
      </span>
      <span v-else class="tag tag--none" :title="t(`${KEY}.row.noGridHint`)">
        <i class="bi bi-calendar2-x" aria-hidden="true"></i>
        {{ t(`${KEY}.row.noGrid`) }}
      </span>
    </div>

    <div class="irow__status">
      <span class="state" :class="view.isActive ? 'is-on' : 'is-off'">
        <span class="state__dot" aria-hidden="true"></span>
        {{ view.isActive ? t(`${KEY}.status.active`) : t(`${KEY}.status.inactive`) }}
      </span>
    </div>

    <div class="irow__actions">
      <button
        v-if="canDelete"
        type="button"
        class="irow__act irow__act--danger"
        :class="{ 'is-blocked': view.sections > 0 }"
        :aria-label="deleteLabel"
        :title="deleteLabel"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
      <i class="bi bi-chevron-left irow__go" aria-hidden="true"></i>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import LoadBar from '@/features/instructors/ui/components/LoadBar.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const KEY = 'pages.instructorsManagement'

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'delete'])

const { t, locale } = useI18n()

function formatHours(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US', {
    maximumFractionDigits: 1,
  }).format(Number(value) || 0)
}

const deleteLabel = computed(() =>
  props.view.sections > 0 ? t(`${KEY}.row.deleteTeaching`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.irow {
  position: relative;
  display: grid;
  grid-template-columns:
    44px minmax(170px, 1.7fr) minmax(130px, 1.1fr) minmax(150px, 1.3fr) minmax(110px, 0.9fr)
    minmax(90px, 0.7fr) auto;
  align-items: center;
  gap: 14px;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: row-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 28ms);
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
}

.irow:first-child {
  border-top: none;
}

.irow:hover {
  background: color-mix(in srgb, var(--ot-emerald) 4%, var(--ot-surface));
}

/* An instructor booked past their maximum blocks the whole timetable. */
.irow.is-over {
  background: color-mix(in srgb, var(--ot-danger) 4%, transparent);
}

.irow.is-over::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 3px;
  background: var(--ot-danger);
}

/* ---- Identity --------------------------------------------------------------- */

.irow__identity {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.irow__name {
  margin: 0;
  min-width: 0;
}

.irow__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.irow__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.irow__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.irow.is-off .irow__open {
  color: var(--ot-text-muted);
}

.irow__email {
  position: relative;
  z-index: 2;
  justify-self: start;
  max-width: 100%;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.irow__email:hover {
  color: var(--ot-brand-600);
  text-decoration: underline;
}

/* ---- Specialization and department -------------------------------------------- */

.irow__where {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  max-width: 100%;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.chip i {
  font-size: 10px;
}

.irow__department {
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.irow__none {
  font-size: var(--ot-t-xs);
  font-style: italic;
  color: var(--ot-text-faint);
}

/* ---- Load ---------------------------------------------------------------------- */

.irow__load {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.irow__sections {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- Availability, status, actions ---------------------------------------------- */

.tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-size: 0.68rem;
  font-weight: 800;
  white-space: nowrap;
}

.tag i {
  font-size: 10px;
}

.tag--grid {
  background: color-mix(in srgb, var(--ot-brand-500) 11%, transparent);
  color: var(--ot-brand-700);
}

.tag--none {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.state {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  white-space: nowrap;
}

.state__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.state.is-on {
  color: #047857;
}

.state.is-on .state__dot {
  background: var(--ot-emerald);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 22%, transparent);
}

.state.is-off {
  color: var(--ot-text-muted);
}

.irow__actions {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 4px;
}

.irow__act {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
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

.irow:hover .irow__act,
.irow__act:focus-visible {
  opacity: 1;
}

.irow__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.irow__act.is-blocked {
  opacity: 0.4;
}

.irow:hover .irow__act.is-blocked {
  opacity: 0.55;
}

.irow__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.irow__go {
  color: var(--ot-text-faint);
  font-size: 12px;
  opacity: 0;
  transform: translateX(4px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='ltr'] .irow__go {
  transform: translateX(-4px) scaleX(-1);
}

.irow:hover .irow__go {
  opacity: 1;
  transform: none;
}

html[dir='ltr'] .irow:hover .irow__go {
  transform: scaleX(-1);
}

/* ---- Narrow screens: the row folds ------------------------------------------------ */

@media (max-width: 1180px) {
  .irow {
    grid-template-columns: 44px minmax(0, 1fr) minmax(140px, 0.9fr) auto;
    grid-template-areas:
      'avatar identity load actions'
      '. where where where';
    gap: 10px 14px;
  }

  .irow > :first-child {
    grid-area: avatar;
  }

  .irow__identity {
    grid-area: identity;
  }

  .irow__load {
    grid-area: load;
  }

  .irow__actions {
    grid-area: actions;
  }

  .irow__where {
    grid-area: where;
    grid-auto-flow: column;
    justify-content: start;
    align-items: center;
    gap: 10px;
  }

  .irow__grid,
  .irow__status {
    display: none;
  }

  .irow__act,
  .irow__go {
    opacity: 1;
  }
}

@media (max-width: 720px) {
  .irow {
    grid-template-columns: 44px minmax(0, 1fr) auto;
    grid-template-areas:
      'avatar identity actions'
      '. load load'
      '. where where';
  }
}
</style>

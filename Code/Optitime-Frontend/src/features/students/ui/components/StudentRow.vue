<template>
  <li
    class="srow"
    :class="{ 'is-off': !view.isActive, 'is-blocked': view.blocked }"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <UserAvatar
      :active="view.isActive"
      :avatar="view.avatar"
      color="#d97706"
      :initials="view.initials"
      show-status
    />

    <div class="srow__identity">
      <p class="srow__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="srow__open" @click="$emit('open')">{{ view.name }}</button>
      </p>
      <span class="srow__meta">
        <code class="srow__number" dir="ltr">{{ view.universityNumber || '—' }}</code>
        <a class="srow__email" :href="`mailto:${view.email}`" dir="ltr" @click.stop>{{
          view.email
        }}</a>
      </span>
      <!-- Their own record: where they come from, and whether it still lacks something -->
      <span v-if="view.residency === 'international' || view.incomplete" class="srow__badges">
        <span
          v-if="view.residency === 'international'"
          class="badge badge--abroad"
          :title="t(`${KEY}.row.internationalHint`)"
        >
          <i class="bi bi-globe2" aria-hidden="true"></i>
          {{ countryName(view.nationality, locale) || t(`${KEY}.row.international`) }}
        </span>
        <span v-if="view.incomplete" class="badge badge--missing" :title="missingHint">
          <i class="bi bi-person-exclamation" aria-hidden="true"></i>
          {{
            t(countKey(`${KEY}.row.missing`, view.missing.length), { count: view.missing.length })
          }}
        </span>
      </span>
    </div>

    <div class="srow__where">
      <span v-if="view.departmentName" class="srow__department">{{ view.departmentName }}</span>
      <span v-else class="srow__none">{{ t(`${KEY}.row.noDepartment`) }}</span>
      <span v-if="view.facultyName || view.programCode" class="srow__faculty">
        <code v-if="view.programCode" class="srow__program" dir="ltr" :title="view.programName">{{
          view.programCode
        }}</code>
        {{ view.facultyName }}
      </span>
    </div>

    <div class="srow__progress">
      <ProgressRing
        :completed-hours="view.completedHours"
        :graduation-hours="view.graduationHours"
        :ratio="view.progress"
      />
      <span class="srow__hours">
        <strong>{{
          view.hasTarget
            ? t(`${KEY}.row.hoursOf`, {
                done: number(view.completedHours),
                total: number(view.graduationHours),
              })
            : t(`${KEY}.row.hoursOnly`, { count: number(view.completedHours) })
        }}</strong>
        <small v-if="view.hasTarget && !view.finished">{{
          t(`${KEY}.row.remaining`, { count: number(view.remainingHours) })
        }}</small>
        <small v-else-if="view.finished" class="srow__done">{{ t(`${KEY}.row.allDone`) }}</small>
        <small v-else>{{ t(`${KEY}.row.noTarget`) }}</small>
      </span>
    </div>

    <div class="srow__year">
      <span class="year">{{ t(`${KEY}.row.year`, { count: view.yearLevel }) }}</span>
      <small v-if="view.programmeYears > 0" class="year__of">{{
        t(`${KEY}.row.ofYears`, { count: view.programmeYears })
      }}</small>
    </div>

    <div class="srow__standing">
      <span class="tag" :class="`tag--${view.placement}`" :title="placementHint">
        <i :class="PLACEMENT_ICONS[view.placement]" aria-hidden="true"></i>
        {{ t(`${KEY}.placement.${view.placement}`) }}
      </span>
      <span v-if="view.sessions" class="srow__seats">
        {{ t(`${KEY}.row.seats`, { count: view.sessions }) }}
      </span>
    </div>

    <div class="srow__actions">
      <button
        v-if="canDelete"
        type="button"
        class="srow__act srow__act--danger"
        :class="{ 'is-blocked': view.graded > 0 }"
        :aria-label="deleteLabel"
        :title="deleteLabel"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
      <i class="bi bi-chevron-left srow__go" aria-hidden="true"></i>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { countryName } from '@/lib/countries'
import ProgressRing from '@/features/students/ui/components/ProgressRing.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'
import { number } from '@/lib/formats'

const KEY = 'pages.studentsManagement'

const PLACEMENT_ICONS = {
  ready: 'bi bi-check2-circle',
  noDepartment: 'bi bi-signpost-split',
  offProgramme: 'bi bi-exclamation-triangle-fill',
  inactive: 'bi bi-pause-circle',
  suspended: 'bi bi-pause-circle',
  graduated: 'bi bi-mortarboard-fill',
}

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'delete'])

const { t, locale } = useI18n()

const placementHint = computed(() => t(`${KEY}.placementHint.${props.view.placement}`))

/** What the record still lacks, named. */
const missingHint = computed(() =>
  t(`${KEY}.row.missingHint`, {
    fields: props.view.missing
      .map((field) => t(`${KEY}.editor.details.essential.${field}`))
      .join(locale.value === 'ar' ? '، ' : ', '),
  }),
)

const deleteLabel = computed(() =>
  props.view.graded > 0 ? t(`${KEY}.row.deleteGraded`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.srow {
  position: relative;
  display: grid;
  grid-template-columns:
    44px minmax(180px, 1.8fr) minmax(120px, 1fr) minmax(160px, 1.4fr)
    minmax(78px, 0.6fr) minmax(120px, 1fr) auto;
  align-items: center;
  gap: 14px;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 28ms);
}

.srow:first-child {
  border-top: none;
}

.srow:hover {
  background: color-mix(in srgb, var(--ot-amber) 5%, var(--ot-surface));
}

/* A student the generator can never seat needs fixing, not reading past. */
.srow.is-blocked {
  background: color-mix(in srgb, var(--ot-danger) 4%, transparent);
}

.srow.is-blocked::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 3px;
  background: var(--ot-danger);
}

/* ---- Identity --------------------------------------------------------------- */

.srow__identity {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.srow__name {
  margin: 0;
  min-width: 0;
}

.srow__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.srow__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.srow__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.srow.is-off .srow__open {
  color: var(--ot-text-muted);
}

.srow__meta {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.srow__number {
  flex: none;
  padding: 1px 6px;
  border-radius: 5px;
  background: color-mix(in srgb, var(--ot-amber) 12%, transparent);
  color: #b45309;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.srow__email {
  position: relative;
  z-index: 2;
  min-width: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.srow__email:hover {
  color: var(--ot-brand-600);
  text-decoration: underline;
}

.srow__badges {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  margin-top: 2px;
  min-width: 0;
}

.badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  max-width: 100%;
  height: 20px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  line-height: 1;
}

.badge i {
  font-size: 10px;
}

.badge--abroad {
  background: color-mix(in srgb, #0284c7 12%, transparent);
  color: #075985;
}

.badge--missing {
  background: color-mix(in srgb, var(--ot-amber) 15%, transparent);
  color: #92400e;
}

/* ---- Where they study --------------------------------------------------------- */

.srow__where {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.srow__department {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.srow__program {
  margin-inline-end: 5px;
  padding: 1px 6px;
  border-radius: 5px;
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.srow__faculty {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.srow__none {
  font-size: var(--ot-t-xs);
  font-style: italic;
  color: #be123c;
}

/* ---- Degree progress ----------------------------------------------------------- */

.srow__progress {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.srow__hours {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.srow__hours strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.srow__hours small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.srow__done {
  color: #047857 !important;
  font-weight: 600;
}

/* ---- Year --------------------------------------------------------------------- */

.srow__year {
  display: grid;
  gap: 1px;
  justify-items: start;
}

.year {
  display: inline-flex;
  align-items: center;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
}

.year__of {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

/* ---- Standing ------------------------------------------------------------------ */

.srow__standing {
  display: grid;
  gap: 2px;
  justify-items: start;
  min-width: 0;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tag i {
  font-size: 10px;
}

.tag--ready {
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
}

.tag--noDepartment,
.tag--offProgramme {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.tag--inactive,
.tag--suspended {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.tag--graduated {
  background: color-mix(in srgb, #7c3aed 13%, transparent);
  color: #6d28d9;
}

.srow__seats {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
}

/* ---- Actions -------------------------------------------------------------------- */

.srow__actions {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 4px;
}

.srow__act {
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

.srow:hover .srow__act,
.srow__act:focus-visible {
  opacity: 1;
}

.srow__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.srow__act.is-blocked {
  opacity: 0.4;
}

.srow:hover .srow__act.is-blocked {
  opacity: 0.55;
}

.srow__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.srow__go {
  color: var(--ot-text-faint);
  font-size: 12px;
  opacity: 0;
  transform: translateX(4px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='ltr'] .srow__go {
  transform: translateX(-4px) scaleX(-1);
}

.srow:hover .srow__go {
  opacity: 1;
  transform: none;
}

html[dir='ltr'] .srow:hover .srow__go {
  transform: scaleX(-1);
}

/* ---- Narrow screens: the row folds ------------------------------------------------ */

@media (max-width: 1240px) {
  .srow {
    grid-template-columns: 44px minmax(0, 1fr) minmax(150px, 0.9fr) auto;
    grid-template-areas:
      'avatar identity progress actions'
      '. where standing standing';
    gap: 10px 14px;
  }

  .srow > :first-child {
    grid-area: avatar;
  }

  .srow__identity {
    grid-area: identity;
  }

  .srow__progress {
    grid-area: progress;
  }

  .srow__actions {
    grid-area: actions;
  }

  .srow__where {
    grid-area: where;
  }

  .srow__standing {
    grid-area: standing;
    grid-auto-flow: column;
    justify-content: start;
    align-items: center;
    gap: 10px;
  }

  .srow__year {
    display: none;
  }

  .srow__act,
  .srow__go {
    opacity: 1;
  }
}

@media (max-width: 720px) {
  .srow {
    grid-template-columns: 44px minmax(0, 1fr) auto;
    grid-template-areas:
      'avatar identity actions'
      '. progress progress'
      '. where where'
      '. standing standing';
  }

  .srow__meta {
    flex-wrap: wrap;
  }
}
</style>

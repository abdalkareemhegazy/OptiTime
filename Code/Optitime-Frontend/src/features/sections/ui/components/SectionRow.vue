<template>
  <li
    class="sr"
    :class="[
      `is-${section.component}`,
      `is-${section.status}`,
      { 'is-attention': section.attention },
    ]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <span class="sr__number" dir="ltr">{{ section.section_number || '—' }}</span>

    <div class="sr__main">
      <p class="sr__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="sr__open" @click="$emit('open')">
          {{ section.section_name }}
        </button>
      </p>
      <span class="sr__meta">
        <span class="sr__component">
          <i :class="COMPONENT_ICONS[section.component]" aria-hidden="true"></i>
          {{ t(`${KEY}.components.${section.component}`) }}
        </span>
        <span v-if="section.parent" class="sr__tie">
          <i class="bi bi-link-45deg" aria-hidden="true"></i>
          {{ t(`${KEY}.row.tiedTo`, { number: section.parent.section_number }) }}
        </span>
      </span>
    </div>

    <span class="sr__seats">
      <strong>{{ section.capacity }}</strong>
      <small>{{ t(`${KEY}.row.seats`) }}</small>
    </span>

    <div class="sr__teachers">
      <span
        v-for="teacher in section.teachers"
        :key="teacher.instructor_id"
        class="sr__teacher"
        :class="[
          `is-${teacher.role}`,
          { 'is-warn': teacher.qualified === false || teacher.overloaded },
        ]"
        :title="t(`${KEY}.roles.${teacher.role}`)"
      >
        <i :class="ROLE_ICONS[teacher.role]" aria-hidden="true"></i>
        <span class="sr__teacher-name">{{ teacher.displayName }}</span>
        <small v-if="teacher.load_share < 1" dir="ltr"
          >{{ sharePercent(teacher.load_share) }}%</small
        >
      </span>
      <span v-if="!section.teachers.length" class="sr__none">{{ t(`${KEY}.row.noTeacher`) }}</span>
    </div>

    <div class="sr__state">
      <span class="sr__status" :class="`is-${section.status}`">
        <i :class="STATUS_ICONS[section.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${section.status}`) }}
      </span>
      <span
        v-if="section.delivery_mode !== 'in_person'"
        class="sr__mode"
        :title="t(`${KEY}.delivery.${section.delivery_mode}`)"
      >
        <i :class="DELIVERY_ICONS[section.delivery_mode]" aria-hidden="true"></i>
        {{ t(`${KEY}.delivery.${section.delivery_mode}`) }}
      </span>
      <span v-if="section.language === 'en'" class="sr__mode" dir="ltr">EN</span>
    </div>

    <div class="sr__flags">
      <span v-for="flag in shownFlags" :key="flag" class="sr__flag" :class="`is-${flag}`">
        <i :class="FLAG_ICONS[flag]" aria-hidden="true"></i>
        {{ t(`${KEY}.flags.${flag}`) }}
      </span>
      <span
        v-if="section.restricted"
        class="sr__flag is-restricted"
        :title="t(`${KEY}.row.restricted`)"
      >
        <i class="bi bi-funnel" aria-hidden="true"></i>
        {{ t(`${KEY}.row.restrictedShort`) }}
      </span>
    </div>
  </li>
</template>

<script setup>
/**
 * One section of a course in the term: its number and name, its component
 * and the theory section it is tied to, its seats, its teachers with their
 * roles and shares, where it stands and how it is taught, and what is worth
 * a look.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  COMPONENT_ICONS,
  DELIVERY_ICONS,
  FLAG_ICONS,
  KEY,
  ROLE_ICONS,
  sharePercent,
  STATUS_ICONS,
} from '@/features/sections/lib/sections'

const props = defineProps({
  section: { type: Object, required: true },
  index: { type: Number, default: 0 },
})

defineEmits(['open'])

const { t } = useI18n()

/** The flags not already said elsewhere on the row: «no teacher» is, in the teachers' place. */
const shownFlags = computed(() => props.section.flags.filter((flag) => flag !== 'no_teacher'))
</script>

<style scoped>
.sr {
  position: relative;
  display: grid;
  grid-template-columns:
    52px minmax(150px, 1.3fr) 70px minmax(170px, 1.6fr) minmax(110px, 0.9fr)
    minmax(90px, 0.9fr);
  align-items: center;
  gap: 12px;
  padding: 10px 16px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle 400ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 24ms);
}

.sr:hover {
  background: color-mix(in srgb, #14b8a6 5%, var(--ot-surface));
}

.sr.is-attention::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 3px;
  background: var(--ot-amber);
}

.sr.is-cancelled {
  opacity: 0.6;
}

.sr__number {
  display: grid;
  place-items: center;
  height: 32px;
  border-radius: 10px;
  background: linear-gradient(135deg, #eef2ff, #e0e7ff);
  color: #3730a3;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.sr.is-lab .sr__number {
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1);
  color: #0f766e;
}

.sr.is-tutorial .sr__number {
  background: linear-gradient(135deg, #fffbeb, #fef3c7);
  color: #92400e;
}

.sr.is-cancelled .sr__number {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  text-decoration: line-through;
}

.sr__main {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.sr__name {
  margin: 0;
  min-width: 0;
}

.sr__open {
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

.sr__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.sr__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.sr__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.sr__component,
.sr__tie {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  white-space: nowrap;
}

.sr__tie {
  color: #0f766e;
  font-weight: 600;
}

.sr__seats {
  display: grid;
  justify-items: start;
  line-height: 1.1;
}

.sr__seats strong {
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sr__seats small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.sr__teachers {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  min-width: 0;
}

.sr__teacher {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 26px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.sr__teacher.is-primary {
  background: color-mix(in srgb, #14b8a6 14%, var(--ot-surface));
  color: #115e59;
}

.sr__teacher.is-primary i {
  color: #d97706;
}

.sr__teacher.is-warn {
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ot-amber) 70%, transparent);
}

.sr__teacher-name {
  min-width: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sr__teacher small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sr__none {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b45309;
}

.sr__state {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
}

.sr__status,
.sr__mode {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 22px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.sr__status.is-open {
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
}

.sr__status.is-closed {
  background: color-mix(in srgb, var(--ot-text-muted) 14%, transparent);
}

.sr__mode {
  background: color-mix(in srgb, var(--ot-cyan) 12%, transparent);
  color: #0e7490;
}

.sr__flags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  min-width: 0;
}

.sr__flag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 22px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
}

.sr__flag.is-untied,
.sr__flag.is-restricted {
  background: color-mix(in srgb, var(--ot-violet) 11%, transparent);
  color: #6d28d9;
}

@media (max-width: 1180px) {
  .sr {
    grid-template-columns: 52px minmax(0, 1fr) auto;
    grid-template-areas:
      'number main seats'
      '. teachers teachers'
      '. state state'
      '. flags flags';
    gap: 6px 12px;
  }

  .sr__number {
    grid-area: number;
  }

  .sr__main {
    grid-area: main;
  }

  .sr__seats {
    grid-area: seats;
    justify-items: end;
  }

  .sr__teachers {
    grid-area: teachers;
  }

  .sr__state {
    grid-area: state;
  }

  .sr__flags {
    grid-area: flags;
  }

  .sr__flags:empty,
  .sr__state:empty {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sr {
    animation: none;
  }
}
</style>

<template>
  <li
    class="ar"
    :class="[`is-${row.status}`, { 'is-short': row.flags.includes('short') }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <UserAvatar
      :avatar="row.avatar_url ?? ''"
      color="#7c3aed"
      :initials="initialsOf(row.displayName)"
    />

    <div class="ar__who">
      <p class="ar__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="ar__open" @click="$emit('open')">{{ row.displayName }}</button>
      </p>
      <span class="ar__meta">
        <span v-if="row.departmentName">{{ row.departmentName }}</span>
        <code v-if="row.employee_number" dir="ltr">{{ row.employee_number }}</code>
      </span>
    </div>

    <div class="ar__status">
      <span class="ar__chip" :class="`is-${row.status}`">
        <i :class="STATUS_ICONS[row.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.status.${row.status}`) }}
      </span>
      <small v-if="when" class="ar__when">{{ when }}</small>
    </div>

    <div class="ar__week">
      <span class="ar__hours">
        {{ t(`${KEY}.row.open`, { open: number(row.openHours, 1) }) }}
        <template v-if="row.loadHours">
          · {{ t(`${KEY}.row.teaches`, { load: number(row.loadHours, 1) }) }}
        </template>
      </span>
      <span
        class="ar__bar"
        role="img"
        :aria-label="
          t(`${KEY}.row.barLabel`, {
            open: number(row.openHours, 1),
            load: number(row.loadHours, 1),
          })
        "
      >
        <span class="ar__fill" :style="{ '--w': `${Math.round(row.loadShare * 100)}%` }"></span>
      </span>
    </div>

    <div class="ar__flags">
      <span v-for="flag in row.flags" :key="flag" class="ar__flag" :class="`is-${flag}`">
        <i :class="FLAG_ICONS[flag]" aria-hidden="true"></i>
        {{ t(`${KEY}.flags.${flag}`) }}
      </span>
      <span v-if="row.has_notes" class="ar__flag is-note" :title="t(`${KEY}.row.hasNotes`)">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
      </span>
    </div>

    <div class="ar__actions">
      <span v-if="row.reminders.count" class="ar__reminded" :title="remindedTitle">
        <i class="bi bi-bell" aria-hidden="true"></i>
        {{ row.reminders.count }}
      </span>
      <button
        v-if="canRemind && row.status !== 'submitted'"
        type="button"
        class="ar__remind"
        :aria-label="t(`${KEY}.actions.remindOne`, { name: row.displayName })"
        :disabled="busy"
        :title="t(`${KEY}.actions.remindOne`, { name: row.displayName })"
        @click="$emit('remind')"
      >
        <i class="bi" :class="busy ? 'bi-arrow-repeat ar__spin' : 'bi-bell'" aria-hidden="true"></i>
      </button>
    </div>
  </li>
</template>

<script setup>
/**
 * One teacher in the overview: where their week stands, how many hours it
 * leaves open against the hours they teach this term, what is worth a word,
 * and the reminders sent.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { relativeTime } from '@/lib/relativeTime'
import { KEY } from '@/features/availability-overview/lib/overview'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'
import { number } from '@/lib/formats'
import { initialsOf } from '@/lib/names'

const STATUS_ICONS = {
  none: 'bi bi-circle',
  draft: 'bi bi-pencil-square',
  submitted: 'bi bi-check2-circle',
}

const FLAG_ICONS = {
  short: 'bi bi-exclamation-octagon-fill',
  tight: 'bi bi-thermometer-half',
  under_min: 'bi bi-arrow-down-circle',
  unexplained: 'bi bi-question-circle',
}

const props = defineProps({
  row: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canRemind: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})

defineEmits(['open', 'remind'])

const { t, locale } = useI18n()

const when = computed(() => {
  const row = props.row
  if (row.status === 'submitted') return relativeTime(row.submitted_at, locale.value)
  if (row.status === 'draft') return relativeTime(row.updated_at, locale.value)
  return ''
})

const remindedTitle = computed(() => {
  const r = props.row.reminders
  if (!r.count) return ''
  return t(`${KEY}.row.reminded`, {
    count: r.count,
    when: relativeTime(r.last_at, locale.value),
  })
})
</script>

<style scoped>
.ar {
  position: relative;
  display: grid;
  grid-template-columns:
    44px minmax(160px, 1.5fr) minmax(120px, 0.9fr) minmax(150px, 1.2fr) minmax(120px, 1fr)
    auto;
  align-items: center;
  gap: 12px;
  padding: 11px 18px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 26ms);
}

.ar:first-child {
  border-top: none;
}

.ar:hover {
  background: color-mix(in srgb, var(--ot-violet) 4%, var(--ot-surface));
}

.ar.is-short::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 3px;
  background: var(--ot-danger);
}

.ar__who {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.ar__name {
  margin: 0;
  min-width: 0;
}

.ar__open {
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

.ar__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.ar__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.ar__meta {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ar__meta code {
  padding: 1px 6px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.ar__status {
  display: grid;
  gap: 3px;
  justify-items: start;
  min-width: 0;
}

.ar__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.ar__chip.is-submitted {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.ar__chip.is-draft {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.ar__when {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.ar__week {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.ar__hours {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.ar__bar {
  position: relative;
  display: block;
  height: 6px;
  border-radius: 99px;
  background: color-mix(in srgb, var(--ot-emerald) 18%, var(--ot-surface-3));
  overflow: hidden;
}

.ar__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--w);
  border-radius: inherit;
  background: linear-gradient(90deg, #8b5cf6, #6d28d9);
  transition: width var(--ot-d-slow) var(--ot-ease-out);
}

.ar.is-short .ar__fill {
  background: linear-gradient(90deg, #fb7185, #e11d48);
}

.ar__flags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  min-width: 0;
}

.ar__flag {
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

.ar__flag.is-short {
  background: color-mix(in srgb, var(--ot-danger) 13%, transparent);
  color: #be123c;
}

.ar__flag.is-tight,
.ar__flag.is-under_min {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.ar__flag.is-note {
  background: color-mix(in srgb, var(--ot-cyan) 14%, transparent);
  color: #0e7490;
}

.ar__actions {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
}

.ar__reminded {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.ar__remind {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: 1px solid color-mix(in srgb, var(--ot-violet) 35%, var(--ot-border));
  border-radius: 9px;
  background: var(--ot-surface);
  color: #6d28d9;
  font-size: 13px;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.ar__remind:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-violet) 10%, var(--ot-surface));
}

.ar__remind:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ar__spin {
  animation: ot-spin 900ms linear infinite;
}

@media (max-width: 1180px) {
  .ar {
    grid-template-columns: 44px minmax(0, 1fr) auto;
    grid-template-areas:
      'avatar who actions'
      '. status status'
      '. week week'
      '. flags flags';
    gap: 6px 12px;
  }

  .ar > :first-child {
    grid-area: avatar;
  }

  .ar__who {
    grid-area: who;
  }

  .ar__status {
    grid-area: status;
    grid-auto-flow: column;
    justify-content: start;
    align-items: center;
    gap: 8px;
  }

  .ar__week {
    grid-area: week;
  }

  .ar__flags {
    grid-area: flags;
  }

  .ar__actions {
    grid-area: actions;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ar {
    animation: none;
  }

  .ar__spin {
    animation: none;
  }
}
</style>

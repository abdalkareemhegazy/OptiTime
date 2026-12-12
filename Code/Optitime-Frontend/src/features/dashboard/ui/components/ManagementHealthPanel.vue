<template>
  <div class="mh">
    <p v-if="!findings.length" class="mh__clear">
      <i class="bi bi-shield-check" aria-hidden="true"></i>
      {{ t(`${KEY}.health.clear`) }}
    </p>

    <ul v-else class="mh__list">
      <li
        v-for="(row, index) in rows"
        :key="`${row.kind}-${row.code}`"
        class="fnd"
        :class="`is-${row.tone}`"
        :style="{ '--i': index }"
      >
        <component
          :is="row.to ? RouterLink : 'div'"
          class="fnd__body"
          v-bind="row.to ? { to: row.to } : {}"
        >
          <span class="fnd__icon"><i :class="row.icon" aria-hidden="true"></i></span>
          <span class="fnd__text">
            <span class="fnd__title">{{ row.title }}</span>
            <span class="fnd__hint">{{ row.hint }}</span>
          </span>
          <span class="fnd__count" dir="ltr">{{ row.count }}</span>
          <i v-if="row.to" class="fnd__go bi bi-chevron-left" aria-hidden="true"></i>
        </component>
      </li>

      <!-- A home screen lists what is worth acting on; the rest is a click away. -->
      <li v-if="hidden" class="fnd fnd--more">
        <RouterLink
          class="fnd__body"
          :to="{ name: 'management-reports', query: { focus: 'compliance' } }"
        >
          <span class="fnd__icon"><i class="bi bi-three-dots" aria-hidden="true"></i></span>
          <span class="fnd__text">
            <span class="fnd__title">{{ t(`${KEY}.health.more`, { count: hidden }) }}</span>
          </span>
          <i class="fnd__go bi bi-chevron-left" aria-hidden="true"></i>
        </RouterLink>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'

const KEY = 'pages.dashboard.management'

/** Which report panel actually answers each kind of finding. */
const FOCUS = Object.freeze({
  room_overlap: 'compliance',
  instructor_overlap: 'compliance',
  over_capacity: 'compliance',
  off_frame: 'compliance',
  flagged: 'compliance',
  idle_rooms: 'rooms',
  ungraded: '',
  pending_requests: '',
  overloaded: '',
  underloaded: '',
  idle_instructors: '',
})

const ICONS = Object.freeze({
  room_overlap: 'bi bi-door-closed',
  instructor_overlap: 'bi bi-person-exclamation',
  over_capacity: 'bi bi-people',
  off_frame: 'bi bi-calendar-x',
  flagged: 'bi bi-flag',
  idle_rooms: 'bi bi-door-open',
  overloaded: 'bi bi-speedometer2',
  underloaded: 'bi bi-hourglass-bottom',
  idle_instructors: 'bi bi-person-dash',
  pending_requests: 'bi bi-inbox',
  ungraded: 'bi bi-pencil-square',
})

const props = defineProps({
  /** Findings from the week, worst first. */
  findings: { type: Array, default: () => [] },
  /** How many to show before the rest become a link; 0 shows every one. */
  limit: { type: Number, default: 0 },
})

const { t } = useI18n()

const shown = computed(() =>
  props.limit > 0 ? props.findings.slice(0, props.limit) : props.findings,
)

const hidden = computed(() => Math.max(0, props.findings.length - shown.value.length))

const rows = computed(() =>
  shown.value.map((row) => {
    const group = row.kind === 'violation' ? 'violations' : 'alerts'
    const focus = FOCUS[row.code] ?? ''
    return {
      ...row,
      icon: ICONS[row.code] ?? 'bi bi-dot',
      tone: row.kind === 'violation' ? 'warn' : (row.tone ?? 'note'),
      title: t(`${KEY}.health.${group}.${row.code}.title`),
      hint: t(`${KEY}.health.${group}.${row.code}.hint`),
      to: focus ? { name: 'management-reports', query: { focus } } : null,
    }
  }),
)
</script>

<style scoped>
.mh {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

.mh__clear {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 26px 16px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #047857;
}

.mh__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
}

.fnd {
  border-top: 1px solid var(--ot-border-soft);
  animation: fnd-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 50ms);
}

.fnd:first-child {
  border-top: none;
}

@keyframes fnd-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.fnd__body {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 10px 2px;
  color: inherit;
  text-decoration: none;
}

a.fnd__body:hover .fnd__title {
  color: var(--ot-brand-700);
}

a.fnd__body:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
  border-radius: var(--ot-r-sm);
}

.fnd__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 13px;
}

.fnd.is-warn .fnd__icon {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
}

.fnd.is-info .fnd__icon {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
  color: #0e7490;
}

.fnd__text {
  flex: 1 1 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.fnd__title {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.fnd__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.fnd__count {
  flex: none;
  min-width: 30px;
  padding: 3px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  text-align: center;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.fnd.is-warn .fnd__count {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

.fnd__go {
  flex: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

html[dir='ltr'] .fnd__go {
  transform: rotate(180deg);
}

@media (prefers-reduced-motion: reduce) {
  .fnd {
    animation: none;
  }
}
</style>

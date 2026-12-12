<template>
  <div class="feed">
    <TransitionGroup v-if="items.length" name="feed" tag="ul" class="feed__list">
      <li v-for="(item, index) in items" :key="item.id" class="entry" :style="{ '--i': index }">
        <span class="entry__rail" aria-hidden="true"></span>

        <span class="entry__dot" :class="`entry__dot--${toneOf(item)}`">
          <i :class="iconOf(item)" aria-hidden="true"></i>
        </span>

        <div class="entry__body">
          <p class="entry__action">
            <strong>{{ item.action }}</strong>
          </p>
          <p class="entry__meta">
            <span class="entry__actor">{{
              item.actor || t('pages.dashboard.activity.system')
            }}</span>
            <span class="entry__sep"></span>
            <span>{{ relative(item.createdAt) }}</span>
          </p>
        </div>
      </li>
    </TransitionGroup>

    <p v-else class="feed__empty">
      <i class="bi bi-inbox" aria-hidden="true"></i>
      {{ t('pages.dashboard.activity.empty') }}
    </p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

defineProps({
  items: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()

const MODULE_ICONS = {
  api: 'bi bi-hdd-network',
  users: 'bi bi-person',
  roles: 'bi bi-shield-lock',
  schedules: 'bi bi-calendar3',
  schedule_settings: 'bi bi-sliders',
  courses: 'bi bi-journal-richtext',
  rooms: 'bi bi-door-open',
}

function iconOf(item) {
  const byAction = `${item.action || ''}`.split('.')[0]
  return MODULE_ICONS[byAction] || MODULE_ICONS[item.module] || 'bi bi-activity'
}

function toneOf(item) {
  const action = `${item.action || ''}`
  if (action.includes('delete')) return 'danger'
  if (action.includes('create') || action.includes('publish')) return 'success'
  if (item.eventType === 'error') return 'danger'
  if (item.eventType === 'warning') return 'warn'
  return 'brand'
}

/**
 * Intl handles Arabic plurals and phrasing natively, which keeps this free
 * of hand-written relative-time strings in each locale.
 */
function relative(value) {
  if (!value) return ''
  const then = new Date(value).getTime()
  if (Number.isNaN(then)) return ''

  const diffSeconds = Math.round((then - Date.now()) / 1000)
  const units = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['day', 86_400],
    ['hour', 3_600],
    ['minute', 60],
  ]

  try {
    const rtf = new Intl.RelativeTimeFormat(locale.value === 'ar' ? 'ar' : 'en', {
      numeric: 'auto',
    })
    for (const [unit, seconds] of units) {
      if (Math.abs(diffSeconds) >= seconds) {
        return rtf.format(Math.round(diffSeconds / seconds), unit)
      }
    }
    return rtf.format(diffSeconds, 'second')
  } catch {
    return new Date(value).toLocaleString()
  }
}
</script>

<style scoped>
.feed__list {
  display: grid;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.entry {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-3);
  padding: 9px 8px 9px 0;
  padding-inline-start: 0;
  border-radius: var(--ot-r-sm);
  transition: background var(--ot-d-base) var(--ot-ease);
  animation: entry-in 560ms var(--ot-ease-out) both calc(140ms + var(--i) * 70ms);
}

.entry:hover {
  background: var(--ot-surface-2);
}

@keyframes entry-in {
  0% {
    opacity: 0;
    transform: translateY(10px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Connecting spine between entries. */
.entry__rail {
  position: absolute;
  top: 34px;
  bottom: -2px;
  inset-inline-start: 15px;
  width: 1.5px;
  background: var(--ot-border);
}

.entry:last-child .entry__rail {
  display: none;
}

.entry__dot {
  position: relative;
  z-index: 1;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  border-radius: 10px;
  font-size: 13px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.entry:hover .entry__dot {
  transform: scale(1.08);
}

.entry__dot--brand {
  background: rgba(109, 94, 252, 0.12);
  color: var(--ot-brand-600);
}

.entry__dot--success {
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
}

.entry__dot--danger {
  background: rgba(251, 113, 133, 0.14);
  color: #b91c1c;
}

.entry__dot--warn {
  background: rgba(251, 191, 36, 0.18);
  color: #b45309;
}

.entry__body {
  min-width: 0;
  flex: 1;
}

.entry__action {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.entry__action strong {
  font-weight: 700;
}

.entry__meta {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.entry__actor {
  font-weight: 600;
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 14ch;
}

.entry__sep {
  width: 3px;
  height: 3px;
  border-radius: 50%;
  background: var(--ot-border-strong);
  flex-shrink: 0;
}

.feed__empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--ot-s-2);
  margin: 0;
  padding: var(--ot-s-8) 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

.feed__empty i {
  font-size: 22px;
  opacity: 0.6;
}

.feed-move,
.feed-enter-active,
.feed-leave-active {
  transition: all var(--ot-d-base) var(--ot-ease-out);
}

.feed-enter-from,
.feed-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@media (prefers-reduced-motion: reduce) {
  .entry {
    animation: none;
  }
}
</style>

<template>
  <button
    type="button"
    class="lrow"
    :class="[`is-${leave.status}`, { 'is-open': open }]"
    :style="{ '--i': index }"
    @click="$emit('open')"
  >
    <span class="lrow__badge" aria-hidden="true"><i :class="TYPE_ICONS[leave.type]"></i></span>
    <span class="lrow__body">
      <span class="lrow__title">
        <template v-if="team && leave.person">{{ localName(leave.person) }}</template>
        <template v-else>{{ t(`${KEY}.types.${leave.type}`) }}</template>
      </span>
      <span class="lrow__meta">
        <span v-if="team"
          ><i :class="TYPE_ICONS[leave.type]" aria-hidden="true"></i
          >{{ t(`${KEY}.types.${leave.type}`) }}</span
        >
        <span
          ><i class="bi bi-calendar-range" aria-hidden="true"></i
          >{{ rangeText(leave, locale) }}</span
        >
        <span>{{ daysText(leave.days, t) }}</span>
        <span v-if="team && leave.person?.department"
          ><i class="bi bi-diagram-3" aria-hidden="true"></i
          >{{ localName(leave.person.department) }}</span
        >
        <span v-if="leave.lectures"
          ><i class="bi bi-easel" aria-hidden="true"></i>{{ lecturesText(leave.lectures, t) }}</span
        >
      </span>
    </span>
    <span class="lrow__side">
      <span class="lrow__status">
        <i :class="STATUS_ICONS[leave.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${leave.status}`) }}
      </span>
      <span v-if="coverLine" class="lrow__cover" :class="`is-${coverTone}`">{{ coverLine }}</span>
    </span>
    <i class="bi bi-chevron-left lrow__chev" aria-hidden="true"></i>
  </button>
</template>

<script setup>
/**
 * A leave on one line: its kind (or, for a manager, who asked), its dates and
 * length, the lectures it falls on, where it stands and, approved, how many
 * of its lectures still wait for a substitute.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  KEY,
  STATUS_ICONS,
  TYPE_ICONS,
  daysText,
  lecturesText,
  rangeText,
} from '@/features/leaves/lib/leaves'
import { localName } from '@/lib/names'

const props = defineProps({
  leave: { type: Object, required: true },
  team: { type: Boolean, default: false },
  open: { type: Boolean, default: false },
  index: { type: Number, default: 0 },
})

defineEmits(['open'])
const { t, locale } = useI18n()

const waiting = computed(
  () => Number(props.leave.cover?.needed || 0) + Number(props.leave.cover?.proposed || 0),
)
const coverTone = computed(() => (waiting.value ? 'warn' : 'good'))
const coverLine = computed(() => {
  if (props.leave.status !== 'approved') return ''
  if (waiting.value) return t(`${KEY}.row.waiting`, { n: waiting.value })
  if (Number(props.leave.cover?.confirmed || 0)) return t(`${KEY}.row.covered`)
  return ''
})
</script>

<style scoped>
.lrow {
  --tone: #d97706;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto 18px;
  align-items: center;
  gap: 14px;
  width: 100%;
  padding: 12px 16px;
  border: 1px solid var(--ot-border-soft);
  border-inline-start: 4px solid var(--tone);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  animation: ot-settle 0.32s var(--ot-ease) both;
  animation-delay: calc(min(var(--i), 10) * 30ms);
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.lrow:hover,
.lrow.is-open {
  transform: translateY(-1px);
  box-shadow: 0 12px 26px -20px rgba(15, 23, 42, 0.55);
}

.lrow.is-open {
  border-color: color-mix(in srgb, var(--tone) 45%, transparent);
}

.lrow:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.lrow.is-approved {
  --tone: #059669;
}

.lrow.is-rejected {
  --tone: #dc2626;
}

.lrow.is-cancelled {
  --tone: #94a3b8;
}

.lrow__badge {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--tone) 13%, var(--ot-surface));
  color: color-mix(in srgb, var(--tone) 85%, #0f172a);
  font-size: var(--ot-t-md);
}

.lrow__body {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.lrow__title {
  overflow: hidden;
  font-size: var(--ot-t-base);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lrow__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.lrow__meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.lrow__side {
  display: grid;
  justify-items: end;
  gap: 4px;
}

.lrow__status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  white-space: nowrap;
}

.lrow__cover {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.lrow__cover.is-warn {
  color: #b45309;
}

.lrow__cover.is-good {
  color: #047857;
}

.lrow__chev {
  color: var(--ot-text-faint);
}

html[dir='ltr'] .lrow__chev {
  transform: scaleX(-1);
}

@media (max-width: 760px) {
  .lrow {
    grid-template-columns: auto minmax(0, 1fr) 18px;
    gap: 8px 12px;
  }

  .lrow__side {
    grid-column: 2;
    justify-items: start;
  }

  .lrow__chev {
    grid-column: 3;
    grid-row: 1 / span 2;
  }
}

@media (prefers-reduced-motion: reduce) {
  .lrow {
    animation: none;
    transition: none;
  }
}
</style>

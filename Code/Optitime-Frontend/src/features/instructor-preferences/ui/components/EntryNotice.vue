<template>
  <div class="en" :class="`is-${tone}`" role="status">
    <span class="en__icon" aria-hidden="true"><i :class="icon"></i></span>
    <div class="en__text">
      <strong>{{ title }}</strong>
      <span>{{ line }}</span>
      <span v-if="mine && statusLine" class="en__status">
        <i :class="STATUS_ICONS[status]" aria-hidden="true"></i>
        {{ statusLine }}
      </span>
    </div>
    <button
      v-if="term?.entry?.reason === 'elsewhere' && term.entry.collecting?.id"
      type="button"
      class="en__go"
      @click="$emit('go', term.entry.collecting.id)"
    >
      {{ t(`${KEY}.entry.goTo`, { term: localName(term.entry.collecting) }) }}
      <i
        class="bi"
        :class="locale === 'ar' ? 'bi-arrow-left' : 'bi-arrow-right'"
        aria-hidden="true"
      ></i>
    </button>
  </div>
</template>

<script setup>
/**
 * Where the term stands for availability — open until when, shut until
 * when or since when, collected for another term, closed — and where the
 * teacher's own week stands: handed in, a draft, changed since it was
 * handed in, or not started.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { daysUntil, sayMoment } from '@/features/semesters/lib/windows'
import { KEY } from '@/features/instructor-preferences/lib/availability'
import { localName } from '@/lib/names'

const STATUS_ICONS = {
  none: 'bi bi-circle',
  draft: 'bi bi-pencil-square',
  submitted: 'bi bi-check2-circle',
}

const props = defineProps({
  term: { type: Object, default: null },
  status: { type: String, default: 'none' },
  submittedAt: { type: String, default: '' },
  updatedAt: { type: String, default: '' },
  /** Whether to say where the reader's own week stands (a teacher's page, not the overview). */
  mine: { type: Boolean, default: true },
})

defineEmits(['go'])

const { t, locale } = useI18n()

const entry = computed(() => props.term?.entry ?? { open: false, reason: 'closed' })
const name = computed(() => localName(props.term))

const tone = computed(() => (entry.value.open ? 'open' : entry.value.opens_at ? 'waiting' : 'shut'))

const icon = computed(() => {
  if (entry.value.open) return 'bi bi-calendar2-heart'
  if (entry.value.reason === 'elsewhere') return 'bi bi-signpost-split'
  return entry.value.opens_at ? 'bi bi-hourglass-split' : 'bi bi-lock'
})

const title = computed(() =>
  entry.value.open
    ? t(`${KEY}.entry.openTitle`, { term: name.value })
    : t(`${KEY}.entry.shutTitle`, { term: name.value }),
)

const line = computed(() => {
  const at = (iso) => sayMoment(iso, locale.value)
  if (entry.value.open) {
    if (!entry.value.closes_at) return t(`${KEY}.entry.openAlways`)
    const days = daysUntil(entry.value.closes_at)
    return t(days > 0 ? countKey(`${KEY}.entry.openUntil`, days) : `${KEY}.entry.openToday`, {
      until: at(entry.value.closes_at),
      days,
    })
  }
  switch (entry.value.reason) {
    case 'elsewhere':
      return t(`${KEY}.entry.elsewhere`, {
        term: localName(entry.value.collecting),
      })
    case 'closed':
      return t(`${KEY}.entry.termClosed`)
    default:
      return entry.value.opens_at
        ? t(`${KEY}.entry.opensOn`, { from: at(entry.value.opens_at) })
        : entry.value.closed_at
          ? t(`${KEY}.entry.closedOn`, { at: at(entry.value.closed_at) })
          : t(`${KEY}.entry.shut`)
  }
})

const statusLine = computed(() => {
  const at = (iso) => sayMoment(iso, locale.value, { withTime: false })
  if (props.status === 'submitted')
    return t(`${KEY}.status.submittedOn`, { at: at(props.submittedAt) })
  if (props.status === 'draft') {
    return props.submittedAt
      ? t(`${KEY}.status.changedSince`, { at: at(props.submittedAt) })
      : t(`${KEY}.status.draftSaved`, { at: at(props.updatedAt) })
  }
  return t(`${KEY}.status.notStarted`)
})
</script>

<style scoped>
.en {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
  padding: 12px 16px;
  border: 1px solid var(--tone-border, var(--ot-border));
  border-radius: var(--ot-r-lg);
  background: var(--tone-bg, var(--ot-surface));
}

.en.is-open {
  --tone-border: color-mix(in srgb, var(--ot-emerald) 35%, transparent);
  --tone-bg: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
  --tone-ink: #047857;
}

.en.is-waiting {
  --tone-border: color-mix(in srgb, var(--ot-amber) 40%, transparent);
  --tone-bg: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  --tone-ink: #92400e;
}

.en.is-shut {
  --tone-border: var(--ot-border);
  --tone-bg: var(--ot-surface-2);
  --tone-ink: var(--ot-text-muted);
}

.en__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--tone-ink) 12%, transparent);
  color: var(--tone-ink);
  font-size: 17px;
}

.en__text {
  flex: 1 1 220px;
  display: grid;
  gap: 2px;
  min-width: 0;
}

.en__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.en__text > span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.en__text > .en__status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: 2px;
  font-weight: 600;
  color: var(--tone-ink);
}

.en__go {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 14px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.en__go:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}
</style>

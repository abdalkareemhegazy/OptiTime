<template>
  <li class="arow" :class="{ 'is-open': open }">
    <button
      type="button"
      class="arow__head"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-label="t(`${KEY}.detail.toggle`)"
      @click="$emit('toggle')"
    >
      <span class="arow__time">{{ time }}</span>

      <span class="arow__mark" :class="`arow__mark--${row.eventType}`">
        <i :class="EVENT_ICONS[row.eventType]" aria-hidden="true"></i>
        <span class="visually-hidden">{{ t(`${KEY}.eventTypes.${row.eventType}`) }}</span>
      </span>

      <span class="arow__body">
        <span class="arow__line">
          <span class="arow__avatar" aria-hidden="true">{{ initials }}</span>
          <b class="arow__actor">{{ actor }}</b>
          <span class="arow__said">{{ sentence }}</span>
          <em v-if="row.subject" class="arow__subject">{{ row.subject }}</em>
        </span>

        <span class="arow__meta">
          <span class="arow__chip">
            <i :class="MODULE_ICONS[row.module] || 'bi bi-dot'" aria-hidden="true"></i>
            {{ moduleLabel }}
          </span>
          <span v-if="role" class="arow__role">{{ role }}</span>
          <span v-if="row.ip" class="arow__ip" dir="ltr">{{ row.ip }}</span>
        </span>
      </span>

      <i class="arow__chev bi bi-chevron-down" aria-hidden="true"></i>
    </button>

    <transition name="det">
      <div v-if="open" class="arow__detail">
        <dl class="facts">
          <div v-for="fact in facts" :key="fact.key" class="fact">
            <dt>{{ t(`${KEY}.detail.${fact.key}`) }}</dt>
            <dd :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</dd>
          </div>
        </dl>

        <div v-if="changes.length" class="block">
          <h3 class="block__title">{{ t(`${KEY}.detail.changes`) }}</h3>
          <ul class="changes">
            <li v-for="change in changes" :key="change.field" class="change">
              <span class="change__field">{{ fieldLabel(change.field) }}</span>
              <span class="change__from">{{ change.from }}</span>
              <i class="bi bi-arrow-left-short change__arrow" aria-hidden="true"></i>
              <span class="change__to">{{ change.to }}</span>
            </li>
          </ul>
        </div>

        <div v-if="pairs.length" class="block">
          <h3 class="block__title">{{ t(`${KEY}.detail.saved`) }}</h3>
          <dl class="pairs">
            <div v-for="pair in pairs" :key="pair.label" class="pair">
              <dt>{{ fieldLabel(pair.label) }}</dt>
              <dd>{{ pair.value }}</dd>
            </div>
          </dl>
        </div>

        <p v-if="!pairs.length && !changes.length" class="arow__nothing">
          {{ t(`${KEY}.detail.nothingMore`) }}
        </p>
      </div>
    </transition>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { EVENT_ICONS, MODULE_ICONS, humanize } from '@/features/audit-logs/lib/auditCatalogue'

const KEY = 'pages.auditLogs'

const props = defineProps({
  /** A decorated row from the trail. */
  row: { type: Object, required: true },
  /** What the entry says, already in the reader's language. */
  sentence: { type: String, default: '' },
  actor: { type: String, default: '' },
  initials: { type: String, default: '·' },
  role: { type: String, default: '' },
  moduleLabel: { type: String, default: '' },
  time: { type: String, default: '' },
  open: { type: Boolean, default: false },
  /** What was saved with the entry, as label/value pairs. */
  pairs: { type: Array, default: () => [] },
  /** The fields an update changed, as before → after. */
  changes: { type: Array, default: () => [] },
})

defineEmits(['toggle'])

const { t, te } = useI18n()

/** The technical detail, shown only when it has something to say. */
const facts = computed(() =>
  [
    { key: 'target', value: targetText.value, ltr: true },
    { key: 'request', value: props.row.requestId, ltr: true },
    { key: 'ip', value: props.row.ip, ltr: true },
    { key: 'browser', value: props.row.userAgent, ltr: true },
    { key: 'action', value: props.row.action, ltr: true },
  ].filter((fact) => Boolean(fact.value)),
)

const targetText = computed(() => {
  if (!props.row.entity) return props.row.targetId
  return props.row.targetId ? `${props.row.entity} · ${props.row.targetId}` : props.row.entity
})

/** A saved field reads as words where the page knows the name. */
function fieldLabel(field) {
  const key = `${KEY}.fields.${field}`
  return te(key) ? t(key) : humanize(field)
}
</script>

<style scoped>
/* Entries are hairline-separated rows of one shape, not boxes inside boxes. */
.arow {
  border-top: 1px solid var(--ot-border-soft);
}

.arow:first-child {
  border-top: none;
}

.arow__head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  width: 100%;
  padding: 12px 18px;
  border: none;
  background: transparent;
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.arow__head:hover {
  background: var(--ot-surface-2);
}

.arow__head:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.arow__time {
  flex: none;
  min-width: 52px;
  padding-top: 3px;
  font-size: 0.66rem;
  font-weight: 800;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

/* ---- The dot that says how serious it is ------------------------------------------ */

.arow__mark {
  flex: none;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  font-size: 12px;
}

.arow__mark--success {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.arow__mark--info {
  background: color-mix(in srgb, #0284c7 14%, transparent);
  color: #075985;
}

.arow__mark--warning {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

.arow__mark--error {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
  color: #be123c;
}

/* ---- What happened ----------------------------------------------------------------- */

.arow__body {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.arow__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.5;
}

.arow__avatar {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: linear-gradient(140deg, #c7d2fe, #818cf8);
  color: #1e1b4b;
  font-size: 0.58rem;
  font-weight: 900;
}

.arow__actor {
  font-weight: 800;
  color: var(--ot-text);
}

.arow__subject {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text);
  font-style: normal;
  font-weight: 700;
  font-size: var(--ot-t-xs);
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.arow__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 5px 12px;
  font-size: 0.64rem;
  color: var(--ot-text-faint);
}

.arow__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.arow__chip i {
  font-size: 10px;
}

.arow__role {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.arow__ip {
  font-variant-numeric: tabular-nums;
}

.arow__chev {
  flex: none;
  margin-top: 4px;
  font-size: 11px;
  color: var(--ot-text-faint);
  transition: transform var(--ot-d-base) var(--ot-ease);
}

.arow.is-open .arow__chev {
  transform: rotate(180deg);
}

/* ---- The detail underneath ---------------------------------------------------------- */

.arow__detail {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 2px 18px 16px;
  padding-inline-start: 90px;
}

.det-enter-active,
.det-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.det-enter-from,
.det-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

.facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 10px 18px;
  margin: 0;
}

.fact {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
}

.fact dt {
  font-size: 0.6rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.fact dd {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.block {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 7px;
}

.block__title {
  margin: 0;
  font-size: 0.6rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.changes,
.pairs {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.change,
.pair {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 7px 12px;
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
}

.change__field,
.pair dt {
  flex: none;
  min-width: 110px;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.pair dd {
  margin: 0;
  min-width: 0;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.change__from {
  color: var(--ot-text-faint);
  text-decoration: line-through;
}

.change__arrow {
  color: var(--ot-text-faint);
}

/* The arrow points the way the language reads. */
html[dir='ltr'] .change__arrow {
  transform: scaleX(-1);
}

.change__to {
  font-weight: 700;
  color: #047857;
}

.arow__nothing {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

@media (max-width: 640px) {
  .arow__head {
    padding: 12px 14px;
    gap: 9px;
  }

  .arow__time {
    min-width: 42px;
  }

  .arow__detail {
    padding-inline: 14px;
    padding-inline-start: 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .arow__chev,
  .det-enter-active,
  .det-leave-active {
    transition: none;
  }
}
</style>

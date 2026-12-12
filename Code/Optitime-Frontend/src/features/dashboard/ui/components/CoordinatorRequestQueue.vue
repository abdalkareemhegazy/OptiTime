<template>
  <div class="rq">
    <div v-if="pending > 0" class="rq__split">
      <span class="rq__count">
        <b>{{ apologies }}</b>
        <small>{{ t(`${KEY}.requests.apologies`) }}</small>
      </span>
      <span class="rq__count">
        <b>{{ makeups }}</b>
        <small>{{ t(`${KEY}.requests.makeups`) }}</small>
      </span>
    </div>

    <ul v-if="items.length" class="rq__list">
      <li v-for="(item, index) in items" :key="item.id" class="req" :style="{ '--i': index }">
        <span class="req__type" :class="`req__type--${item.request_type}`">
          <i
            :class="item.request_type === 'makeup' ? 'bi bi-arrow-repeat' : 'bi bi-person-dash'"
            aria-hidden="true"
          ></i>
          {{ t(`${KEY}.requests.types.${item.request_type}`) }}
        </span>

        <span class="req__text">
          <span class="req__course">{{ item.course_label || t(`${KEY}.requests.noCourse`) }}</span>
          <span class="req__who">
            {{ item.instructor_name || t(`${KEY}.requests.someone`) }}
            <template v-if="item.section_label"> · {{ item.section_label }}</template>
          </span>
        </span>

        <span class="req__date">{{ item.requested_date }}</span>
      </li>
    </ul>

    <p v-else class="rq__clear">
      <i class="bi bi-check2-circle" aria-hidden="true"></i>
      {{ t(`${KEY}.requests.allClear`) }}
    </p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.coordinator'

defineProps({
  /** The pending requests that have waited longest. */
  items: { type: Array, default: () => [] },
  pending: { type: Number, default: 0 },
  apologies: { type: Number, default: 0 },
  makeups: { type: Number, default: 0 },
})

const { t } = useI18n()
</script>

<style scoped>
.rq {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.rq__split {
  display: flex;
  gap: 1px;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.rq__count {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.rq__count b {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.rq__count small {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* Rows share one anatomy, separated by hairlines. */
.rq__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.req {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 0;
  border-top: 1px solid var(--ot-border-soft);
  animation: req-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms + 120ms);
}

.req:first-child {
  border-top: none;
}

@keyframes req-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.req__type {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.6rem;
  font-weight: 800;
}

.req__type i {
  font-size: 10px;
}

.req__type--apology {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.req__type--makeup {
  background: color-mix(in srgb, var(--ot-cyan) 18%, transparent);
  color: #0e7490;
}

.req__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.req__course {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.req__who {
  font-size: 0.64rem;
  color: var(--ot-text-faint);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.req__date {
  flex: none;
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.rq__clear {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 14px 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.rq__clear i {
  font-size: 15px;
  color: var(--ot-emerald);
}

@media (max-width: 480px) {
  .req {
    flex-wrap: wrap;
  }

  .req__date {
    margin-inline-start: auto;
  }
}

@media (prefers-reduced-motion: reduce) {
  .req {
    animation: none;
  }
}
</style>

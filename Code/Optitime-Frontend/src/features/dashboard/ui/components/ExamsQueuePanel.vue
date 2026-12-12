<template>
  <div class="eq">
    <!-- Every seat marked and nobody has closed it: the work is done, only the
         closing is outstanding, and nothing used to say so. -->
    <p v-if="readyToClose" class="eq__ready">
      <i class="bi bi-unlock-fill" aria-hidden="true"></i>
      {{ t(`${KEY}.queue.readyToClose`, { count: readyToClose }) }}
    </p>

    <ul v-if="queue.length" class="eq__list">
      <li v-for="(row, index) in queue" :key="row.sessionId" class="qs" :style="{ '--i': index }">
        <RouterLink
          class="qs__link"
          :to="{ name: 'exams-session-grades', query: { session: row.sessionId } }"
        >
          <span class="qs__about">
            <span class="qs__code">{{ row.code }}</span>
            <span class="qs__meta">
              <span v-if="row.section">{{ row.section }}</span>
              <!-- Isolated, or the two clock runs read end-first in Arabic. -->
              <span v-if="row.start && row.end" dir="ltr">{{ row.start }}–{{ row.end }}</span>
              <span v-if="row.room">{{ row.room }}</span>
            </span>
          </span>

          <span class="qs__state">
            <span class="qs__meter" aria-hidden="true">
              <span class="qs__fill" :style="{ '--p': `${row.progress}%` }"></span>
            </span>
            <span class="qs__count" :class="{ 'is-ready': row.remaining === 0 }">
              {{
                row.remaining === 0
                  ? t(`${KEY}.queue.complete`)
                  : t(`${KEY}.queue.left`, { count: row.remaining })
              }}
            </span>
          </span>

          <i class="qs__go bi bi-chevron-left" aria-hidden="true"></i>
        </RouterLink>
      </li>
    </ul>

    <p v-else class="eq__empty">
      <i class="bi bi-check2-circle" aria-hidden="true"></i>
      {{ published ? t(`${KEY}.queue.allClosed`) : t(`${KEY}.queue.noTimetable`) }}
    </p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.exams'

defineProps({
  /** The few sittings worth picking up next, already ordered. */
  queue: { type: Array, default: () => [] },
  /** How many are marked through and waiting only to be closed. */
  readyToClose: { type: Number, default: 0 },
  published: { type: Boolean, default: false },
})

const { t } = useI18n()
</script>

<style scoped>
.eq {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.eq__ready {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 9px 13px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 30%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-emerald) 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #047857;
}

.eq__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.qs {
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 55ms);
}

.qs:first-child {
  border-top: none;
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.qs__link {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 9px 2px;
  color: inherit;
  text-decoration: none;
}

.qs__link:hover .qs__code {
  color: var(--ot-brand-700);
}

.qs__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
  border-radius: var(--ot-r-sm);
}

.qs__about {
  flex: 1 1 45%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.qs__code {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.qs__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.qs__state {
  flex: 1 1 35%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.qs__meter {
  height: 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.qs__fill {
  display: block;
  width: var(--p);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
  animation: fill-in 700ms var(--ot-ease-out) both;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.qs__count {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.qs__count.is-ready {
  color: #047857;
}

.qs__go {
  flex: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

html[dir='ltr'] .qs__go {
  transform: rotate(180deg);
}

.eq__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 16px 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (max-width: 560px) {
  .qs__link {
    flex-wrap: wrap;
  }

  .qs__about,
  .qs__state {
    flex: 1 1 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .qs,
  .qs__fill {
    animation: none;
  }
}
</style>

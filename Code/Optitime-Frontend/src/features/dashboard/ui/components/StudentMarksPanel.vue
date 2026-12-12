<template>
  <div class="sm">
    <!-- Where this term stands overall -->
    <div class="sm__head">
      <div class="sm__avg">
        <span class="sm__avg-value">
          <template v-if="marks.average !== null">{{ marks.average }}</template>
          <template v-else>—</template>
        </span>
        <span class="sm__avg-label">
          {{ marks.average !== null ? t(`${KEY}.marks.average`) : t(`${KEY}.marks.noneYet`) }}
        </span>
      </div>

      <dl class="sm__counts">
        <div class="sm__count">
          <dt>{{ t(`${KEY}.marks.courses`) }}</dt>
          <dd>{{ marks.courses }}</dd>
        </div>
        <div class="sm__count">
          <dt>{{ t(`${KEY}.marks.graded`) }}</dt>
          <dd>{{ marks.graded }}</dd>
        </div>
        <div class="sm__count" :class="{ 'is-waiting': marks.waiting > 0 }">
          <dt>{{ t(`${KEY}.marks.waiting`) }}</dt>
          <dd>{{ marks.waiting }}</dd>
        </div>
      </dl>
    </div>

    <!-- Course by course, best first -->
    <ul v-if="marks.rows.length" class="sm__list">
      <li
        v-for="(row, index) in shown"
        :key="row.id"
        class="mk"
        :class="{ 'is-waiting': !row.graded }"
        :style="{ '--i': index }"
      >
        <span class="mk__course">
          {{ row.course }}
          <small v-if="row.section">{{ row.section }}</small>
        </span>

        <span v-if="row.graded" class="mk__bar" aria-hidden="true">
          <span class="mk__fill" :style="{ '--p': `${barWidth(row.total)}%` }"></span>
        </span>
        <span v-else class="mk__pending">{{ t(`${KEY}.marks.waitingRow`) }}</span>

        <span v-if="row.graded" class="mk__score">
          <b>{{ row.total }}</b>
          <small v-if="row.letter">{{ row.letter }}</small>
        </span>
      </li>
    </ul>

    <p v-else class="sm__empty">
      <i class="bi bi-journal-text" aria-hidden="true"></i>
      {{ t(`${KEY}.marks.empty`) }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.student'

/** A card, not a transcript: the rest is on the grades page. */
const SHOWN = 5

const props = defineProps({
  /** The marks as the dashboard read them. */
  marks: { type: Object, required: true },
})

const { t } = useI18n()

const shown = computed(() => props.marks.rows.slice(0, SHOWN))

/** Marks are out of 100 here, and a bar is only drawn for a real one. */
function barWidth(total) {
  const value = Number(total)
  if (!Number.isFinite(value)) return 0
  return Math.max(2, Math.min(100, value))
}
</script>

<style scoped>
.sm {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

/* ---- The standing -------------------------------------------------------- */

.sm__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.sm__avg {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.sm__avg-value {
  font-size: var(--ot-t-xl);
  font-weight: 900;
  line-height: 1;
  color: var(--ot-brand-700);
  font-variant-numeric: tabular-nums;
}

.sm__avg-label {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.sm__counts {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 18px;
  margin: 0;
  margin-inline-start: auto;
}

.sm__count dt {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.sm__count dd {
  margin: 1px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sm__count.is-waiting dd {
  color: #b45309;
}

/* ---- Course by course ---------------------------------------------------- */

.sm__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.mk {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 9px 0;
  border-top: 1px solid var(--ot-border-soft);
  animation: mk-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms);
}

.mk:first-child {
  border-top: none;
}

@keyframes mk-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.mk.is-waiting {
  opacity: 0.72;
}

.mk__course {
  flex: 1 1 40%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mk__course small {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.mk__bar {
  flex: 1 1 30%;
  height: 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.mk__fill {
  display: block;
  width: var(--p);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
  animation: mk-fill 700ms var(--ot-ease-out) both;
}

@keyframes mk-fill {
  from {
    width: 0;
  }
}

.mk__pending {
  flex: 1 1 30%;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.mk__score {
  flex: none;
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-variant-numeric: tabular-nums;
}

.mk__score b {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.mk__score small {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.6rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.sm__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 18px 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (max-width: 560px) {
  .mk__bar {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mk,
  .mk__fill {
    animation: none;
  }
}
</style>

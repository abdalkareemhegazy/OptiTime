<template>
  <AppShell :page-title="t('routes.studentGrades')">
    <div class="sg">
      <!-- Hero -->
      <header class="gh">
        <div class="gh__cover" aria-hidden="true">
          <span class="gh__orb gh__orb--a"></span>
          <span class="gh__orb gh__orb--b"></span>
          <span class="gh__grid"></span>
        </div>

        <div class="gh__body">
          <!-- The average, standing on a tilted plane -->
          <div class="gh__rig" aria-hidden="true">
            <div class="gh__ring" :style="{ '--p': `${ringPercent}%` }">
              <span class="gh__ring-face">
                <template v-if="marks.average !== null">{{ marks.average }}</template>
                <template v-else>—</template>
              </span>
            </div>
          </div>

          <div class="gh__text">
            <span class="gh__eyebrow">
              <i class="bi bi-mortarboard" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
            </span>
            <h1 class="gh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="gh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="gh__actions">
            <label v-if="semesters.length" class="term">
              <span class="term__label">{{ t(`${KEY}.hero.term`) }}</span>
              <span class="term__control">
                <select
                  :value="semesterId"
                  :disabled="loading"
                  @change="selectSemester($event.target.value)"
                >
                  <option v-for="row in semesters" :key="row.id" :value="row.id">
                    {{ row.name }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>

            <AppActionButton
              v-if="can.export.value"
              icon="bi bi-file-earmark-arrow-down"
              :disabled="view !== 'list'"
              :loading="exporting"
              variant="ghost"
              @click="handleExport"
            >
              {{ t(`${KEY}.actions.exportPdf`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="gh__stats">
          <div
            v-for="(stat, index) in statCells"
            :key="stat.key"
            class="stat"
            :style="{ '--s': index }"
          >
            <dt class="stat__label">
              <i :class="stat.icon" aria-hidden="true"></i>
              {{ stat.label }}
            </dt>
            <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="gempty gempty--card">
          <span class="gempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="gempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="gempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="view === 'loading'" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 4" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="view === 'error'" key="error" class="gempty gempty--card">
          <span class="gempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="gempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="gempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="view === 'no-terms'" key="no-terms" class="gempty gempty--card">
          <span class="gempty__icon"><i class="bi bi-journal-x" aria-hidden="true"></i></span>
          <h2 class="gempty__title">{{ t(`${KEY}.empty.noTermsTitle`) }}</h2>
          <p class="gempty__text">{{ t(`${KEY}.empty.noTermsText`) }}</p>
        </section>

        <section v-else-if="view === 'empty'" key="empty" class="gempty gempty--card">
          <span class="gempty__icon"><i class="bi bi-inbox" aria-hidden="true"></i></span>
          <h2 class="gempty__title">{{ t(`${KEY}.empty.emptyTitle`) }}</h2>
          <p class="gempty__text">{{ t(`${KEY}.empty.emptyText`) }}</p>
        </section>

        <div v-else key="list" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sections.grades`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.sections.gradesHint`) }}</p>
            </div>
          </header>

          <ul class="rows">
            <li
              v-for="(row, index) in marks.rows"
              :key="row.id"
              class="gr"
              :class="{ 'is-waiting': !row.graded }"
              :style="{ '--i': index }"
            >
              <div class="gr__about">
                <p class="gr__course">
                  <span class="gr__code">{{ row.code }}</span>
                  <span class="gr__name">{{ row.name }}</span>
                  <span v-if="row.section" class="gr__section">{{ row.section }}</span>
                </p>
                <p class="gr__where">
                  <template v-if="row.day">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    {{ dayLabel(row.day) }}
                  </template>
                  <!-- Isolated, or the two clock runs are shown end-first in Arabic. -->
                  <span v-if="row.start && row.end" dir="ltr">{{ row.start }}–{{ row.end }}</span>
                  <template v-if="row.room">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    {{ row.room }}
                  </template>
                </p>
              </div>

              <!-- Where the mark came from, part by part -->
              <ul v-if="row.graded" class="parts">
                <li v-for="part in COMPONENTS" :key="part" class="part">
                  <span class="part__label">{{ t(`${KEY}.row.${part}`) }}</span>
                  <span class="part__value">
                    <b>{{ row[part] }}</b>
                    <small>{{ t(`${KEY}.row.of`, { max: MAX_COMPONENT_SCORE }) }}</small>
                  </span>
                  <span class="part__bar" aria-hidden="true">
                    <span class="part__fill" :style="{ '--p': `${partWidth(row[part])}%` }"></span>
                  </span>
                </li>
              </ul>

              <p v-else class="gr__pending">
                <i class="bi bi-hourglass" aria-hidden="true"></i>
                {{ t(`${KEY}.row.notMarked`) }}
              </p>

              <div class="gr__score" :class="`gr__score--${toneFor(row.total)}`">
                <template v-if="row.graded">
                  <span class="gr__total">{{ row.total }}</span>
                  <span v-if="row.letter" class="gr__letter">{{ row.letter }}</span>
                  <span v-if="dateLabel(row.gradedAt)" class="gr__when">
                    {{ t(`${KEY}.row.markedOn`, { date: dateLabel(row.gradedAt) }) }}
                  </span>
                </template>
                <span v-else class="gr__total gr__total--none">—</span>
              </div>
            </li>
          </ul>

          <!-- What the letters mean, so a mark can be read without asking -->
          <footer class="scale">
            <span class="scale__title">
              <i class="bi bi-rulers" aria-hidden="true"></i>
              {{ t(`${KEY}.scale.title`) }}
            </span>
            <span class="scale__row">
              <span
                v-for="step in scale"
                :key="step.letter"
                class="scale__chip"
                :class="`scale__chip--${step.tone}`"
                :title="t(`${KEY}.scale.from`, { min: step.min })"
              >
                <b>{{ step.letter }}</b>
                <small>{{ step.min }}</small>
              </span>
            </span>
            <span class="scale__hint">
              {{ t(`${KEY}.scale.hint`, { max: MAX_COMPONENT_SCORE }) }}
            </span>
          </footer>
        </div>
      </transition>
    </div>
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import {
  COMPONENTS,
  MAX_COMPONENT_SCORE,
  scaleRows,
  toneFor,
} from '@/features/session-grades/lib/studentMarks'
import { useStudentGradesPage } from '@/features/session-grades/model/composables/useStudentGradesPage'

const KEY = 'pages.studentGrades'

const { t } = useI18n()
const toast = useToast()

const {
  loading,
  exporting,
  view,
  semesters,
  semesterId,
  marks,
  can,
  selectSemester,
  exportPdf,
  dayLabel,
  dateLabel,
  retry,
} = useStudentGradesPage()

const scale = scaleRows()

/** The ring reads empty rather than zero when nothing has been marked. */
const ringPercent = computed(() => (marks.value.average === null ? 0 : marks.value.average))

function partWidth(value) {
  const numeric = Number(value)
  if (!Number.isFinite(numeric) || numeric <= 0) return 0
  return Math.max(3, Math.min(100, (numeric / MAX_COMPONENT_SCORE) * 100))
}

const statCells = computed(() => [
  {
    key: 'average',
    icon: 'bi bi-mortarboard',
    label: t(`${KEY}.stats.average`),
    value: marks.value.average ?? 0,
    note:
      marks.value.average !== null
        ? t(`${KEY}.stats.averageNote`, { count: marks.value.graded })
        : t(`${KEY}.stats.averageNone`),
    tone: marks.value.average === null ? 'none' : '',
  },
  {
    key: 'marked',
    icon: 'bi bi-check2-circle',
    label: t(`${KEY}.stats.marked`),
    value: marks.value.graded,
    note: t(`${KEY}.stats.markedNote`, { count: marks.value.courses }),
  },
  {
    key: 'waiting',
    icon: 'bi bi-hourglass-split',
    label: t(`${KEY}.stats.waiting`),
    value: marks.value.waiting,
    note: t(`${KEY}.stats.waitingNote`),
    tone: marks.value.waiting > 0 ? 'warn' : '',
  },
  {
    key: 'passed',
    icon: 'bi bi-patch-check',
    label: t(`${KEY}.stats.passed`),
    value: marks.value.passed,
    note: t(`${KEY}.stats.passedNote`),
  },
])

async function handleExport() {
  if (!(await exportPdf())) toast.error(t(`${KEY}.errors.pdfFailed`))
}
</script>

<style scoped>
.sg {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 40px;
}

/* ---- Hero ---------------------------------------------------------------- */

.gh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #ecfdf5, #d1fae5 55%, #99f6e4);
  box-shadow: var(--ot-shadow-sm);
}

.gh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.gh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(10px);
}

.gh__orb--a {
  inset-block-start: -130px;
  inset-inline-end: -40px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(5, 150, 105, 0.2), transparent 70%);
  animation: drift 16s var(--ot-ease) infinite;
}

.gh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(13, 148, 136, 0.16), transparent 70%);
  animation: drift 21s var(--ot-ease) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.gh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 88% 6%, #000, transparent 74%);
}

.gh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The average, tilted in depth ---------------------------------------- */

.gh__rig {
  flex: none;
  width: 96px;
  height: 92px;
  perspective: 600px;
}

.gh__ring {
  display: grid;
  place-items: center;
  width: 92px;
  height: 92px;
  border-radius: 50%;
  /* The sweep is the average out of 100. */
  background: conic-gradient(#059669 calc(var(--p) * 3.6deg), rgba(4, 120, 87, 0.16) 0);
  transform: rotateX(38deg) rotateZ(-12deg);
  box-shadow: 0 16px 26px rgba(4, 120, 87, 0.26);
  animation: ring-in 900ms var(--ot-ease-out) backwards;
}

@keyframes ring-in {
  from {
    opacity: 0;
    transform: rotateX(38deg) rotateZ(-12deg) translateZ(-30px);
  }
}

.gh__ring-face {
  display: grid;
  place-items: center;
  width: 66px;
  height: 66px;
  border-radius: 50%;
  background: #ecfdf5;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: #064e3b;
  font-variant-numeric: tabular-nums;
}

.gh__text {
  flex: 1;
  min-width: 0;
}

.gh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #047857;
}

.gh__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  letter-spacing: -0.01em;
  color: #064e3b;
}

.gh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #047857;
  line-height: 1.6;
}

.gh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px;
}

/* ---- The term being read ------------------------------------------------- */

.term {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.term__label {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: #047857;
}

.term__control {
  position: relative;
  display: flex;
  align-items: center;
}

.term select {
  width: 100%;
  max-width: 220px;
  height: 40px;
  padding-inline: 13px 32px;
  border: 1px solid color-mix(in srgb, #047857 26%, transparent);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.term select:disabled {
  opacity: 0.6;
  cursor: progress;
}

.term__control i {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  color: #047857;
  pointer-events: none;
}

.term select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Stats --------------------------------------------------------------- */

.gh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #047857 14%, transparent);
  background: color-mix(in srgb, #047857 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #ecfdf5 84%, transparent);
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

@keyframes stat-in {
  from {
    opacity: 0;
    transform: translateY(7px);
  }
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #047857;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #064e3b;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #b45309;
}

.stat__value--none {
  color: var(--ot-text-faint);
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #047857;
  opacity: 0.85;
}

/* ---- The courses --------------------------------------------------------- */

.panel {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.panel__head {
  padding: 18px 20px 12px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.panel__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

.rows {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Rows share one anatomy, separated by hairlines rather than boxed one by one. */
.gr {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 14px 20px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 50ms);
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.gr.is-waiting {
  background: color-mix(in srgb, var(--ot-amber) 4%, transparent);
}

.gr__about {
  flex: 1 1 32%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.gr__course {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  min-width: 0;
}

.gr__code {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.gr__name {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.gr__section {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.6rem;
  font-weight: 800;
}

.gr__where {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.gr__where i {
  font-size: 10px;
}

/* ---- Where a mark came from ---------------------------------------------- */

.parts {
  flex: 1 1 40%;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
  min-width: 0;
}

.part {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.part__label {
  font-size: 0.58rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.part__value {
  display: flex;
  align-items: baseline;
  gap: 4px;
  font-variant-numeric: tabular-nums;
}

.part__value b {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.part__value small {
  font-size: 0.56rem;
  color: var(--ot-text-faint);
}

.part__bar {
  height: 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.part__fill {
  display: block;
  width: var(--p);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, #34d399, #0d9488);
  animation: fill-in 700ms var(--ot-ease-out) both;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.gr__pending {
  flex: 1 1 40%;
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #b45309;
}

/* ---- What it came to ----------------------------------------------------- */

.gr__score {
  flex: none;
  display: grid;
  justify-items: end;
  gap: 2px;
  min-width: 92px;
}

.gr__total {
  font-size: var(--ot-t-lg);
  font-weight: 900;
  line-height: 1;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.gr__total--none {
  color: var(--ot-text-faint);
}

.gr__score--high .gr__total {
  color: #047857;
}

.gr__score--good .gr__total {
  color: #0d9488;
}

.gr__score--pass .gr__total {
  color: #b45309;
}

.gr__score--fail .gr__total {
  color: #be123c;
}

.gr__letter {
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.64rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.gr__when {
  font-size: 0.58rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

/* ---- The scale ----------------------------------------------------------- */

.scale {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  padding: 14px 20px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.scale__title {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
}

.scale__row {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.scale__chip {
  display: inline-flex;
  align-items: baseline;
  gap: 4px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.62rem;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.scale__chip b {
  font-weight: 800;
  color: var(--ot-text);
}

.scale__chip--high {
  background: color-mix(in srgb, var(--ot-emerald) 18%, transparent);
}

.scale__chip--good {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
}

.scale__chip--pass {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
}

.scale__chip--fail {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
}

.scale__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Loading, empty, error ----------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.skel {
  height: 78px;
  background: linear-gradient(
    90deg,
    var(--ot-surface) 25%,
    color-mix(in srgb, var(--ot-surface-3) 60%, #fff) 37%,
    var(--ot-surface) 63%
  );
  background-size: 400% 100%;
  animation: shimmer 1.5s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.gempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  text-align: center;
}

.gempty--card {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
}

.gempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.gempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.gempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

@media (max-width: 1100px) {
  .gr {
    flex-wrap: wrap;
  }

  .gr__about {
    flex: 1 1 100%;
  }

  .parts {
    flex: 1 1 70%;
  }
}

@media (max-width: 900px) {
  .gh__body {
    flex-wrap: wrap;
  }

  .gh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 620px) {
  .gh__body {
    padding: 18px;
  }

  .gh__rig {
    display: none;
  }

  .gh__actions {
    width: 100%;
  }

  .term select {
    max-width: none;
  }

  .stat {
    padding: 11px 14px;
  }

  .gr {
    padding: 14px;
  }

  .parts {
    flex: 1 1 100%;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .gr__score {
    justify-items: start;
    min-width: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .gh__orb,
  .gh__ring,
  .gr,
  .part__fill,
  .skel {
    animation: none;
  }
}
</style>

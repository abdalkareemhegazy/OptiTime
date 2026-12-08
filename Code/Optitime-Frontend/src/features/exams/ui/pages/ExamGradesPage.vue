<template>
  <AppShell :page-title="t('routes.examsSessionGrades')">
    <div class="gs">
      <!-- What is being marked -->
      <header class="sh">
        <button type="button" class="sh__back" @click="backToQueue">
          <i class="bi bi-chevron-right" aria-hidden="true"></i>
          {{ t(`${KEY}.hero.back`) }}
        </button>

        <div class="sh__body">
          <div class="sh__text">
            <span class="sh__eyebrow">
              <i class="bi bi-clipboard-check" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
            </span>
            <h1 class="sh__title">
              <template v-if="session">
                <span class="sh__code">{{ session.code }}</span>
                <span class="sh__name">{{ session.course }}</span>
              </template>
              <template v-else>{{ t(`${KEY}.title`) }}</template>
            </h1>
            <p v-if="session" class="sh__where">
              <span v-if="session.section" class="sh__section">{{ session.section }}</span>
              <template v-if="session.day">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                {{ dayLabel(session.day) }}
              </template>
              <!-- Isolated, or the two clock runs read end-first in Arabic. -->
              <span v-if="session.start && session.end" dir="ltr">
                {{ session.start }}–{{ session.end }}
              </span>
              <template v-if="session.room">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                {{ session.room }}
              </template>
              <template v-if="session.instructor">
                <i class="bi bi-person" aria-hidden="true"></i>
                {{ session.instructor }}
              </template>
            </p>
          </div>

          <div class="sh__actions">
            <span v-if="session" class="sh__state" :class="isClosed ? 'is-closed' : 'is-open'">
              <i :class="isClosed ? 'bi bi-lock-fill' : 'bi bi-pencil'" aria-hidden="true"></i>
              {{ isClosed ? t(`${KEY}.status.closed`) : t(`${KEY}.status.open`) }}
            </span>

            <AppActionButton
              v-if="can.export.value && view === 'sheet'"
              icon="bi bi-file-earmark-arrow-down"
              :loading="exporting"
              variant="ghost"
              @click="exportPdf"
            >
              {{ t(`${KEY}.actions.exportPdf`) }}
            </AppActionButton>

            <AppActionButton
              v-if="can.close.value && view === 'sheet' && !isClosed"
              icon="bi bi-lock"
              :disabled="busy || summary.remaining > 0 || summary.unsaved > 0"
              :loading="busy"
              variant="ghost"
              @click="close"
            >
              {{ t(`${KEY}.actions.close`) }}
            </AppActionButton>

            <AppActionButton
              v-if="can.close.value && view === 'sheet' && isClosed"
              icon="bi bi-unlock"
              :loading="busy"
              variant="ghost"
              @click="reopen"
            >
              {{ t(`${KEY}.actions.reopen`) }}
            </AppActionButton>
          </div>
        </div>

        <dl v-if="view === 'sheet'" class="sh__stats">
          <div
            v-for="(stat, index) in statCells"
            :key="stat.key"
            class="stat"
            :style="{ '--s': index }"
          >
            <dt class="stat__label">{{ stat.label }}</dt>
            <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
              {{ stat.value }}
            </dd>
          </div>
        </dl>
      </header>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="sempty">
          <span class="sempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="view === 'picker'" key="picker" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.picker.title`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.picker.hint`) }}</p>
            </div>
            <AppActionButton icon="bi bi-grid-1x2" variant="ghost" @click="backToQueue">
              {{ t(`${KEY}.picker.overview`) }}
            </AppActionButton>
          </header>

          <ul v-if="picker.length" class="plist">
            <li
              v-for="(row, index) in picker"
              :key="row.sessionId"
              class="psit"
              :class="{ 'is-closed': row.isDone }"
              :style="{ '--i': index }"
            >
              <button type="button" class="psit__btn" @click="choose(row.sessionId)">
                <span class="psit__state" :class="row.isDone ? 'is-closed' : 'is-open'">
                  <i
                    :class="row.isDone ? 'bi bi-lock-fill' : 'bi bi-pencil'"
                    aria-hidden="true"
                  ></i>
                  {{ row.isDone ? t(`${KEY}.picker.closed`) : t(`${KEY}.picker.open`) }}
                </span>

                <span class="psit__about">
                  <span class="psit__code">
                    {{ row.code }}
                    <small>{{ row.course }}</small>
                  </span>
                  <span class="psit__meta">
                    <span v-if="row.section">{{ row.section }}</span>
                    <!-- Isolated, or the two clock runs read end-first in Arabic. -->
                    <span v-if="row.start && row.end" dir="ltr">{{ row.start }}-{{ row.end }}</span>
                    <span v-if="row.room">{{ row.room }}</span>
                  </span>
                </span>

                <span class="psit__progress">
                  <span class="psit__meter" aria-hidden="true">
                    <span class="psit__fill" :style="{ '--p': `${row.progress}%` }"></span>
                  </span>
                  <span
                    class="psit__count"
                    :class="{ 'is-ready': !row.isDone && row.remaining === 0 }"
                  >
                    {{
                      row.remaining === 0
                        ? t(`${KEY}.picker.complete`)
                        : t(`${KEY}.picker.left`, { count: row.remaining })
                    }}
                  </span>
                </span>

                <i class="psit__go bi bi-chevron-left" aria-hidden="true"></i>
              </button>
            </li>
          </ul>

          <p v-else class="pempty">
            <i class="bi bi-clipboard-x" aria-hidden="true"></i>
            {{
              pickerState === 'not_published'
                ? t(`${KEY}.picker.notPublished`)
                : pickerState === 'no_semester'
                  ? t(`${KEY}.picker.noTerm`)
                  : pickerState === 'error'
                    ? t(`${KEY}.picker.failed`)
                    : t(`${KEY}.picker.empty`)
            }}
          </p>
        </div>

        <div v-else-if="view === 'loading'" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="view === 'error'" key="error" class="sempty">
          <span class="sempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="view === 'empty'" key="empty" class="sempty">
          <span class="sempty__icon"><i class="bi bi-person-x" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.emptyTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.emptyText`) }}</p>
        </section>

        <div v-else key="sheet" class="panel">
          <!-- A closed sitting explains itself rather than silently refusing -->
          <p v-if="isClosed" class="banner">
            <i class="bi bi-lock-fill" aria-hidden="true"></i>
            <span>
              <strong>{{ t(`${KEY}.banner.closedTitle`) }}</strong>
              {{ t(`${KEY}.banner.closedText`) }}
              <template v-if="session?.closedAt">
                {{ t(`${KEY}.status.closedAt`, { date: dateLabel(session.closedAt) }) }}
              </template>
            </span>
          </p>

          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sheet.title`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.sheet.hint`, { max: MAX_COMPONENT_SCORE }) }}</p>
            </div>
            <AppActionButton
              v-if="editable && summary.unsaved > 0"
              icon="bi bi-check2-all"
              :loading="busy"
              variant="primary"
              @click="saveAll"
            >
              {{ t(`${KEY}.actions.saveAll`, { count: summary.unsaved }) }}
            </AppActionButton>
          </header>

          <div class="sheet" role="table">
            <div class="sheet__head" role="row">
              <span role="columnheader">{{ t(`${KEY}.columns.number`) }}</span>
              <span role="columnheader">{{ t(`${KEY}.columns.student`) }}</span>
              <span v-for="part in GRADE_COMPONENT_KEYS" :key="part" role="columnheader">
                {{ t(`${KEY}.columns.${part}`) }}
              </span>
              <span role="columnheader">{{ t(`${KEY}.columns.total`) }}</span>
              <span role="columnheader">{{ t(`${KEY}.columns.actions`) }}</span>
            </div>

            <div
              v-for="(row, index) in sheet"
              :key="row.student_id"
              class="srow"
              :class="{ 'is-dirty': row.dirty, 'is-pending': !row.graded && !row.dirty }"
              role="row"
              :style="{ '--i': index }"
            >
              <span class="srow__index" role="cell">{{ index + 1 }}</span>

              <span class="srow__who" role="cell">
                <b>{{ row.name }}</b>
                <small dir="ltr">{{ row.university_number }}</small>
              </span>

              <label
                v-for="part in GRADE_COMPONENT_KEYS"
                :key="part"
                class="srow__part"
                role="cell"
              >
                <span class="srow__part-label">{{ t(`${KEY}.columns.${part}`) }}</span>
                <input
                  class="srow__input"
                  type="number"
                  inputmode="decimal"
                  min="0"
                  :max="MAX_COMPONENT_SCORE"
                  step="0.5"
                  :disabled="!editable || savingId === row.student_id"
                  :value="row.draft[part]"
                  @input="updateDraft(row.student_id, part, $event.target.value)"
                />
              </label>

              <span class="srow__total" role="cell">
                <b>{{ row.draft.total }}</b>
                <small v-if="row.draft.letter_grade">{{ row.draft.letter_grade }}</small>
                <em v-if="!row.graded && !row.dirty">{{ t(`${KEY}.row.notMarked`) }}</em>
              </span>

              <span class="srow__do" role="cell">
                <button
                  v-if="editable && row.dirty"
                  type="button"
                  class="act act--save"
                  :disabled="savingId === row.student_id"
                  @click="saveRow(row.student_id)"
                >
                  <i class="bi bi-check2" aria-hidden="true"></i>
                  {{ t(`${KEY}.row.save`) }}
                </button>
                <button
                  v-if="editable && row.dirty"
                  type="button"
                  class="act"
                  @click="resetDraft(row.student_id)"
                >
                  <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                  {{ t(`${KEY}.row.reset`) }}
                </button>
              </span>
            </div>
          </div>
        </div>
      </transition>
    </div>
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { GRADE_COMPONENT_KEYS, MAX_COMPONENT_SCORE } from '@/features/exams/lib/examSessions'
import { useExamGradesPage } from '@/features/exams/model/composables/useExamGradesPage'

const KEY = 'pages.examsSessionGrades'

const { t, locale } = useI18n()

const {
  busy,
  savingId,
  exporting,
  view,
  picker,
  pickerState,
  choose,
  session,
  sheet,
  summary,
  isClosed,
  editable,
  can,
  updateDraft,
  resetDraft,
  saveRow,
  saveAll,
  close,
  reopen,
  exportPdf,
  backToQueue,
  dayLabel,
  retry,
} = useExamGradesPage()

function dateLabel(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return date.toLocaleDateString(locale.value === 'ar' ? 'ar-SY' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

const statCells = computed(() => [
  { key: 'students', label: t(`${KEY}.stats.students`), value: summary.value.students },
  { key: 'graded', label: t(`${KEY}.stats.graded`), value: summary.value.graded },
  {
    key: 'remaining',
    label: t(`${KEY}.stats.remaining`),
    value: summary.value.remaining,
    tone: summary.value.remaining > 0 ? 'warn' : '',
  },
  {
    key: 'average',
    label: t(`${KEY}.stats.average`),
    value: summary.value.average ?? t(`${KEY}.stats.averageNone`),
  },
  { key: 'passed', label: t(`${KEY}.stats.passed`), value: summary.value.passed },
])
</script>

<style scoped>
.gs {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 40px;
}

/* ---- What is being marked ------------------------------------------------ */

.sh {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.sh__back {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 14px 20px 0;
  padding: 4px 10px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.sh__back:hover {
  color: var(--ot-text);
}

.sh__back:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

html[dir='ltr'] .sh__back i {
  transform: rotate(180deg);
}

.sh__body {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px 20px;
  padding: 12px 20px 18px;
}

.sh__text {
  flex: 1 1 320px;
  min-width: 0;
}

.sh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.sh__title {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 10px;
  margin: 4px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: var(--ot-text);
}

.sh__name {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.sh__where {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  margin: 6px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.sh__where i {
  font-size: 11px;
  color: var(--ot-text-faint);
}

.sh__section {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.6rem;
  font-weight: 800;
}

.sh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.sh__state {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.sh__state.is-open {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.sh__state.is-closed {
  background: color-mix(in srgb, var(--ot-emerald) 18%, transparent);
  color: #047857;
}

.sh__stats {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-border-soft);
}

.stat {
  padding: 11px 18px;
  background: var(--ot-surface-2);
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 60ms + 100ms);
}

@keyframes stat-in {
  from {
    opacity: 0;
    transform: translateY(7px);
  }
}

.stat__label {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.stat__value {
  margin: 2px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #b45309;
}

/* ---- The sheet ----------------------------------------------------------- */

.panel {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.banner {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin: 0;
  padding: 12px 18px;
  background: color-mix(in srgb, var(--ot-emerald) 9%, var(--ot-surface));
  border-bottom: 1px solid var(--ot-border-soft);
  font-size: var(--ot-t-xs);
  color: #047857;
  line-height: 1.55;
}

.banner strong {
  margin-inline-end: 5px;
}

.panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
  padding: 16px 18px;
  border-bottom: 1px solid var(--ot-border-soft);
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
}

.sheet {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.sheet__head,
.srow {
  display: grid;
  grid-template-columns: 34px minmax(0, 1.6fr) repeat(4, 74px) 92px minmax(0, 150px);
  align-items: center;
  gap: 10px;
  padding: 10px 18px;
}

.sheet__head {
  border-bottom: 1px solid var(--ot-border);
  background: var(--ot-surface-2);
  font-size: 0.6rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.srow {
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 400ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 30ms);
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(5px);
  }
}

.srow.is-pending {
  background: color-mix(in srgb, var(--ot-amber) 4%, transparent);
}

.srow.is-dirty {
  background: color-mix(in srgb, var(--ot-brand-500) 6%, transparent);
}

.srow__index {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.srow__who {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.srow__who b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.srow__who small {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.srow__part-label {
  display: none;
}

.srow__input {
  width: 100%;
  height: 34px;
  padding-inline: 8px;
  border: 1px solid var(--ot-border);
  border-radius: 9px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  text-align: center;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.srow__input:focus-visible {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.srow__input:disabled {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  cursor: not-allowed;
}

.srow__total {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 5px;
  font-variant-numeric: tabular-nums;
}

.srow__total b {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
}

.srow__total small {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.6rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.srow__total em {
  font-size: 0.6rem;
  font-style: normal;
  color: #b45309;
}

.srow__do {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.act {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 30px;
  padding: 0 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.act i {
  font-size: 11px;
}

.act:hover:not(:disabled) {
  border-color: var(--ot-border-strong);
  color: var(--ot-text);
}

.act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.act--save {
  border-color: transparent;
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.act--save:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-emerald) 24%, transparent);
  color: #047857;
}

.act:disabled {
  opacity: 0.6;
  cursor: progress;
}

/* ---- Choosing a sitting, when the page was opened without one ------------ */

.plist {
  margin: 0;
  padding: 0;
  list-style: none;
}

.psit {
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.psit:first-child {
  border-top: none;
}

.psit.is-closed {
  background: color-mix(in srgb, var(--ot-emerald) 4%, transparent);
}

.psit__btn {
  display: flex;
  align-items: center;
  gap: 14px;
  width: 100%;
  padding: 13px 18px;
  border: none;
  background: none;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.psit__btn:hover .psit__code {
  color: var(--ot-brand-700);
}

.psit__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.psit__state {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: 0.62rem;
  font-weight: 800;
  white-space: nowrap;
}

.psit__state.is-open {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.psit__state.is-closed {
  background: color-mix(in srgb, var(--ot-emerald) 18%, transparent);
  color: #047857;
}

.psit__state i {
  font-size: 10px;
}

.psit__about {
  flex: 1 1 42%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
}

.psit__code {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.psit__code small {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.psit__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.psit__progress {
  flex: 1 1 26%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.psit__meter {
  height: 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.psit__fill {
  display: block;
  width: var(--p);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
}

.psit__count {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.psit__count.is-ready {
  color: #047857;
}

.psit__go {
  flex: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

html[dir='ltr'] .psit__go {
  transform: rotate(180deg);
}

.pempty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 40px 18px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (max-width: 720px) {
  .psit__btn {
    flex-wrap: wrap;
    padding: 13px 14px;
  }

  .psit__about,
  .psit__progress {
    flex: 1 1 100%;
  }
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
  height: 54px;
  background: linear-gradient(
    90deg,
    var(--ot-surface) 25%,
    color-mix(in srgb, var(--ot-surface-3) 60%, #fff) 37%,
    var(--ot-surface) 63%
  );
  background-size: 400% 100%;
  animation: shimmer 1.5s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 80ms);
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.sempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.sempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.sempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.sempty__text {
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
  .sh__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

/* A table of eight columns cannot be read on a phone, so each student becomes
   a card and every input carries its own label. */
@media (max-width: 860px) {
  /* Three actions plus a state chip are wider than a phone; they take the row
     to themselves and each one gives up width rather than running off it. */
  .sh__actions {
    width: 100%;
  }

  .sh__actions .sbtn {
    flex: 1 1 auto;
    min-width: 0;
  }

  .sheet__head {
    display: none;
  }

  .srow {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px 8px;
    padding: 14px;
  }

  .srow__index {
    grid-column: 1;
  }

  .srow__who {
    grid-column: 2 / -1;
  }

  .srow__part-label {
    display: block;
    margin-bottom: 3px;
    font-size: 0.56rem;
    font-weight: 800;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    color: var(--ot-text-faint);
  }

  .srow__total,
  .srow__do {
    grid-column: span 2;
  }
}

@media (max-width: 560px) {
  .sh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .srow {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .srow__who {
    grid-column: 2 / -1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .srow,
  .stat,
  .skel {
    animation: none;
  }
}
</style>

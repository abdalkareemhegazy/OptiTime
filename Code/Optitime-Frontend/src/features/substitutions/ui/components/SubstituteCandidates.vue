<template>
  <div class="sbc">
    <div v-if="loading && !data" class="sbc__wait" aria-busy="true">
      <span v-for="n in 4" :key="n" class="sbc__block" :style="{ '--i': n }"></span>
    </div>

    <p v-else-if="error && !data" class="sbc__error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ error }}
    </p>

    <template v-else-if="data">
      <!-- The lecture, and its teacher. -->
      <section v-if="sitting" class="sbc__lecture">
        <p class="sbc__when">
          <strong>{{ sayDate(sitting.date) }}</strong>
          <span dir="ltr">{{ sitting.start }}–{{ sitting.end }}</span>
        </p>
        <p class="sbc__course">
          <bdi class="sbc__code">{{ sitting.course?.code }}</bdi>
          {{ localName(sitting.course) }}
        </p>
        <p class="sbc__meta">
          <span
            ><i
              :class="sitting.component === 'lab' ? 'bi bi-pc-display' : 'bi bi-easel2'"
              aria-hidden="true"
            ></i
            >{{ sitting.section || '—' }}</span
          >
          <span v-if="sitting.room"
            ><i class="bi bi-door-open" aria-hidden="true"></i>{{ roomText(sitting.room) }}</span
          >
          <span v-if="sitting.teacher"
            ><i class="bi bi-person-video3" aria-hidden="true"></i
            >{{ localName(sitting.teacher) }}</span
          >
        </p>
      </section>

      <!-- Where it stands, and what may be done about it. -->
      <section
        class="sbc__now"
        :class="`is-${standing ? standing.state : 'none'}`"
        aria-live="polite"
      >
        <p class="sbc__now-text">
          <i :class="NOW_ICONS[standing ? standing.state : 'none']" aria-hidden="true"></i>
          <span>{{ nowText }}</span>
        </p>
        <p v-if="standing?.apology && !standing?.leave" class="sbc__leave">
          <i class="bi bi-person-dash" aria-hidden="true"></i>{{ t(`${KEY}.apologyLine`) }}
        </p>
        <p v-if="standing?.leave" class="sbc__leave">
          <i class="bi bi-luggage" aria-hidden="true"></i>{{ leaveLine(standing.leave, t, locale) }}
        </p>
        <p v-if="locked" class="sbc__locked">
          <i class="bi bi-lock" aria-hidden="true"></i>{{ t(`${KEY}.panel.locked.${locked}`) }}
        </p>
        <div v-else-if="manage" class="sbc__now-actions">
          <button
            v-if="standing?.can?.confirm"
            type="button"
            class="sbc__btn is-primary"
            :disabled="Boolean(busy)"
            @click="$emit('confirm')"
          >
            <i
              :class="busy === 'confirm' ? 'bi bi-hourglass-split' : 'bi bi-check2-circle'"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.panel.confirm`) }}
          </button>
          <template v-if="standing?.can?.withdraw">
            <input
              v-if="showNote"
              v-model="note"
              class="sbc__note"
              type="text"
              maxlength="500"
              :placeholder="t(`${KEY}.panel.withdrawNote`)"
              :aria-label="t(`${KEY}.panel.withdrawNote`)"
            />
            <button type="button" class="sbc__btn" :disabled="Boolean(busy)" @click="takeBack">
              <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              {{ t(`${KEY}.panel.${showNote ? 'withdrawSend' : 'withdraw'}`) }}
            </button>
          </template>
          <button
            v-if="!standing"
            type="button"
            class="sbc__btn"
            :disabled="Boolean(busy)"
            @click="$emit('mark-needed')"
          >
            <i class="bi bi-flag" aria-hidden="true"></i>
            {{ t(`${KEY}.panel.markNeeded`) }}
          </button>
          <RouterLink
            v-if="sitting"
            class="sbc__link"
            :to="{ name: 'term-sessions', query: { date: sitting.date, sitting: sitting.id } }"
          >
            <i class="bi bi-x-octagon" aria-hidden="true"></i>{{ t(`${KEY}.panel.callOff`) }}
          </RouterLink>
        </div>
      </section>

      <!-- What stood in the way of the last proposal. -->
      <ul v-if="problems.length" class="sbc__problems" role="alert">
        <li v-for="(problem, index) in problems" :key="index">
          <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
          {{ itemText(problem, 'problems', t, te, locale) }}
        </li>
      </ul>

      <!-- Who could stand in, best first. -->
      <section class="sbc__list" :aria-label="t(`${KEY}.panel.candidates`)">
        <header class="sbc__list-head">
          <h3>{{ t(`${KEY}.panel.candidates`) }}</h3>
          <p>
            <span>{{ t(`${KEY}.panel.count`, { n: number(data.total) }) }}</span>
            <template v-for="key in LEFT_OUT" :key="key">
              <span v-if="data.left_out?.[key]" class="sbc__out">{{
                t(`${KEY}.panel.leftOut.${key}`, { n: number(data.left_out[key]) })
              }}</span>
            </template>
          </p>
        </header>

        <p v-if="!data.candidates?.length" class="sbc__empty">
          <i class="bi bi-person-x" aria-hidden="true"></i>{{ t(`${KEY}.panel.noCandidates`) }}
        </p>
        <ol v-else class="sbc__cands">
          <li
            v-for="(candidate, index) in data.candidates"
            :key="candidate.instructor.id"
            class="cand"
            :class="{
              'is-best': candidate.best,
              'is-chosen': standing?.substitute?.id === candidate.instructor.id,
            }"
            :style="{ '--i': index }"
          >
            <span class="cand__ring" :class="`is-${band(candidate.score)}`" aria-hidden="true">
              <svg viewBox="0 0 36 36">
                <circle class="cand__track" cx="18" cy="18" r="15.5" />
                <circle
                  class="cand__arc"
                  cx="18"
                  cy="18"
                  r="15.5"
                  :stroke-dasharray="`${(candidate.score / 100) * 97.4} 97.4`"
                />
              </svg>
              <b>{{ candidate.score }}</b>
            </span>
            <div class="cand__body">
              <p class="cand__name">
                {{ localName(candidate.instructor) }}
                <span v-if="candidate.best" class="cand__best"
                  ><i class="bi bi-star-fill" aria-hidden="true"></i
                  >{{ t(`${KEY}.panel.best`) }}</span
                >
                <span
                  v-if="standing?.substitute?.id === candidate.instructor.id"
                  class="cand__chosen"
                  >{{ t(`${KEY}.panel.chosen`) }}</span
                >
              </p>
              <p class="cand__score">{{ t(`${KEY}.panel.score`, { score: candidate.score }) }}</p>
              <ul class="cand__chips">
                <li v-for="(reason, r) in candidate.reasons" :key="`r${r}`" class="is-good">
                  {{ itemText(reason, 'reasons', t, te, locale) }}
                </li>
                <li v-for="(warning, w) in candidate.warnings" :key="`w${w}`" class="is-warn">
                  <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                  {{ itemText(warning, 'warnings', t, te, locale) }}
                </li>
              </ul>
            </div>
            <div v-if="manage && !locked" class="cand__actions">
              <button
                type="button"
                class="sbc__btn is-small"
                :disabled="Boolean(busy) || standing?.substitute?.id === candidate.instructor.id"
                @click="$emit('propose', candidate.instructor.id)"
              >
                <i
                  :class="
                    busy === `${candidate.instructor.id}:propose`
                      ? 'bi bi-hourglass-split'
                      : 'bi bi-person-plus'
                  "
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.panel.propose`) }}
              </button>
              <button
                type="button"
                class="sbc__btn is-small is-primary"
                :disabled="Boolean(busy)"
                @click="$emit('confirm-now', candidate.instructor.id)"
              >
                <i
                  :class="
                    busy === `${candidate.instructor.id}:confirm`
                      ? 'bi bi-hourglass-split'
                      : 'bi bi-check2-circle'
                  "
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.panel.confirmNow`) }}
              </button>
            </div>
          </li>
        </ol>
      </section>
    </template>
  </div>
</template>

<script setup>
/**
 * One lecture's substitute (Phase 6, step 9, part 3): the lecture and its
 * teacher, where its substitute stands (none yet, proposed, confirmed) and
 * what may be done about it, why the last proposal was refused, and the
 * teachers who could stand in, best first, each with their score out of 100,
 * the reasons behind it and what to watch for.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { itemText, KEY, leaveLine } from '@/features/substitutions/lib/substitutes'
import { number, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const NOW_ICONS = {
  none: 'bi bi-person-video3',
  needed: 'bi bi-person-exclamation',
  proposed: 'bi bi-person-plus',
  confirmed: 'bi bi-person-check-fill',
}

const LEFT_OUT = ['busy', 'on_leave', 'unavailable']

const props = defineProps({
  /** The candidates answer: { sitting, candidates, left_out, total, substitution, locked }. */
  data: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  busy: { type: String, default: '' },
  problems: { type: Array, default: () => [] },
  manage: { type: Boolean, default: false },
})

const emit = defineEmits(['propose', 'confirm-now', 'confirm', 'withdraw', 'mark-needed'])

const { t, te, locale } = useI18n()

const sitting = computed(() => props.data?.sitting ?? props.data?.substitution?.sitting ?? null)
const standing = computed(() => props.data?.substitution ?? null)
const locked = computed(() => props.data?.locked ?? null)

const nowText = computed(() => {
  const sub = standing.value
  const name = localName(sub?.substitute)
  if (!sub) return t(`${KEY}.panel.now.none`)
  return t(`${KEY}.panel.now.${sub.state}`, { name })
})

/** A note asked for before a substitute is taken back. */
const showNote = ref(false)
const note = ref('')
watch(
  () => props.data?.substitution?.id,
  () => {
    showNote.value = false
    note.value = ''
  },
)

function takeBack() {
  if (!showNote.value) {
    showNote.value = true
    return
  }
  emit('withdraw', note.value)
}

function band(score) {
  if (score >= 70) return 'high'
  if (score >= 45) return 'mid'
  return 'low'
}

function roomText(room) {
  return room?.code || localName(room)
}
</script>

<style scoped>
.sbc {
  display: grid;
  gap: 14px;
}

.sbc__wait {
  display: grid;
  gap: 10px;
}

.sbc__block {
  height: 72px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(90deg, var(--ot-surface-3), var(--ot-surface-2), var(--ot-surface-3));
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 80ms);
}

.sbc__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  font-size: var(--ot-t-sm);
  color: #be123c;
}

/* ---- The lecture ---- */

.sbc__lecture {
  display: grid;
  gap: 6px;
  padding: 14px 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background:
    radial-gradient(120% 120% at 100% 0%, rgba(16, 185, 129, 0.12), transparent 60%),
    var(--ot-surface);
}

.sbc__when {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 10px;
  margin: 0;
  font-size: var(--ot-t-sm);
}

.sbc__when span {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sbc__course {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 600;
  color: var(--ot-text);
}

.sbc__code {
  margin-inline-end: 6px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #059669 12%, transparent);
  font-size: var(--ot-t-sm);
  color: #047857;
}

.sbc__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.sbc__meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

/* ---- Where it stands ---- */

.sbc__now {
  --tone: #6d5efc;
  display: grid;
  gap: 10px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--tone) 28%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--tone) 7%, var(--ot-surface));
}

.sbc__now.is-needed {
  --tone: #d97706;
}

.sbc__now.is-proposed {
  --tone: #2563eb;
}

.sbc__now.is-confirmed {
  --tone: #059669;
}

.sbc__now-text {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: color-mix(in srgb, var(--tone) 75%, #0f172a);
}

.sbc__now-text i {
  margin-top: 3px;
}

.sbc__leave,
.sbc__locked {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.sbc__now-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.sbc__note {
  flex: 1 1 200px;
  min-width: 0;
  height: 38px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.sbc__note:focus {
  outline: none;
  border-color: var(--ot-brand-400);
  box-shadow: var(--ot-ring);
}

.sbc__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 38px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.sbc__btn:hover:not(:disabled) {
  border-color: var(--ot-brand-300);
  background: var(--ot-brand-50);
}

.sbc__btn:active:not(:disabled) {
  transform: scale(0.97);
}

.sbc__btn:disabled {
  opacity: 0.55;
  cursor: progress;
}

.sbc__btn:focus-visible,
.sbc__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sbc__btn.is-primary {
  border-color: transparent;
  background: linear-gradient(135deg, #10b981, #059669);
  color: #fff;
  box-shadow: 0 8px 18px -12px rgba(5, 150, 105, 0.9);
}

.sbc__btn.is-primary:hover:not(:disabled) {
  background: linear-gradient(135deg, #34d399, #059669);
}

.sbc__btn.is-small {
  min-height: 32px;
  padding: 0 11px;
  font-size: var(--ot-t-xs);
}

.sbc__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-inline-start: auto;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
  text-decoration: none;
}

.sbc__link:hover {
  text-decoration: underline;
}

.sbc__problems {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  list-style: none;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #be123c;
}

.sbc__problems li {
  display: flex;
  align-items: center;
  gap: 7px;
}

/* ---- Who could stand in ---- */

.sbc__list {
  display: grid;
  gap: 10px;
}

.sbc__list-head h3 {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.sbc__list-head p {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.sbc__out {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.sbc__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.sbc__cands {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cand {
  display: grid;
  grid-template-columns: 48px minmax(0, 1fr);
  align-items: start;
  gap: 4px 12px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  animation: ot-settle 360ms var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 10) * 40ms);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.cand:hover {
  border-color: color-mix(in srgb, #059669 30%, transparent);
  box-shadow: 0 10px 22px -18px rgba(15, 23, 42, 0.5);
}

.cand.is-best {
  background: linear-gradient(135deg, rgba(16, 185, 129, 0.06), transparent 60%), var(--ot-surface);
}

.cand.is-chosen {
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}

.cand__ring {
  position: relative;
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  --arc: #94a3b8;
}

.cand__ring.is-high {
  --arc: #10b981;
}

.cand__ring.is-mid {
  --arc: #f59e0b;
}

.cand__ring svg {
  position: absolute;
  inset: 0;
  transform: rotate(-90deg);
}

html[dir='rtl'] .cand__ring svg {
  transform: rotate(-90deg) scaleY(-1);
}

.cand__track,
.cand__arc {
  fill: none;
  stroke-width: 3.2;
}

.cand__track {
  stroke: var(--ot-surface-3);
}

.cand__arc {
  stroke: var(--arc);
  stroke-linecap: round;
  transition: stroke-dasharray 600ms var(--ot-ease-out);
}

.cand__ring b {
  position: relative;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.cand__body {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.cand__name {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.cand__best,
.cand__chosen {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.cand__best {
  background: #fef3c7;
  color: #b45309;
}

.cand__chosen {
  background: #dbeafe;
  color: #1d4ed8;
}

.cand__score {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.cand__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  margin: 2px 0 0;
  padding: 0;
  list-style: none;
}

.cand__chips li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.cand__chips .is-good {
  background: #ecfdf5;
  color: #047857;
}

.cand__chips .is-warn {
  background: #fffbeb;
  color: #b45309;
}

.cand__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  grid-column: 2;
  margin-top: 6px;
}

@media (prefers-reduced-motion: reduce) {
  .sbc__block,
  .cand {
    animation: none;
  }

  .cand__arc {
    transition: none;
  }
}
</style>

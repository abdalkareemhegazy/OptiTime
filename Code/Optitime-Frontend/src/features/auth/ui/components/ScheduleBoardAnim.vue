<template>
  <figure
    class="board"
    :class="`is-${phase}`"
    role="img"
    :aria-label="t('pages.login.scene.title')"
    @pointerleave="over = null"
  >
    <header class="board__bar">
      <span class="board__title">
        <i class="bi bi-calendar3"></i>
        {{ t('pages.login.scene.title') }}
      </span>
      <span class="ot-badge" :class="STATUS[phase].look">
        {{ t(`pages.login.scene.${STATUS[phase].key}`) }}
      </span>
    </header>

    <div class="board__week">
      <div class="board__days">
        <span v-for="(day, index) in days" :key="day" :class="{ 'is-over': over?.day === index }">
          {{ day }}
        </span>
      </div>

      <div class="board__hours" dir="ltr">
        <span
          v-for="(hour, index) in HOURS"
          :key="hour"
          :class="{ 'is-over': over?.hour === index }"
        >
          {{ hour }}
        </span>
      </div>

      <div class="board__canvas">
        <span v-for="cell in DAYS * HOURS.length" :key="cell" class="board__slot"></span>

        <span
          v-for="(session, index) in SESSIONS"
          :key="session.code"
          class="ses"
          :class="{
            'is-placed': index < placed,
            'is-astray': session.astray && (phase === 'place' || phase === 'conflict'),
            'is-clashing': phase === 'conflict' && (session.astray || session.clashes),
            'is-under': phase === 'conflict' && session.clashes,
            'is-settled': phase === 'resolve' && session.astray,
            'is-over': over === session,
          }"
          :style="{
            '--c': session.day,
            '--r': session.hour,
            '--span': session.span,
            '--tint': `var(--ot-${session.tint})`,
          }"
          @pointerenter="over = session"
        >
          <b dir="ltr">{{ session.code }}</b>
        </span>

        <span class="board__sweep"></span>
      </div>
    </div>

    <footer class="board__foot">
      <span>
        <strong>{{ placed }}</strong> / {{ SESSIONS.length }} {{ t('pages.login.scene.placed') }}
      </span>
      <span class="board__ok">
        <i class="bi bi-check-circle-fill"></i>
        {{ t('pages.login.scene.noConflicts') }}
      </span>
    </footer>
  </figure>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { lessMotion } from '@/lib/motion/lessMotion'

/**
 * A week being timetabled: the lectures fall into their places, one lands on
 * another, the solver moves it, and the week stands. Over and over, as long as
 * somebody looks at it. The one under the pointer lifts, and shows its day and
 * its hour.
 */
const { t, tm, rt } = useI18n()

const DAYS = 5
const HOURS = ['8:30', '10:00', '11:30', '13:00', '14:30', '16:00']

/** Where each lecture ends up. `astray` first lands two rows lower, on the one that `clashes`. */
const SESSIONS = [
  { code: 'CS101', day: 0, hour: 0, span: 2, tint: 'brand-500' },
  { code: 'CS204', day: 0, hour: 3, span: 1, tint: 'cyan' },
  { code: 'LAB 3', day: 0, hour: 4, span: 2, tint: 'violet' },
  { code: 'CS110', day: 1, hour: 0, span: 1, tint: 'cyan' },
  { code: 'CS118', day: 1, hour: 2, span: 2, tint: 'brand-500' },
  { code: 'MTH 2', day: 1, hour: 5, span: 1, tint: 'pink' },
  { code: 'CS106', day: 2, hour: 0, span: 1, tint: 'violet' },
  { code: 'LAB 1', day: 2, hour: 2, span: 1, tint: 'emerald' },
  { code: 'CS121', day: 2, hour: 4, span: 2, tint: 'brand-500' },
  { code: 'CS113', day: 3, hour: 1, span: 1, tint: 'seal', astray: true },
  { code: 'CS117', day: 3, hour: 3, span: 2, tint: 'cyan', clashes: true },
  { code: 'LAB 5', day: 4, hour: 0, span: 2, tint: 'emerald' },
  { code: 'CS122', day: 4, hour: 3, span: 1, tint: 'brand-500' },
  { code: 'CS115', day: 4, hour: 5, span: 1, tint: 'violet' },
]

const STATUS = {
  scan: { key: 'scanning', look: 'is-brand' },
  place: { key: 'placing', look: 'is-brand' },
  conflict: { key: 'conflict', look: 'is-danger' },
  resolve: { key: 'resolving', look: 'is-warning' },
  done: { key: 'solved', look: 'is-success' },
}

const phase = ref('scan')
const placed = ref(0)
const over = shallowRef(null)
const days = computed(() => tm('pages.login.scene.days').map((day) => rt(day)))

let timer = null

const wait = (ms) =>
  new Promise((resolve) => {
    timer = window.setTimeout(resolve, ms)
  })

/** One week made. Leaving the page drops the timer, and the week stops where it is. */
async function makeWeek() {
  placed.value = 0
  phase.value = 'scan'
  await wait(700)
  phase.value = 'place'
  while (placed.value < SESSIONS.length) {
    placed.value += 1
    await wait(115)
  }
  await wait(350)
  phase.value = 'conflict'
  await wait(1300)
  phase.value = 'resolve'
  await wait(950)
  phase.value = 'done'
  await wait(6500)
  makeWeek()
}

onMounted(() => {
  if (lessMotion()) {
    placed.value = SESSIONS.length
    phase.value = 'done'
    return
  }
  makeWeek()
})

onBeforeUnmount(() => window.clearTimeout(timer))
</script>

<style scoped>
.board {
  --row: clamp(24px, 4.6vh, 46px);
  --gap: 6px;

  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
  margin: 0;
  padding: var(--ot-s-5);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-lg);
  animation:
    ot-rise var(--ot-d-stage) var(--ot-ease-out) var(--ot-stagger) both,
    board-float 7s var(--ot-ease-in-out) 1.2s infinite alternate;
}

@keyframes board-float {
  to {
    transform: translateY(calc(var(--ot-s-2) * -1));
  }
}

.board__bar,
.board__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
}

.board__title {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  font-weight: 700;
}

.board__title i {
  color: var(--ot-brand-500);
}

/* ---- The week: the days over the slots, the hours beside them ---- */

.board__week {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  gap: var(--ot-s-2) var(--ot-s-3);
}

.board__days {
  display: grid;
  grid-column: 2;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: var(--gap);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
  text-align: center;
}

.board__hours {
  display: grid;
  grid-auto-rows: var(--row);
  gap: var(--gap);
  font-size: var(--ot-t-2xs);
  line-height: 1.4;
  color: var(--ot-text-faint);
  text-align: end;
  font-variant-numeric: tabular-nums;
}

.board__days span,
.board__hours span {
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.board__days .is-over,
.board__hours .is-over {
  font-weight: 700;
  color: var(--ot-brand-600);
}

.board__canvas {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  grid-auto-rows: var(--row);
  gap: var(--gap);
  overflow: hidden;
}

.board__slot {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface-2);
}

/* ---- A lecture ---- */

.ses {
  position: absolute;
  inset-block-start: calc((var(--row) + var(--gap)) * var(--r));
  inset-inline-start: calc((100% + var(--gap)) / 5 * var(--c));
  display: grid;
  place-items: center;
  inline-size: calc((100% + var(--gap)) / 5 - var(--gap));
  block-size: calc(var(--row) * var(--span) + var(--gap) * (var(--span) - 1));
  border: 1px solid color-mix(in srgb, var(--tint) 38%, transparent);
  border-radius: var(--ot-r-xs);
  background: color-mix(in srgb, var(--tint) 14%, var(--ot-surface));
  opacity: 0;
  transform: translateY(-14px) scale(0.9);
  transition:
    opacity var(--ot-d-base) var(--ot-ease-out),
    transform var(--ot-d-stage) var(--ot-ease-spring),
    scale var(--ot-d-base) var(--ot-ease-spring),
    box-shadow var(--ot-d-base) var(--ot-ease),
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.ses b {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: 1;
  color: color-mix(in srgb, var(--tint) 78%, var(--ot-text));
  white-space: nowrap;
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.ses.is-placed {
  opacity: 1;
  transform: none;
}

.ses.is-placed.is-astray {
  transform: translateY(calc((var(--row) + var(--gap)) * 2));
}

.ses.is-over {
  z-index: 2;
  border-color: var(--tint);
  background: color-mix(in srgb, var(--tint) 24%, var(--ot-surface));
  box-shadow: var(--ot-shadow-md);
  scale: 1.05;
}

.ses.is-clashing {
  border-color: var(--ot-danger);
  background: var(--ot-danger-wash);
  animation: board-clash 440ms var(--ot-ease) 2;
}

.ses.is-clashing b {
  color: var(--ot-danger);
}

/* The one underneath lowers its code, so both can be read. */
.ses.is-under b {
  transform: translateY(calc((var(--row) + var(--gap)) / 2));
}

.ses.is-astray.is-clashing,
.ses.is-settled {
  z-index: 1;
}

.ses.is-settled {
  border-color: var(--ot-success);
  box-shadow: 0 0 0 3px var(--ot-success-wash);
}

@keyframes board-clash {
  25% {
    translate: -3px 0;
  }
  75% {
    translate: 3px 0;
  }
}

/* ---- The solver reading down the week ---- */

.board__sweep {
  position: absolute;
  inset: 0;
  border-block-start: 2px solid var(--ot-brand-400);
  background: linear-gradient(var(--ot-brand-50), transparent var(--ot-s-8));
  opacity: 0;
  mix-blend-mode: multiply;
  pointer-events: none;
}

.is-scan .board__sweep,
.is-place .board__sweep {
  animation: board-sweep 1.5s var(--ot-ease-in-out) infinite;
}

@keyframes board-sweep {
  15%,
  80% {
    opacity: 0.9;
  }
  to {
    transform: translateY(100%);
  }
}

/* ---- What came of it ---- */

.board__foot {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.board__foot strong {
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-brand-700);
  font-variant-numeric: tabular-nums;
}

.board__ok {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  font-weight: 600;
  color: var(--ot-success);
  opacity: 0;
  transform: translateY(4px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-out);
}

.is-done .board__ok {
  opacity: 1;
  transform: none;
}

@media (prefers-reduced-motion: reduce) {
  .board,
  .ses.is-clashing,
  .board__sweep {
    animation: none;
  }
}
</style>

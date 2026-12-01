<template>
  <figure class="board" :class="`board--${phase}`" :aria-label="t('pages.login.scene.title')">
    <header class="board__bar">
      <span class="board__title">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        {{ t('pages.login.scene.title') }}
      </span>

      <span class="board__status" :class="`board__status--${statusTone}`">
        <span class="board__status-dot"></span>
        {{ statusText }}
      </span>
    </header>

    <div class="board__days">
      <span v-for="(day, index) in days" :key="index" class="board__day">{{ day }}</span>
    </div>

    <div class="board__canvas">
      <div class="board__slots">
        <span v-for="cell in CELL_COUNT" :key="cell" class="board__slot"></span>
      </div>

      <div
        v-for="session in SESSIONS"
        :key="session.id"
        class="ses"
        :class="{
          'is-placed': session.order <= placed,
          'is-conflicted': isConflicted(session),
          'is-displaced': isDisplaced(session),
          'is-resolved': phase === 'resolve' && session.id === MOVER_ID,
        }"
        :style="{
          '--c': session.col,
          '--r': session.row,
          '--span': session.span,
          '--tint': session.tint,
          '--drop': `${session.order * 26}ms`,
        }"
      >
        <span class="ses__body">
          <span class="ses__code">{{ session.code }}</span>
        </span>
      </div>

      <span class="board__sweep"></span>
    </div>

    <footer class="board__foot">
      <span class="metric">
        <strong class="metric__value">{{ placed }}</strong>
        <span class="metric__label"
          >/ {{ SESSIONS.length }} {{ t('pages.login.scene.placed') }}</span
        >
      </span>

      <span class="metric metric--ok" :class="{ 'is-live': phase === 'done' }">
        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
        {{ t('pages.login.scene.noConflicts') }}
      </span>
    </footer>
  </figure>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const { t, tm } = useI18n()

const COLS = 5
const ROWS = 6
const CELL_COUNT = COLS * ROWS

/** The block that lands on a taken slot and then relocates. */
const MOVER_ID = 10
/** The block it collides with while displaced. */
const BLOCKED_ID = 11

/**
 * `row` is the final, solved position. `displace` shifts the block by N rows
 * while the solver still has it in the wrong slot, so the move back is a pure
 * transform animation rather than a layout change.
 */
const SESSIONS = [
  { id: 1, order: 1, code: 'CS101', col: 0, row: 0, span: 2, tint: 'var(--ot-brand-500)' },
  { id: 2, order: 2, code: 'CS204', col: 0, row: 3, span: 1, tint: 'var(--ot-cyan)' },
  { id: 3, order: 3, code: 'LAB 3', col: 0, row: 4, span: 2, tint: 'var(--ot-violet)' },
  { id: 4, order: 4, code: 'CS110', col: 1, row: 0, span: 1, tint: 'var(--ot-cyan)' },
  { id: 5, order: 5, code: 'CS118', col: 1, row: 2, span: 2, tint: 'var(--ot-brand-500)' },
  { id: 6, order: 6, code: 'MTH 2', col: 1, row: 5, span: 1, tint: 'var(--ot-pink)' },
  { id: 7, order: 7, code: 'CS106', col: 2, row: 0, span: 1, tint: 'var(--ot-violet)' },
  { id: 8, order: 8, code: 'LAB 1', col: 2, row: 2, span: 1, tint: 'var(--ot-emerald)' },
  { id: 9, order: 9, code: 'CS121', col: 2, row: 4, span: 2, tint: 'var(--ot-brand-500)' },
  {
    id: 10,
    order: 10,
    code: 'CS113',
    col: 3,
    row: 1,
    span: 1,
    tint: 'var(--ot-pink)',
    displace: 2,
  },
  { id: 11, order: 11, code: 'CS117', col: 3, row: 3, span: 2, tint: 'var(--ot-cyan)' },
  { id: 12, order: 12, code: 'LAB 5', col: 4, row: 0, span: 2, tint: 'var(--ot-emerald)' },
  { id: 13, order: 13, code: 'CS122', col: 4, row: 3, span: 1, tint: 'var(--ot-brand-500)' },
  { id: 14, order: 14, code: 'CS115', col: 4, row: 5, span: 1, tint: 'var(--ot-violet)' },
]

const phase = ref('idle')
const placed = ref(0)

const days = computed(() => {
  const list = tm('pages.login.scene.days')
  return Array.isArray(list) && list.length === COLS ? list : ['SUN', 'MON', 'TUE', 'WED', 'THU']
})

const statusText = computed(() => {
  if (phase.value === 'conflict') return t('pages.login.scene.conflict')
  if (phase.value === 'resolve') return t('pages.login.scene.resolving')
  if (phase.value === 'done') return t('pages.login.scene.solved')
  if (phase.value === 'place') return t('pages.login.scene.placing')
  return t('pages.login.scene.scanning')
})

const statusTone = computed(() => {
  if (phase.value === 'conflict') return 'warn'
  if (phase.value === 'done') return 'ok'
  return 'busy'
})

function isConflicted(session) {
  return phase.value === 'conflict' && (session.id === MOVER_ID || session.id === BLOCKED_ID)
}

function isDisplaced(session) {
  if (!session.displace) return false
  return session.order <= placed.value && (phase.value === 'place' || phase.value === 'conflict')
}

/* ---- Choreography ------------------------------------------------------ */

let timers = []
let placeTimer = null

function clearAll() {
  timers.forEach((id) => window.clearTimeout(id))
  timers = []
  if (placeTimer) {
    window.clearInterval(placeTimer)
    placeTimer = null
  }
}

function after(ms, fn) {
  timers.push(window.setTimeout(fn, ms))
}

function runCycle() {
  clearAll()
  placed.value = 0
  phase.value = 'idle'

  after(220, () => {
    phase.value = 'scan'
  })

  after(760, () => {
    phase.value = 'place'
    placeTimer = window.setInterval(() => {
      if (placed.value >= SESSIONS.length) {
        window.clearInterval(placeTimer)
        placeTimer = null
        return
      }
      placed.value += 1
    }, 105)
  })

  const placingEnds = 760 + SESSIONS.length * 105 + 200
  after(placingEnds, () => {
    phase.value = 'conflict'
  })
  after(placingEnds + 1150, () => {
    phase.value = 'resolve'
  })
  after(placingEnds + 2050, () => {
    phase.value = 'done'
  })
  after(placingEnds + 7500, runCycle)
}

onMounted(() => {
  const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  if (reduced) {
    placed.value = SESSIONS.length
    phase.value = 'done'
    return
  }
  runCycle()
})

onBeforeUnmount(clearAll)
</script>

<style scoped>
.board {
  --row-h: clamp(26px, 3.4vh, 38px);
  --gap: 5px;

  display: flex;
  flex-direction: column;
  gap: var(--ot-s-3);
  margin: 0;
  padding: clamp(14px, 1.6vw, 20px);
  border-radius: var(--ot-r-lg);
  background: var(--ot-glass-strong);
  border: 1px solid var(--ot-border);
  backdrop-filter: blur(20px) saturate(150%);
  -webkit-backdrop-filter: blur(20px) saturate(150%);
  box-shadow: var(--ot-shadow-lg);
  transform: translate3d(calc(var(--auth-px, 0) * 6px), calc(var(--auth-py, 0) * 6px), 0);
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
  animation: board-in 900ms var(--ot-ease-out) both 260ms;
}

@keyframes board-in {
  0% {
    opacity: 0;
    transform: translateY(24px) scale(0.97);
  }
  100% {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

/* ---- Bar ---------------------------------------------------------------- */

.board__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
}

.board__title {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.board__title i {
  color: var(--ot-brand-500);
}

.board__status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  white-space: nowrap;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.board__status--busy {
  background: rgba(109, 94, 252, 0.1);
  color: var(--ot-brand-600);
}

.board__status--warn {
  background: rgba(251, 191, 36, 0.16);
  color: #b45309;
}

.board__status--ok {
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
}

.board__status-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
  animation: blink 1.4s var(--ot-ease) infinite;
}

.board__status--ok .board__status-dot {
  animation: none;
}

@keyframes blink {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.25;
  }
}

/* ---- Day header ---------------------------------------------------------- */

.board__days {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: var(--gap);
}

.board__day {
  text-align: center;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.1em;
  color: var(--ot-text-faint);
}

/* ---- Canvas -------------------------------------------------------------- */

.board__canvas {
  position: relative;
  height: calc(var(--row-h) * 6 + var(--gap) * 5);
  overflow: hidden;
  border-radius: var(--ot-r-sm);
}

.board__slots {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  grid-template-rows: repeat(6, 1fr);
  gap: var(--gap);
  height: 100%;
}

.board__slot {
  border-radius: 7px;
  background: var(--ot-surface-3);
  border: 1px solid var(--ot-border-soft);
}

/* ---- Session blocks ------------------------------------------------------- */

.ses {
  position: absolute;
  inset-inline-start: calc((100% + var(--gap)) / 5 * var(--c));
  top: calc((var(--row-h) + var(--gap)) * var(--r));
  width: calc((100% + var(--gap)) / 5 - var(--gap));
  height: calc(var(--row-h) * var(--span) + var(--gap) * (var(--span) - 1));
  opacity: 0;
  transform: translateY(-14px) scale(0.86);
  transition:
    opacity 380ms var(--ot-ease-out),
    transform 620ms var(--ot-ease-spring);
}

.ses.is-placed {
  opacity: 1;
  transform: translateY(0) scale(1);
  transition-delay: var(--drop), var(--drop);
}

/* Wrong slot: pushed down by `displace` rows until the solver moves it. */
.ses.is-displaced.is-placed {
  transform: translateY(calc((var(--row-h) + var(--gap)) * 2)) scale(1);
}

.ses__body {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  border-radius: 7px;
  background: color-mix(in srgb, var(--tint) 15%, #ffffff);
  border: 1px solid color-mix(in srgb, var(--tint) 42%, transparent);
  box-shadow:
    0 1px 2px rgba(30, 33, 92, 0.06),
    0 6px 14px color-mix(in srgb, var(--tint) 18%, transparent);
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.ses__code {
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.02em;
  color: color-mix(in srgb, var(--tint) 72%, #10122a);
  white-space: nowrap;
}

/* Conflict flash */
.ses.is-conflicted {
  z-index: 3;
}

.ses.is-conflicted .ses__body {
  background: rgba(251, 113, 133, 0.2);
  border-color: var(--ot-danger);
  box-shadow:
    0 0 0 3px rgba(251, 113, 133, 0.18),
    0 8px 20px rgba(251, 113, 133, 0.28);
  animation: conflict-shake 460ms var(--ot-ease) 2;
}

.ses.is-conflicted .ses__code {
  color: #b91c1c;
}

@keyframes conflict-shake {
  0%,
  100% {
    translate: 0 0;
  }
  25% {
    translate: -3px 0;
  }
  75% {
    translate: 3px 0;
  }
}

/* Resolved highlight on the block that just moved */
.ses.is-resolved {
  z-index: 3;
}

.ses.is-resolved .ses__body {
  animation: resolved-pop 720ms var(--ot-ease-out);
}

@keyframes resolved-pop {
  0% {
    box-shadow: 0 0 0 0 rgba(52, 211, 153, 0.5);
  }
  40% {
    box-shadow: 0 0 0 7px rgba(52, 211, 153, 0);
  }
  100% {
    box-shadow:
      0 1px 2px rgba(30, 33, 92, 0.06),
      0 6px 14px color-mix(in srgb, var(--tint) 18%, transparent);
  }
}

/* ---- Solver sweep ---------------------------------------------------------- */

.board__sweep {
  position: absolute;
  inset-inline: 0;
  top: 0;
  height: 2px;
  border-radius: 2px;
  background: linear-gradient(
    90deg,
    transparent,
    var(--ot-brand-400) 25%,
    var(--ot-cyan) 55%,
    transparent
  );
  box-shadow: 0 0 12px rgba(109, 94, 252, 0.55);
  opacity: 0;
  z-index: 4;
}

.board--scan .board__sweep,
.board--place .board__sweep {
  animation: sweep 1.5s var(--ot-ease) infinite;
}

@keyframes sweep {
  0% {
    opacity: 0;
    transform: translateY(0);
  }
  12% {
    opacity: 1;
  }
  80% {
    opacity: 1;
  }
  100% {
    opacity: 0;
    transform: translateY(calc(var(--row-h) * 6 + var(--gap) * 5));
  }
}

/* ---- Footer metrics --------------------------------------------------------- */

.board__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
}

.metric {
  display: inline-flex;
  align-items: baseline;
  gap: 5px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.metric__value {
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-brand-600);
  font-variant-numeric: tabular-nums;
}

.metric--ok {
  align-items: center;
  gap: 6px;
  font-weight: 700;
  color: var(--ot-text-faint);
  opacity: 0.5;
  transition:
    color var(--ot-d-base) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.metric--ok.is-live {
  color: #047857;
  opacity: 1;
}

.metric--ok i {
  font-size: 12px;
}

@media (prefers-reduced-motion: reduce) {
  .board,
  .ses,
  .ses__body,
  .board__status-dot,
  .board__sweep {
    animation: none !important;
    transition: none !important;
  }
}
</style>

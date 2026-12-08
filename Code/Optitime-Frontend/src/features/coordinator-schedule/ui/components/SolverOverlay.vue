<template>
  <div class="so" role="status" aria-live="polite">
    <span class="so__beam" aria-hidden="true"></span>

    <div class="so__panel">
      <div class="so__grid" :style="{ '--cols': columns }" aria-hidden="true">
        <span
          v-for="(tile, index) in tiles"
          :key="index"
          class="so__tile"
          :class="`is-${tile.state}`"
          :style="{ '--h': tile.hue }"
        ></span>
      </div>

      <div class="so__head">
        <span class="so__algo">
          <i
            :class="algorithm === 'backtracking' ? 'bi bi-signpost-split' : 'bi bi-diagram-3'"
            aria-hidden="true"
          ></i>
          {{ algorithmLabel }}
        </span>
        <span class="so__status">
          <span class="so__status-dot" aria-hidden="true"></span>
          {{ statusLabel }}
        </span>
      </div>

      <h3 class="so__title">{{ t('pages.coordinatorWeeklySchedule.generation.title') }}</h3>

      <transition name="so-fade">
        <p v-if="status === 'queued'" class="so__queue">
          <i class="bi bi-hourglass-top" aria-hidden="true"></i>
          {{
            queuePosition > 1
              ? t('pages.coordinatorWeeklySchedule.generation.queuePosition', { n: queuePosition })
              : t('pages.coordinatorWeeklySchedule.generation.queuedHint')
          }}
        </p>
      </transition>

      <div class="so__numbers">
        <span class="so__pct">{{ Math.round(shown) }}<small>%</small></span>
        <span class="so__elapsed">
          <small>{{ t('pages.coordinatorWeeklySchedule.generation.elapsed') }}</small>
          <b>{{ elapsedLabel }}</b>
        </span>
      </div>

      <div class="so__bar" aria-hidden="true">
        <span class="so__fill" :style="{ width: `${Math.max(3, shown)}%` }"></span>
      </div>

      <p class="so__hint">{{ t('pages.coordinatorWeeklySchedule.generation.hint') }}</p>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  algorithm: { type: String, default: 'genetic' },
  status: { type: String, default: 'queued' },
  progress: { type: Number, default: 0 },
  startedAt: { type: Number, default: () => Date.now() },
  /** 1 = next up; larger means other jobs are ahead of this one. */
  queuePosition: { type: Number, default: 0 },
  cols: { type: Number, default: 5 },
  rows: { type: Number, default: 8 },
})

const { t } = useI18n()

const algorithmLabel = computed(() =>
  t(
    props.algorithm === 'backtracking'
      ? 'pages.coordinatorWeeklySchedule.algorithms.backtracking'
      : 'pages.coordinatorWeeklySchedule.algorithms.genetic',
  ),
)

const statusLabel = computed(() => {
  const key = `pages.coordinatorWeeklySchedule.generation.status.${props.status}`
  const known = ['queued', 'running', 'processing', 'completed']
  return t(
    known.includes(props.status)
      ? key
      : 'pages.coordinatorWeeklySchedule.generation.status.running',
  )
})

/* ---- Progress eases toward the real value; it is never invented ---------------- */

const shown = ref(0)
const now = ref(Date.now())

const elapsedLabel = computed(() => {
  const seconds = Math.max(0, Math.floor((now.value - props.startedAt) / 1000))
  return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`
})

/* ---- Mini solver: a small grid that behaves like the chosen algorithm ----------- */

const HUES = [248, 272, 296, 326, 16, 34, 160, 192, 210]
// Mirrors the real board's shape (days × slots), capped so the panel stays compact.
const columns = Math.max(1, props.cols)
const rowsShown = Math.max(3, Math.min(props.rows, Math.floor(96 / columns)))
const total = columns * rowsShown
const tiles = ref(Array.from({ length: total }, () => ({ state: 'empty', hue: 248 })))
let cursor = 0

function randomHue() {
  return HUES[Math.floor(Math.random() * HUES.length)]
}

function placedCount() {
  return tiles.value.filter((tile) => tile.state === 'placed').length
}

// Keeps a little visible activity even while the job reports 0%.
function target() {
  return Math.round(total * Math.max(0.12, Math.min(1, shown.value / 100)))
}

function stepGenetic() {
  const next = tiles.value.map((tile) => ({
    ...tile,
    state: tile.state === 'probe' ? 'placed' : tile.state,
  }))
  const goal = target()
  let placed = next.filter((tile) => tile.state === 'placed').length
  // Mutation: a few placed genes are re-rolled each generation.
  for (let index = 0; index < Math.ceil(total * 0.08); index += 1) {
    const pick = Math.floor(Math.random() * total)
    if (next[pick].state === 'placed') next[pick] = { state: 'probe', hue: randomHue() }
  }
  // Selection pushes the population toward the current progress. Random picks
  // are capped so a tick always finishes.
  for (let tries = 0; placed < goal && tries < total * 8; tries += 1) {
    const pick = Math.floor(Math.random() * total)
    if (next[pick].state === 'empty') {
      next[pick] = { state: 'probe', hue: randomHue() }
      placed += 1
    }
  }
  for (let tries = 0; placed > goal + 2 && tries < total * 8; tries += 1) {
    const pick = Math.floor(Math.random() * total)
    if (next[pick].state === 'placed') {
      next[pick] = { state: 'empty', hue: next[pick].hue }
      placed -= 1
    }
  }
  tiles.value = next
}

function stepBacktracking() {
  const next = tiles.value.map((tile) => ({
    ...tile,
    state: tile.state === 'reject' ? 'empty' : tile.state,
  }))
  const goal = target()
  if (placedCount() >= goal + 1 || cursor >= total) {
    // Dead end: step back and try another branch.
    const back = 1 + Math.floor(Math.random() * 2)
    for (let index = 0; index < back && cursor > 0; index += 1) {
      cursor -= 1
      next[cursor] = { state: 'reject', hue: next[cursor].hue }
    }
  } else if (Math.random() < 0.18 && cursor > 0) {
    next[cursor] = { state: 'reject', hue: randomHue() }
  } else {
    next[cursor] = { state: 'placed', hue: randomHue() }
    cursor += 1
    if (cursor < total) next[cursor] = { ...next[cursor], state: 'probe' }
  }
  tiles.value = next
}

let timer = 0
let frame = 0

function tick() {
  now.value = Date.now()
  if (props.algorithm === 'backtracking') stepBacktracking()
  else stepGenetic()
}

function ease() {
  const goal = Math.max(0, Math.min(100, props.progress))
  shown.value += (goal - shown.value) * 0.08
  if (Math.abs(goal - shown.value) < 0.05) shown.value = goal
  frame = requestAnimationFrame(ease)
}

watch(
  () => props.algorithm,
  () => {
    cursor = 0
    tiles.value = tiles.value.map((tile) => ({ ...tile, state: 'empty' }))
  },
)

onMounted(() => {
  timer = window.setInterval(tick, 160)
  frame = requestAnimationFrame(ease)
})

onBeforeUnmount(() => {
  window.clearInterval(timer)
  cancelAnimationFrame(frame)
})
</script>

<style scoped>
.so {
  position: absolute;
  inset: 0;
  z-index: 10;
  display: grid;
  place-items: center;
  padding: 24px;
  background: color-mix(in srgb, var(--ot-surface) 62%, transparent);
  backdrop-filter: blur(7px) saturate(140%);
  -webkit-backdrop-filter: blur(7px) saturate(140%);
  overflow: hidden;
  animation: so-in 420ms var(--ot-ease-out) both;
}

@keyframes so-in {
  0% {
    opacity: 0;
  }
  100% {
    opacity: 1;
  }
}

/* A scanning beam sweeps the board behind the panel. */
.so__beam {
  position: absolute;
  inset-block: 0;
  left: 0;
  width: 28%;
  background: linear-gradient(
    90deg,
    transparent,
    color-mix(in srgb, var(--ot-brand-500) 14%, transparent) 45%,
    color-mix(in srgb, var(--ot-cyan) 22%, transparent) 50%,
    color-mix(in srgb, var(--ot-brand-500) 14%, transparent) 55%,
    transparent
  );
  animation: beam 2.8s var(--ot-ease) infinite;
}

@keyframes beam {
  0% {
    transform: translateX(-100%);
  }
  100% {
    transform: translateX(460%);
  }
}

.so__panel {
  position: relative;
  display: grid;
  gap: 12px;
  width: min(440px, 100%);
  padding: 22px;
  border-radius: var(--ot-r-xl);
  background: color-mix(in srgb, var(--ot-surface) 94%, transparent);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  animation: panel-in 620ms var(--ot-ease-spring) both;
}

@keyframes panel-in {
  0% {
    opacity: 0;
    transform: translateY(16px) scale(0.96);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

/* ---- Mini solver grid ----------------------------------------------------------- */

.so__grid {
  display: grid;
  grid-template-columns: repeat(var(--cols), minmax(0, 1fr));
  gap: 4px;
  padding: 10px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border-soft);
}

.so__tile {
  height: 14px;
  border-radius: 4px;
  background: var(--ot-surface-3);
  transition:
    background 260ms var(--ot-ease),
    transform 260ms var(--ot-ease-spring),
    box-shadow 260ms var(--ot-ease);
}

.so__tile.is-placed {
  background: hsl(var(--h) 72% 62%);
}

.so__tile.is-probe {
  background: hsl(var(--h) 85% 72%);
  transform: scale(1.12);
  box-shadow: 0 0 10px hsl(var(--h) 85% 60% / 0.7);
}

.so__tile.is-reject {
  background: #fb7185;
  transform: scale(0.85);
}

/* ---- Readout ---------------------------------------------------------------------- */

.so__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.so__algo {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-brand-700);
}

.so__status {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700);
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.so__status-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-brand-500);
  animation: blink 1.1s var(--ot-ease) infinite;
}

@keyframes blink {
  50% {
    opacity: 0.25;
  }
}

.so__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.so__numbers {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px;
}

.so__pct {
  font-size: 2.6rem;
  font-weight: 800;
  line-height: 1;
  letter-spacing: -0.04em;
  font-variant-numeric: tabular-nums;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet), var(--ot-cyan));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.so__pct small {
  font-size: 1.1rem;
}

.so__elapsed {
  display: grid;
  justify-items: end;
  gap: 2px;
}

.so__elapsed small {
  font-size: 0.64rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.so__elapsed b {
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.so__bar {
  height: 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.so__fill {
  position: relative;
  display: block;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-violet), var(--ot-cyan));
  overflow: hidden;
}

.so__fill::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.55), transparent);
  animation: shimmer 1.4s linear infinite;
}

@keyframes shimmer {
  0% {
    transform: translateX(-100%);
  }
  100% {
    transform: translateX(100%);
  }
}

.so__queue {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: -4px 0 0;
  padding: 8px 11px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.so__queue i {
  animation: flip 2.4s var(--ot-ease) infinite;
}

@keyframes flip {
  0%,
  40% {
    transform: rotate(0);
  }
  50%,
  90% {
    transform: rotate(180deg);
  }
  100% {
    transform: rotate(360deg);
  }
}

.so-fade-enter-active,
.so-fade-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.so-fade-enter-from,
.so-fade-leave-to {
  opacity: 0;
}

.so__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>

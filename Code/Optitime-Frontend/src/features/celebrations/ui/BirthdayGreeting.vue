<template>
  <Teleport to="body">
    <transition name="bd" appear @after-enter="focusCake" @after-leave="restoreFocus">
      <div
        v-if="store.open"
        class="bd"
        :class="{ 'is-still': reduced }"
        @keydown.esc.stop="close"
        @keydown.tab="trapTab"
      >
        <!-- The night sky, its glows and its stars; a click on it closes -->
        <div class="bd__sky" aria-hidden="true" @click="close">
          <span class="bd__glow bd__glow--a"></span>
          <span class="bd__glow bd__glow--b"></span>
          <span class="bd__glow bd__glow--c"></span>
          <span v-for="star in stars" :key="star.id" class="bd__star" :style="star.style"></span>
        </div>

        <div class="bd__balloons" aria-hidden="true">
          <span
            v-for="balloon in balloons"
            :key="balloon.id"
            class="balloon"
            :style="balloon.style"
          >
            <svg class="balloon__svg" viewBox="0 0 60 112">
              <defs>
                <radialGradient :id="`${uid}-b${balloon.id}`" cx="35%" cy="28%" r="72%">
                  <stop offset="0%" :stop-color="balloon.light" />
                  <stop offset="58%" :stop-color="balloon.color" />
                  <stop offset="100%" :stop-color="balloon.dark" />
                </radialGradient>
              </defs>
              <path
                d="M30 3 C13 3 4 17 4 32 C4 50 20 62 28 68 L32 68 C40 62 56 50 56 32 C56 17 47 3 30 3 Z"
                :fill="`url(#${uid}-b${balloon.id})`"
              />
              <path d="M27 68 L33 68 L31.5 73 L28.5 73 Z" :fill="balloon.dark" />
              <ellipse
                cx="19"
                cy="21"
                rx="4.5"
                ry="9"
                fill="#fff"
                opacity="0.38"
                transform="rotate(-22 19 21)"
              />
              <path
                d="M30 73 C25 82 35 90 29 98 C25 104 32 108 30 112"
                fill="none"
                stroke="rgba(255,255,255,0.55)"
                stroke-width="1.2"
              />
            </svg>
          </span>
        </div>

        <div v-if="!reduced" class="bd__confetti" aria-hidden="true">
          <span
            v-for="piece in confetti"
            :key="piece.id"
            class="piece"
            :class="`piece--${piece.shape}`"
            :style="piece.style"
          ></span>
        </div>

        <div class="bd__stage">
          <section
            ref="cardEl"
            class="bd__card"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="`${uid}-title`"
            :aria-describedby="`${uid}-text`"
            :style="tiltStyle"
            @pointerleave="untilt"
            @pointermove="tilt"
          >
            <span class="bd__sheen" aria-hidden="true"></span>
            <button
              type="button"
              class="bd__close"
              :aria-label="t(`${KEY}.close`)"
              :title="t(`${KEY}.close`)"
              @click="close"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>

            <p class="bd__eyebrow">
              <i class="bi bi-stars" aria-hidden="true"></i>
              {{ dayLabel }}
            </p>

            <!-- The cake: its candles go out, and light again -->
            <button
              ref="cakeEl"
              type="button"
              class="cake"
              :class="{ 'is-out': blown }"
              :aria-label="blown ? t(`${KEY}.relight`) : t(`${KEY}.blow`)"
              :aria-pressed="blown ? 'true' : 'false'"
              @click="toggleCandles"
            >
              <svg class="cake__svg" viewBox="0 0 200 180" aria-hidden="true">
                <defs>
                  <linearGradient :id="`${uid}-low`" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#fb7185" />
                    <stop offset="1" stop-color="#e11d48" />
                  </linearGradient>
                  <linearGradient :id="`${uid}-high`" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#c4b5fd" />
                    <stop offset="1" stop-color="#8b5cf6" />
                  </linearGradient>
                  <linearGradient :id="`${uid}-cream`" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#fffdf7" />
                    <stop offset="1" stop-color="#fde68a" />
                  </linearGradient>
                  <radialGradient :id="`${uid}-flame`" cx="50%" cy="68%" r="62%">
                    <stop offset="0" stop-color="#fffbe6" />
                    <stop offset="0.45" stop-color="#fde047" />
                    <stop offset="1" stop-color="#f97316" />
                  </radialGradient>
                  <pattern
                    v-for="stripe in STRIPES"
                    :id="`${uid}-${stripe.id}`"
                    :key="stripe.id"
                    width="6"
                    height="6"
                    patternTransform="rotate(35)"
                    patternUnits="userSpaceOnUse"
                  >
                    <rect width="6" height="6" fill="#fff" />
                    <rect width="3" height="6" :fill="stripe.color" />
                  </pattern>
                </defs>

                <!-- The plate -->
                <ellipse cx="100" cy="168" rx="90" ry="9" fill="rgba(15, 23, 42, 0.16)" />
                <ellipse cx="100" cy="161" rx="86" ry="11" fill="#e2e8f0" />
                <ellipse cx="100" cy="158" rx="78" ry="8" fill="#f8fafc" />

                <!-- The lower tier, its cream and its pearls -->
                <rect x="30" y="104" width="140" height="54" rx="12" :fill="`url(#${uid}-low)`" />
                <path
                  :fill="`url(#${uid}-cream)`"
                  d="M30 112 C30 104 36 100 44 100 L156 100 C164 100 170 104 170 112 L170 118 C166 124 160 124 158 118 C154 130 146 130 144 118 C140 124 134 124 130 118 C126 132 118 132 116 118 C112 124 106 124 102 118 C98 128 90 128 88 118 C84 124 78 124 74 118 C70 130 62 130 60 118 C56 124 50 124 46 118 C42 126 34 126 30 118 Z"
                />
                <circle
                  v-for="x in [46, 64, 82, 100, 118, 136, 154]"
                  :key="`pearl-${x}`"
                  :cx="x"
                  cy="145"
                  r="3.6"
                  fill="#fff"
                  opacity="0.85"
                />

                <!-- The upper tier -->
                <rect x="54" y="66" width="92" height="40" rx="10" :fill="`url(#${uid}-high)`" />
                <path
                  :fill="`url(#${uid}-cream)`"
                  d="M54 74 C54 68 58 64 64 64 L136 64 C142 64 146 68 146 74 L146 78 C142 84 138 84 136 78 C132 88 124 88 122 78 C118 84 112 84 110 78 C106 90 98 90 96 78 C92 84 86 84 84 78 C80 88 72 88 70 78 C66 84 58 84 54 78 Z"
                />
                <rect
                  v-for="sprinkle in SPRINKLES"
                  :key="sprinkle.id"
                  :x="sprinkle.x"
                  :y="sprinkle.y"
                  width="7"
                  height="2.4"
                  rx="1.2"
                  :fill="sprinkle.color"
                  :transform="`rotate(${sprinkle.turn} ${sprinkle.x + 3.5} ${sprinkle.y + 1.2})`"
                />

                <!-- The candles, their flames and, once blown, their smoke -->
                <g
                  v-for="(candle, index) in CANDLES"
                  :key="candle.x"
                  class="candle"
                  :style="{ '--n': index }"
                  :transform="`translate(${candle.x} 0)`"
                >
                  <rect
                    x="-4"
                    y="34"
                    width="8"
                    height="32"
                    rx="2"
                    :fill="`url(#${uid}-${candle.stripe})`"
                  />
                  <line
                    x1="0"
                    y1="34"
                    x2="0"
                    y2="29"
                    stroke="#334155"
                    stroke-linecap="round"
                    stroke-width="1.4"
                  />
                  <g class="flame">
                    <ellipse class="flame__glow" cx="0" cy="19" rx="10" ry="13" fill="#fde68a" />
                    <path
                      class="flame__body"
                      d="M0 5 C5 12 7.5 18 4.4 24 C2.4 28 -2.4 28 -4.4 24 C-7.5 18 -5 12 0 5 Z"
                      :fill="`url(#${uid}-flame)`"
                    />
                  </g>
                  <g class="smoke">
                    <circle cx="0" cy="25" r="3" />
                    <circle cx="2" cy="20" r="2.4" />
                    <circle cx="-1" cy="15" r="2" />
                  </g>
                </g>
              </svg>
            </button>

            <h2 :id="`${uid}-title`" class="bd__title">{{ title }}</h2>
            <p :id="`${uid}-text`" class="bd__text">{{ t(`${KEY}.message`) }}</p>
            <p class="bd__hint" aria-live="polite">
              <transition name="swap" mode="out-in">
                <span :key="blown ? 'wish' : 'blow'">
                  <i :class="blown ? 'bi bi-magic' : 'bi bi-hand-index'" aria-hidden="true"></i>
                  {{ blown ? t(`${KEY}.wish`) : t(`${KEY}.hint`) }}
                </span>
              </transition>
            </p>

            <button type="button" class="bd__thanks" @click="close">
              <i class="bi bi-heart-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.thanks`) }}
            </button>
            <p class="bd__from">{{ from }}</p>
          </section>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
/**
 * The birthday greeting: a night sky of balloons and confetti, and a card with
 * a cake whose candles go out with a touch (and light again with another).
 * It opens by itself once on a student's birthday and from the cake in the top
 * bar; Esc, the sky or the button close it. With reduced motion asked for,
 * nothing falls or rises and the flames hold still.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { firstName } from '@/features/celebrations/lib/birthday'
import { useCelebrationsStore } from '@/features/celebrations/model/celebrations.store'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useAuthStore } from '@/store/auth.store'
import { dateFormat } from '@/lib/formats'

const KEY = 'celebrations.birthday'

const PALETTE = ['#f472b6', '#fbbf24', '#a78bfa', '#38bdf8', '#34d399', '#fb7185', '#facc15']
const SHAPES = ['rect', 'dot', 'ribbon']
const BALLOON_COLORS = [
  { color: '#f472b6', light: '#fde2f3', dark: '#be185d' },
  { color: '#fbbf24', light: '#fff4c2', dark: '#b45309' },
  { color: '#a78bfa', light: '#ede9fe', dark: '#6d28d9' },
  { color: '#38bdf8', light: '#e0f2fe', dark: '#0369a1' },
  { color: '#34d399', light: '#d1fae5', dark: '#047857' },
  { color: '#fb7185', light: '#ffe4e6', dark: '#be123c' },
]
const STRIPES = [
  { id: 'sa', color: '#f472b6' },
  { id: 'sb', color: '#38bdf8' },
  { id: 'sc', color: '#a78bfa' },
]
const CANDLES = [
  { x: 78, stripe: 'sa' },
  { x: 100, stripe: 'sb' },
  { x: 122, stripe: 'sc' },
]
const SPRINKLES = [
  { id: 1, x: 66, y: 94, turn: -30, color: '#ec4899' },
  { id: 2, x: 82, y: 98, turn: 25, color: '#22d3ee' },
  { id: 3, x: 100, y: 93, turn: -12, color: '#facc15' },
  { id: 4, x: 116, y: 99, turn: 40, color: '#fff' },
  { id: 5, x: 130, y: 92, turn: -38, color: '#34d399' },
  { id: 6, x: 74, y: 86, turn: 60, color: '#fff' },
  { id: 7, x: 124, y: 86, turn: -55, color: '#fb7185' },
]

const store = useCelebrationsStore()
const auth = useAuthStore()
const systemStatus = useSystemStatusStore()
const { t, locale } = useI18n()

const uid = `bd-${Math.random().toString(36).slice(2, 8)}`
const cardEl = ref(null)
const cakeEl = ref(null)
const blown = ref(false)
const confetti = ref([])
const balloons = ref([])
const stars = ref([])
const tiltX = ref(0)
const tiltY = ref(0)
let lastFocused = null
let burstNumber = 0
let bodyOverflow = ''
let locked = false

const reduced =
  typeof window !== 'undefined' && window.matchMedia
    ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
    : false

const name = computed(() => firstName(auth.user, locale.value))
const title = computed(() =>
  name.value ? t(`${KEY}.title`, { name: name.value }) : t(`${KEY}.titlePlain`),
)
const dayLabel = computed(() =>
  dateFormat(locale.value, {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(new Date()),
)
const from = computed(() => {
  const institution = systemStatus.institutionName(locale.value)
  return institution ? t(`${KEY}.from`, { institution }) : t(`${KEY}.fromPlain`)
})

function random(min, max) {
  return min + Math.random() * (max - min)
}

/** A shower of confetti, added to whatever is still falling. */
function burst(count) {
  if (reduced) return
  burstNumber += 1
  const pieces = Array.from({ length: count }, (_, i) => {
    const size = random(6, 11)
    return {
      id: `${burstNumber}-${i}`,
      shape: SHAPES[i % SHAPES.length],
      style: {
        '--x': `${random(0, 100)}vw`,
        '--drift': `${random(-18, 18)}vw`,
        '--spin': `${(Math.random() < 0.5 ? -1 : 1) * random(320, 980)}deg`,
        '--d': `${random(3.2, 5.6)}s`,
        '--delay': `${random(0, 1.4)}s`,
        '--w': `${size}px`,
        '--h': `${size * random(0.45, 0.8)}px`,
        '--c': PALETTE[i % PALETTE.length],
      },
    }
  })
  confetti.value = [...confetti.value, ...pieces].slice(-220)
}

function setTheScene() {
  blown.value = false
  confetti.value = []
  stars.value = Array.from({ length: 26 }, (_, i) => ({
    id: i,
    style: {
      '--x': `${random(2, 98)}%`,
      '--y': `${random(2, 70)}%`,
      '--s': `${random(1.5, 3.4)}px`,
      '--delay': `${random(0, 3)}s`,
    },
  }))
  balloons.value = Array.from({ length: 8 }, (_, i) => {
    const tone = BALLOON_COLORS[i % BALLOON_COLORS.length]
    // Spread along the edges, so the card stays clear.
    const x = i % 2 === 0 ? random(1, 22) : random(76, 95)
    return {
      id: i,
      ...tone,
      style: {
        '--x': `${x}vw`,
        '--size': `${random(46, 78)}px`,
        '--d': `${random(11, 17)}s`,
        '--delay': `${-random(0, 14)}s`,
        '--rest': `${random(8, 60)}vh`,
      },
    }
  })
  burst(90)
}

function toggleCandles() {
  blown.value = !blown.value
  if (blown.value) burst(110)
}

function close() {
  store.close()
}

/* ---- The card leans towards the pointer ------------------------------------------- */

const tiltStyle = computed(() => ({
  '--rx': `${tiltX.value}deg`,
  '--ry': `${tiltY.value}deg`,
}))

function tilt(event) {
  if (reduced || event.pointerType === 'touch' || !cardEl.value) return
  const box = cardEl.value.getBoundingClientRect()
  const x = (event.clientX - box.left) / box.width - 0.5
  const y = (event.clientY - box.top) / box.height - 0.5
  tiltX.value = Number((-y * 7).toFixed(2))
  tiltY.value = Number((x * 9).toFixed(2))
}

function untilt() {
  tiltX.value = 0
  tiltY.value = 0
}

/* ---- Focus stays in the card; the page underneath stays still --------------------- */

const FOCUSABLE = 'button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])'

async function focusCake() {
  await nextTick()
  cakeEl.value?.focus()
}

function restoreFocus() {
  if (lastFocused instanceof HTMLElement) lastFocused.focus()
  lastFocused = null
}

function trapTab(event) {
  const nodes = [...(cardEl.value?.querySelectorAll(FOCUSABLE) ?? [])]
  if (!nodes.length) return
  const first = nodes[0]
  const last = nodes[nodes.length - 1]
  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault()
    first.focus()
  }
}

/** Holds the page still while the greeting is up; lets go only of a hold it took. */
function lockPage(lock) {
  if (typeof document === 'undefined' || lock === locked) return
  if (lock) {
    bodyOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
  } else {
    document.body.style.overflow = bodyOverflow
  }
  locked = lock
}

watch(
  () => store.open,
  (open) => {
    if (open) {
      lastFocused = document.activeElement
      setTheScene()
    }
    lockPage(open)
  },
  { immediate: true },
)

// The greeting is due when a session opens, and when it learns the birthday.
onMounted(() => store.greetIfDue())
watch(
  () => [auth.user?.id, auth.user?.birthday],
  () => store.greetIfDue(),
)

onBeforeUnmount(() => lockPage(false))
</script>

<style scoped>
.bd {
  position: fixed;
  inset: 0;
  z-index: 4000;
  display: grid;
  place-items: center;
  overflow: hidden;
}

/* ---- The sky --------------------------------------------------------------------------- */

.bd__sky {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(1100px 620px at 50% -12%, rgba(124, 58, 237, 0.55), transparent 62%),
    radial-gradient(760px 520px at 100% 110%, rgba(219, 39, 119, 0.45), transparent 60%),
    radial-gradient(640px 460px at -10% 90%, rgba(245, 158, 11, 0.32), transparent 62%),
    linear-gradient(180deg, rgba(30, 27, 75, 0.94), rgba(15, 23, 42, 0.96));
  backdrop-filter: blur(6px);
  cursor: pointer;
}

.bd__glow {
  position: absolute;
  width: 46vmax;
  height: 46vmax;
  border-radius: 50%;
  filter: blur(60px);
  opacity: 0.5;
  animation: drift 16s var(--ot-ease-in-out) infinite alternate;
}

.bd__glow--a {
  inset-block-start: -18vmax;
  inset-inline-start: -10vmax;
  background: #a855f7;
}

.bd__glow--b {
  inset-block-end: -20vmax;
  inset-inline-end: -14vmax;
  background: #ec4899;
  animation-delay: -6s;
}

.bd__glow--c {
  inset-block-start: 30%;
  inset-inline-start: 40%;
  width: 26vmax;
  height: 26vmax;
  background: #f59e0b;
  opacity: 0.28;
  animation-delay: -11s;
}

@keyframes drift {
  to {
    transform: translate3d(6vmax, 4vmax, 0) scale(1.12);
  }
}

.bd__star {
  position: absolute;
  inset-inline-start: var(--x);
  inset-block-start: var(--y);
  width: var(--s);
  height: var(--s);
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 0 8px 1px rgba(255, 255, 255, 0.7);
  animation: twinkle 2.6s var(--ot-ease-in-out) var(--delay) infinite alternate;
}

@keyframes twinkle {
  from {
    opacity: 0.15;
    transform: scale(0.7);
  }
  to {
    opacity: 1;
    transform: scale(1.1);
  }
}

/* ---- Balloons ---------------------------------------------------------------------------- */

.bd__balloons,
.bd__confetti {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.balloon {
  position: absolute;
  inset-block-end: -170px;
  inset-inline-start: var(--x);
  width: var(--size);
  animation: rise var(--d) linear var(--delay) infinite;
}

.balloon__svg {
  display: block;
  width: 100%;
  overflow: visible;
  transform-origin: 50% 100%;
  animation: sway 3.4s var(--ot-ease-in-out) infinite alternate;
  filter: drop-shadow(0 10px 18px rgba(0, 0, 0, 0.25));
}

@keyframes rise {
  to {
    transform: translate3d(0, calc(-100vh - 240px), 0);
  }
}

@keyframes sway {
  from {
    transform: rotate(-6deg) translateX(-6px);
  }
  to {
    transform: rotate(6deg) translateX(6px);
  }
}

/* ---- Confetti ---------------------------------------------------------------------------- */

.piece {
  position: absolute;
  inset-block-start: -14vh;
  left: var(--x);
  width: var(--w);
  height: var(--h);
  border-radius: 2px;
  background: var(--c);
  opacity: 0;
  animation: fall var(--d) cubic-bezier(0.22, 0.6, 0.36, 1) var(--delay) forwards;
}

.piece--dot {
  border-radius: 50%;
  height: var(--w);
}

.piece--ribbon {
  width: calc(var(--w) * 0.45);
  height: calc(var(--w) * 2.1);
  border-radius: 3px;
}

@keyframes fall {
  0% {
    opacity: 1;
    transform: translate3d(0, 0, 0) rotate(0deg);
  }
  85% {
    opacity: 1;
  }
  100% {
    opacity: 0;
    transform: translate3d(var(--drift), 122vh, 0) rotate(var(--spin));
  }
}

/* ---- The card ---------------------------------------------------------------------------- */

.bd__stage {
  position: relative;
  display: grid;
  place-items: center;
  width: 100%;
  max-height: 100dvh;
  padding: 16px;
  perspective: 1000px;
  pointer-events: none;
}

.bd__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 8px;
  width: min(460px, 100%);
  max-height: calc(100dvh - 32px);
  overflow-x: hidden;
  overflow-y: auto;
  padding: 26px 24px 20px;
  border-radius: 28px;
  background: linear-gradient(160deg, rgba(255, 255, 255, 0.94), rgba(255, 247, 237, 0.9));
  backdrop-filter: blur(18px) saturate(1.3);
  box-shadow:
    0 44px 90px -34px rgba(15, 23, 42, 0.75),
    0 0 0 1px rgba(255, 255, 255, 0.65) inset,
    0 0 70px -20px rgba(236, 72, 153, 0.55);
  text-align: center;
  pointer-events: auto;
  transform: rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg));
  transform-style: preserve-3d;
  transition: transform 0.35s var(--ot-ease-out);
}

.bd__sheen {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: linear-gradient(
    115deg,
    transparent 30%,
    rgba(255, 255, 255, 0.55) 46%,
    transparent 60%
  );
  background-size: 260% 100%;
  animation: sheen 6s var(--ot-ease-in-out) infinite;
  pointer-events: none;
}

@keyframes sheen {
  0%,
  55% {
    background-position: 160% 0;
  }
  100% {
    background-position: -60% 0;
  }
}

.bd__close {
  position: absolute;
  inset-block-start: 14px;
  inset-inline-end: 14px;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: none;
  border-radius: 11px;
  background: rgba(15, 23, 42, 0.06);
  color: #475569;
  font-size: 13px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.bd__close:hover {
  background: rgba(15, 23, 42, 0.1);
  transform: rotate(90deg);
}

.bd__close:focus-visible,
.bd__thanks:focus-visible,
.cake:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.bd__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, rgba(236, 72, 153, 0.12), rgba(245, 158, 11, 0.14));
  color: #9d174d;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

/* ---- The cake ---------------------------------------------------------------------------- */

.cake {
  display: block;
  width: clamp(150px, 46vw, 210px);
  margin: 2px 0 0;
  padding: 6px;
  border: none;
  border-radius: 22px;
  background: none;
  cursor: pointer;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.cake:hover {
  transform: translateY(-3px) scale(1.03);
}

.cake__svg {
  display: block;
  width: 100%;
  overflow: visible;
}

.flame {
  transform-box: fill-box;
  transform-origin: 50% 100%;
  animation: flicker 0.55s var(--ot-ease-in-out) calc(var(--n) * 0.17s) infinite alternate;
  transition:
    transform 0.35s var(--ot-ease),
    opacity 0.35s var(--ot-ease);
}

.flame__glow {
  filter: blur(4px);
  opacity: 0.6;
}

@keyframes flicker {
  0% {
    transform: scale(1, 1) skewX(0deg);
  }
  50% {
    transform: scale(0.93, 1.07) skewX(2deg);
  }
  100% {
    transform: scale(1.05, 0.95) skewX(-2deg);
  }
}

.cake.is-out .flame {
  opacity: 0;
  transform: scale(0.1);
  animation: none;
}

.smoke circle {
  fill: rgba(148, 163, 184, 0.75);
  opacity: 0;
  transform-box: fill-box;
  transform-origin: center;
}

.cake.is-out .smoke circle {
  animation: smoke 1.5s var(--ot-ease-out) forwards;
}

.cake.is-out .smoke circle:nth-child(2) {
  animation-delay: 0.12s;
}

.cake.is-out .smoke circle:nth-child(3) {
  animation-delay: 0.24s;
}

@keyframes smoke {
  0% {
    opacity: 0.85;
    transform: translateY(0) scale(0.6);
  }
  100% {
    opacity: 0;
    transform: translateY(-28px) scale(1.8);
  }
}

/* ---- The words ---------------------------------------------------------------------------- */

.bd__title {
  margin: 4px 0 0;
  font-size: clamp(1.45rem, 5.4vw, 1.95rem);
  font-weight: 700;
  line-height: var(--ot-lh-tight);
  background: linear-gradient(100deg, #be185d 0%, #f59e0b 30%, #7c3aed 60%, #be185d 100%);
  background-size: 220% 100%;
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  animation: title-shine 6s linear infinite;
  overflow-wrap: anywhere;
}

@keyframes title-shine {
  to {
    background-position: -220% 0;
  }
}

.bd__text {
  margin: 0;
  max-width: 36ch;
  font-size: var(--ot-t-sm);
  color: #334155;
  line-height: var(--ot-lh-base);
}

.bd__hint {
  min-height: 1.6em;
  margin: 2px 0 4px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #7c3aed;
}

.bd__hint span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.bd__thanks {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-width: 160px;
  height: 44px;
  padding: 0 22px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(135deg, #ec4899, #f59e0b);
  color: #fff;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 16px 30px -14px rgba(236, 72, 153, 0.9);
  transition:
    transform var(--ot-d-fast) var(--ot-ease-spring),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.bd__thanks:hover {
  transform: translateY(-2px);
  box-shadow: 0 20px 36px -14px rgba(236, 72, 153, 0.95);
}

.bd__from {
  margin: 6px 0 0;
  font-size: var(--ot-t-xs);
  color: #64748b;
}

/* ---- Coming and going ------------------------------------------------------------------ */

.bd-enter-active .bd__sky,
.bd-leave-active .bd__sky {
  transition: opacity 0.45s var(--ot-ease);
}

.bd-enter-from .bd__sky,
.bd-leave-to .bd__sky {
  opacity: 0;
}

.bd-enter-active .bd__stage {
  animation: card-in 0.8s var(--ot-ease-spring) both;
}

.bd-leave-active .bd__stage {
  transition:
    opacity 0.25s var(--ot-ease),
    transform 0.25s var(--ot-ease);
}

.bd-leave-to .bd__stage {
  opacity: 0;
  transform: scale(0.94);
}

.bd-leave-active .bd__balloons,
.bd-leave-active .bd__confetti {
  transition: opacity 0.25s var(--ot-ease);
}

.bd-leave-to .bd__balloons,
.bd-leave-to .bd__confetti {
  opacity: 0;
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(46px) rotateX(18deg) scale(0.86);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.swap-enter-from {
  opacity: 0;
  transform: translateY(4px);
}

.swap-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

/* ---- Still, when asked ------------------------------------------------------------------- */

.bd.is-still .balloon {
  inset-block-end: auto;
  inset-block-start: var(--rest);
  animation: none;
}

.bd.is-still .balloon__svg,
.bd.is-still .bd__glow,
.bd.is-still .bd__star,
.bd.is-still .bd__sheen,
.bd.is-still .flame,
.bd.is-still .bd__title {
  animation: none;
}

.bd.is-still .bd__card {
  transition: none;
}

@media (prefers-reduced-motion: reduce) {
  .bd-enter-active .bd__stage {
    animation: none;
  }
}

@media (max-width: 420px) {
  .bd__card {
    padding: 22px 16px 16px;
    border-radius: 24px;
  }
}
</style>

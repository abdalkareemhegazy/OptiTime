<template>
  <div class="bg" aria-hidden="true">
    <div class="bg__wash bg__wash--1"></div>
    <div class="bg__wash bg__wash--2"></div>
    <div class="bg__wash bg__wash--3"></div>

    <div class="bg__grid"></div>

    <svg class="bg__arcs" viewBox="0 0 1200 800" preserveAspectRatio="xMidYMid slice">
      <defs>
        <linearGradient id="arc-a" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stop-color="var(--ot-brand-400)" stop-opacity="0" />
          <stop offset="50%" stop-color="var(--ot-brand-400)" stop-opacity="0.5" />
          <stop offset="100%" stop-color="var(--ot-cyan)" stop-opacity="0" />
        </linearGradient>
        <linearGradient id="arc-b" x1="1" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="var(--ot-violet)" stop-opacity="0" />
          <stop offset="50%" stop-color="var(--ot-violet)" stop-opacity="0.35" />
          <stop offset="100%" stop-color="var(--ot-pink)" stop-opacity="0" />
        </linearGradient>
      </defs>

      <path class="bg__arc bg__arc--1" d="M-80 620 Q 300 360 640 480 T 1300 300" />
      <path class="bg__arc bg__arc--2" d="M-60 260 Q 340 420 700 250 T 1280 420" />
    </svg>

    <span
      v-for="dot in dots"
      :key="dot.id"
      class="bg__dot"
      :style="{
        '--x': `${dot.x}%`,
        '--y': `${dot.y}%`,
        '--size': `${dot.size}px`,
        '--depth': dot.depth,
        '--delay': `${dot.delay}s`,
        '--dur': `${dot.dur}s`,
        '--tint': dot.tint,
      }"
    ></span>
  </div>
</template>

<script setup>
const dots = [
  { id: 1, x: 14, y: 26, size: 7, depth: 2.4, delay: 0, dur: 19, tint: 'var(--ot-brand-400)' },
  { id: 2, x: 31, y: 72, size: 5, depth: 1.4, delay: -4, dur: 23, tint: 'var(--ot-cyan)' },
  { id: 3, x: 58, y: 18, size: 9, depth: 3, delay: -8, dur: 17, tint: 'var(--ot-violet)' },
  { id: 4, x: 82, y: 58, size: 5, depth: 1.1, delay: -12, dur: 26, tint: 'var(--ot-pink)' },
  { id: 5, x: 46, y: 88, size: 6, depth: 2.2, delay: -6, dur: 21, tint: 'var(--ot-brand-300)' },
  { id: 6, x: 91, y: 30, size: 4, depth: 1.7, delay: -15, dur: 24, tint: 'var(--ot-cyan-soft)' },
  { id: 7, x: 6, y: 62, size: 8, depth: 2.7, delay: -10, dur: 20, tint: 'var(--ot-brand-500)' },
]
</script>

<style scoped>
.bg {
  position: absolute;
  inset: 0;
  overflow: hidden;
  background: linear-gradient(180deg, #ffffff 0%, var(--ot-bg) 42%, var(--ot-bg-tint) 100%);
  pointer-events: none;
}

/* ---- Colour washes ---------------------------------------------------- */

.bg__wash {
  position: absolute;
  border-radius: 50%;
  filter: blur(80px);
  will-change: transform;
}

.bg__wash--1 {
  width: 44vw;
  height: 44vw;
  min-width: 380px;
  min-height: 380px;
  top: -18%;
  inset-inline-start: -10%;
  background: radial-gradient(circle, rgba(109, 94, 252, 0.24) 0%, transparent 68%);
  animation: wash-a 24s var(--ot-ease) infinite alternate;
}

.bg__wash--2 {
  width: 38vw;
  height: 38vw;
  min-width: 320px;
  min-height: 320px;
  bottom: -20%;
  inset-inline-end: -8%;
  background: radial-gradient(circle, rgba(34, 211, 238, 0.2) 0%, transparent 68%);
  animation: wash-b 30s var(--ot-ease) infinite alternate;
}

.bg__wash--3 {
  width: 30vw;
  height: 30vw;
  min-width: 260px;
  min-height: 260px;
  top: 38%;
  inset-inline-start: 44%;
  background: radial-gradient(circle, rgba(168, 85, 247, 0.14) 0%, transparent 70%);
  animation: wash-c 34s var(--ot-ease) infinite alternate;
}

@keyframes wash-a {
  0% {
    transform: translate3d(0, 0, 0) scale(1);
  }
  100% {
    transform: translate3d(8%, 10%, 0) scale(1.16);
  }
}

@keyframes wash-b {
  0% {
    transform: translate3d(0, 0, 0) scale(1.12);
  }
  100% {
    transform: translate3d(-9%, -7%, 0) scale(0.94);
  }
}

@keyframes wash-c {
  0% {
    transform: translate3d(-5%, 0, 0) scale(0.9);
  }
  100% {
    transform: translate3d(9%, -12%, 0) scale(1.22);
  }
}

/* ---- Grid ------------------------------------------------------------- */

.bg__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(90, 67, 240, 0.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(90, 67, 240, 0.055) 1px, transparent 1px);
  background-size: 58px 58px;
  mask-image: radial-gradient(130% 90% at 50% 30%, #000 0%, transparent 78%);
  -webkit-mask-image: radial-gradient(130% 90% at 50% 30%, #000 0%, transparent 78%);
  transform: translate3d(calc(var(--auth-px, 0) * -12px), calc(var(--auth-py, 0) * -12px), 0);
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

/* ---- Flowing arcs ------------------------------------------------------ */

.bg__arcs {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0.85;
}

.bg__arc {
  fill: none;
  stroke-width: 1.5;
  stroke-linecap: round;
  stroke-dasharray: 12 620;
}

.bg__arc--1 {
  stroke: url(#arc-a);
  animation: arc-flow 14s linear infinite;
}

.bg__arc--2 {
  stroke: url(#arc-b);
  stroke-dasharray: 10 700;
  animation: arc-flow 19s linear infinite 3s;
}

@keyframes arc-flow {
  0% {
    stroke-dashoffset: 640;
  }
  100% {
    stroke-dashoffset: -640;
  }
}

/* ---- Drifting dots ------------------------------------------------------ */

.bg__dot {
  position: absolute;
  top: var(--y);
  inset-inline-start: var(--x);
  width: var(--size);
  height: var(--size);
  border-radius: 50%;
  background: var(--tint);
  opacity: 0.22;
  filter: blur(0.5px);
  will-change: transform;
  animation: dot-drift var(--dur) var(--ot-ease) var(--delay) infinite alternate;
}

@keyframes dot-drift {
  0% {
    transform: translate3d(
        calc(var(--auth-px, 0) * var(--depth) * -8px),
        calc(var(--auth-py, 0) * var(--depth) * -8px),
        0
      )
      scale(0.75);
    opacity: 0.1;
  }
  100% {
    transform: translate3d(
        calc(var(--auth-px, 0) * var(--depth) * -8px + 22px),
        calc(var(--auth-py, 0) * var(--depth) * -8px - 38px),
        0
      )
      scale(1.2);
    opacity: 0.3;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bg__wash,
  .bg__dot,
  .bg__arc {
    animation: none;
  }
}
</style>

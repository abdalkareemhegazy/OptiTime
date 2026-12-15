<template>
  <span
    class="mark"
    :class="{ 'is-busy': busy, 'is-night': light < 0.5 }"
    :style="{ '--light': light, '--since': since }"
    aria-hidden="true"
  >
    <svg viewBox="0 0 64 64">
      <circle class="mark__ring" v-bind="MARK.ring" />
      <path class="mark__solid" :d="MARK.throne" />
      <circle class="mark__eye" v-bind="MARK.eye" />
      <circle class="mark__body" :cx="x" :cy="y" :r="MARK.body" />
      <line
        v-for="tick in MARK.ticks"
        :key="tick.hour"
        class="mark__tick"
        :class="{ 'is-major': tick.major }"
        v-bind="tick.ends"
      />
      <g class="mark__rete" :style="turn(rete)">
        <circle class="mark__ecliptic" v-bind="MARK.ecliptic" />
        <path class="mark__arc" :d="MARK.arc" />
        <template v-for="(star, index) in MARK.stars" :key="index">
          <path class="mark__pointer" :d="star.pointer" />
          <circle
            class="mark__star"
            :cx="star.cx"
            :cy="star.cy"
            r="1.05"
            :style="{ '--i': index }"
          />
        </template>
        <g class="mark__rays">
          <line v-for="(ray, index) in MARK.rays" :key="index" v-bind="ray" />
        </g>
        <circle class="mark__sun" :cx="MARK.sun.x" :cy="MARK.sun.y" r="2.7" />
      </g>
      <g class="mark__rule" :style="turn(rule)">
        <path class="mark__solid" :d="MARK.rule" />
        <circle class="mark__tip" v-bind="MARK.tip" r="0.95" />
      </g>
      <circle class="mark__solid" :cx="x" :cy="y" r="2" />
      <circle class="mark__eye" :cx="x" :cy="y" r="0.8" />
    </svg>
  </span>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { MARK, skyAt } from '@/lib/brandIcon'

/**
 * The system's mark: an astrolabe that tells the time, drawn in navy and
 * gold on the page itself, with no square around it. Its rete turns once a
 * day with the sun on it where the sun is, its rule shows the minutes; by
 * night the sun dims and the rete's stars shine. Both come round to the time
 * as the page opens, the sun's rays turn with the seconds, and the rete and
 * the rule run while something is being waited for.
 */
defineProps({
  busy: { type: Boolean, default: false },
})

const { x, y } = MARK.centre
const rete = ref(0)
const rule = ref(0)
const light = ref(1)
const since = `-${new Date().getSeconds()}s`
const start = new Date()
start.setSeconds(0, 0)
const first = skyAt(start)
let timer = 0

const turn = (degrees) => ({ '--turn': `${degrees}deg` })

/** Counted in whole minutes from the mark's first, so nothing ever turns back: not at the hour, not at midnight. */
function tell() {
  const now = new Date()
  const passed = Math.floor((now - start) / 60000)
  rete.value = first.rete + passed * 0.25
  rule.value = first.rule + passed * 6
  light.value = skyAt(now).light
  timer = window.setTimeout(tell, (60 - now.getSeconds()) * 1000)
}

onMounted(() => requestAnimationFrame(tell))
onBeforeUnmount(() => window.clearTimeout(timer))
</script>

<style scoped>
.mark {
  --size: var(--ot-control);
  --ink: var(--ot-brand-800);
  --gold: var(--ot-seal);

  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--size);
  block-size: var(--size);
}

/* The astrolabe fills the mark's place: the drawing's square has room around it. */
.mark svg {
  inline-size: 100%;
  block-size: 100%;
  overflow: visible;
  transform: scale(1.3);
  fill: none;
  stroke: var(--ink);
  stroke-linecap: round;
  stroke-linejoin: round;
}

.mark svg > * {
  transform-origin: 32px 35px;
}

.mark__ring {
  stroke-width: 1.9;
}

.mark__solid,
.mark__pointer {
  fill: var(--ink);
  stroke: none;
}

.mark__eye {
  fill: var(--ot-surface);
  stroke: none;
}

.mark__body {
  fill: color-mix(in srgb, var(--ink) 6%, transparent);
  stroke-width: 2.7;
}

.mark__tick {
  stroke-width: 1.1;
  opacity: 0.42;
}

.mark__tick.is-major {
  opacity: 0.9;
}

.mark__rete,
.mark__rule {
  transform: rotate(var(--turn));
  transition: transform 1.8s var(--ot-ease-out);
}

.mark__ecliptic {
  stroke-width: 1.7;
}

.mark__arc {
  stroke-width: 1.5;
  opacity: 0.9;
}

.mark__pointer {
  opacity: 0.85;
}

.mark__star,
.mark__sun,
.mark__tip {
  fill: var(--gold);
  stroke: none;
}

.mark__star {
  opacity: calc(0.55 + 0.45 * (1 - var(--light)));
}

.is-night .mark__star {
  animation: mark-twinkle 3.2s ease-in-out infinite alternate;
  animation-delay: calc(var(--i) * -1.1s);
}

.mark__sun {
  opacity: calc(0.55 + 0.45 * var(--light));
}

.mark__rays {
  stroke: var(--gold);
  stroke-width: 1.1;
  opacity: var(--light);
  transform-box: fill-box;
  transform-origin: center;
  animation: ot-spin 60s linear var(--since) infinite;
}

.is-busy .mark__rete {
  animation: ot-spin 2.4s linear infinite;
}

.is-busy .mark__rule {
  animation: ot-spin 1.2s linear infinite;
}

@keyframes mark-twinkle {
  from {
    opacity: 0.6;
  }

  to {
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mark__rete,
  .mark__rule {
    transition: none;
  }

  .mark__rays,
  .is-night .mark__star,
  .is-busy .mark__rete,
  .is-busy .mark__rule {
    animation: none;
  }
}
</style>

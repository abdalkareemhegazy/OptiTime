<template>
  <span class="countup" :class="{ 'is-running': running }"
    >{{ display }}<span v-if="suffix" class="countup__suffix">{{ suffix }}</span></span
  >
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  value: { type: Number, default: 0 },
  duration: { type: Number, default: 1100 },
  delay: { type: Number, default: 0 },
  /** Unit shown right after the number, e.g. "%". Never animated. */
  suffix: { type: String, default: '' },
})

const { locale } = useI18n()

const current = ref(0)
const running = ref(false)
const display = ref('0')

let frame = null
let startTimer = null

function format(value) {
  // Arabic-Indic digits would be inconsistent with the rest of the UI, so
  // numbers stay Latin while still using the locale's grouping separator.
  try {
    return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(value)
  } catch {
    return String(value)
  }
}

/** Ease-out cubic: fast start, gentle settle — reads as deceleration. */
function ease(t) {
  return 1 - Math.pow(1 - t, 3)
}

function stop() {
  if (frame) cancelAnimationFrame(frame)
  if (startTimer) clearTimeout(startTimer)
  frame = null
  startTimer = null
}

function run(to) {
  stop()

  const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  if (reduced || props.duration <= 0) {
    current.value = to
    display.value = format(to)
    return
  }

  const from = current.value
  const delta = to - from
  if (delta === 0) {
    display.value = format(to)
    return
  }

  startTimer = window.setTimeout(() => {
    const startedAt = performance.now()
    running.value = true

    const step = (now) => {
      const progress = Math.min(1, (now - startedAt) / props.duration)
      current.value = Math.round(from + delta * ease(progress))
      display.value = format(current.value)

      if (progress < 1) {
        frame = requestAnimationFrame(step)
        return
      }
      running.value = false
      frame = null
    }

    frame = requestAnimationFrame(step)
  }, props.delay)
}

watch(
  () => props.value,
  (next) => run(Number(next) || 0),
  { immediate: true },
)
watch(locale, () => {
  display.value = format(current.value)
})

onBeforeUnmount(stop)
</script>

<style scoped>
.countup {
  font-variant-numeric: tabular-nums;
  display: inline-block;
}

.countup__suffix {
  /* Stays with the number in both directions, whatever the script. */
  margin-inline-start: 1px;
}

.countup.is-running {
  /* Keeps the glyphs from jittering as digit widths change mid-animation. */
  font-feature-settings: 'tnum';
}
</style>

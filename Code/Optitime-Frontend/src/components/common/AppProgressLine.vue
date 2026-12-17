<template>
  <!-- Says that something is on its way and covers nothing. The page under it
       shows what it has, and its own busy state where it has none. -->
  <Transition name="line">
    <div v-if="shown" class="line" aria-hidden="true"><span class="line__fill"></span></div>
  </Transition>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { requestsRunning } from '@/api/client'

/** What answers sooner than this needs no sign of waiting. */
const PATIENCE_MS = 220

const shown = ref(false)
let wait = 0

watch(requestsRunning, (running) => {
  if (!running) {
    window.clearTimeout(wait)
    wait = 0
    shown.value = false
  } else if (!wait) {
    wait = window.setTimeout(() => (shown.value = true), PATIENCE_MS)
  }
})

onBeforeUnmount(() => window.clearTimeout(wait))
</script>

<style scoped>
.line {
  position: fixed;
  inset: 0 0 auto;
  z-index: 3000;
  height: var(--ot-rule);
  overflow: hidden;
  pointer-events: none;
}

/* Quick at first, then ever slower: it never claims to have arrived. */
.line__fill {
  display: block;
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-600), var(--ot-cyan), var(--ot-seal));
  transform-origin: left;
  animation: line-creep 14s cubic-bezier(0.08, 0.82, 0.17, 1) both;
}

[dir='rtl'] .line__fill {
  transform-origin: right;
}

.line-leave-active {
  transition: opacity 260ms var(--ot-ease-out) 120ms;
}

.line-leave-active .line__fill {
  animation: line-arrive 180ms var(--ot-ease-out) both;
}

.line-leave-to {
  opacity: 0;
}

@keyframes line-creep {
  from {
    transform: scaleX(0);
  }
  to {
    transform: scaleX(0.94);
  }
}

@keyframes line-arrive {
  to {
    transform: scaleX(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .line__fill {
    animation: none;
    opacity: 0.7;
  }
}
</style>

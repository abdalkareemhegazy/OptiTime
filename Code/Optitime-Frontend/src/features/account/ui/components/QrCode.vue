<template>
  <figure class="qr" :class="{ 'is-ready': svg }" :style="{ '--qr-size': `${size}px` }">
    <span class="qr__corner qr__corner--ts" aria-hidden="true"></span>
    <span class="qr__corner qr__corner--te" aria-hidden="true"></span>
    <span class="qr__corner qr__corner--bs" aria-hidden="true"></span>
    <span class="qr__corner qr__corner--be" aria-hidden="true"></span>
    <!-- The SVG is generated locally from the otpauth link; nothing leaves the browser. -->
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div v-if="svg" class="qr__code" role="img" :aria-label="label" v-html="svg"></div>
    <span v-else class="qr__placeholder" aria-hidden="true"></span>
    <span class="qr__scan" aria-hidden="true"></span>
  </figure>
</template>

<script setup>
import QRCode from 'qrcode'
import { ref, watch } from 'vue'

const props = defineProps({
  value: { type: String, required: true },
  label: { type: String, default: '' },
  size: { type: Number, default: 196 },
})

const svg = ref('')

watch(
  () => props.value,
  async (value) => {
    svg.value = ''
    if (!value) return
    try {
      svg.value = await QRCode.toString(value, {
        type: 'svg',
        errorCorrectionLevel: 'M',
        margin: 1,
        color: { dark: '#14122b', light: '#ffffff' },
      })
    } catch {
      svg.value = ''
    }
  },
  { immediate: true },
)
</script>

<style scoped>
.qr {
  position: relative;
  display: grid;
  place-items: center;
  width: calc(var(--qr-size) + 28px);
  height: calc(var(--qr-size) + 28px);
  margin: 0 auto;
  padding: 14px;
  border-radius: var(--ot-r-lg);
  background: radial-gradient(
    circle at 50% 40%,
    color-mix(in srgb, var(--ot-brand-500) 16%, transparent),
    transparent 70%
  );
  overflow: hidden;
}

.qr__code,
.qr__placeholder {
  width: var(--qr-size);
  height: var(--qr-size);
  border-radius: var(--ot-r-sm);
  background: #ffffff;
  box-shadow: var(--ot-shadow-lg);
}

.qr__code :deep(svg) {
  display: block;
  width: 100%;
  height: 100%;
}

.qr__placeholder {
  background: linear-gradient(
    110deg,
    var(--ot-surface-2) 30%,
    var(--ot-surface) 50%,
    var(--ot-surface-2) 70%
  );
  background-size: 200% 100%;
  animation: qr-shimmer 1.2s linear infinite;
}

.qr__corner {
  position: absolute;
  width: 26px;
  height: 26px;
  border: 3px solid var(--ot-brand-500);
  opacity: 0.85;
}

.qr__corner--ts {
  top: 4px;
  inset-inline-start: 4px;
  border-inline-end: none;
  border-bottom: none;
  border-start-start-radius: 12px;
}

.qr__corner--te {
  top: 4px;
  inset-inline-end: 4px;
  border-inline-start: none;
  border-bottom: none;
  border-start-end-radius: 12px;
}

.qr__corner--bs {
  bottom: 4px;
  inset-inline-start: 4px;
  border-inline-end: none;
  border-top: none;
  border-end-start-radius: 12px;
}

.qr__corner--be {
  bottom: 4px;
  inset-inline-end: 4px;
  border-inline-start: none;
  border-top: none;
  border-end-end-radius: 12px;
}

/* A soft scan line sweeps once the code is drawn. */
.qr__scan {
  position: absolute;
  inset-inline: 14px;
  top: 14px;
  height: 36px;
  background: linear-gradient(
    180deg,
    transparent,
    color-mix(in srgb, var(--ot-cyan) 35%, transparent),
    transparent
  );
  opacity: 0;
  pointer-events: none;
}

.qr.is-ready .qr__scan {
  animation: qr-scan 2.6s var(--ot-ease-out) 300ms 2;
}

@keyframes qr-scan {
  0% {
    opacity: 0;
    transform: translateY(0);
  }
  15% {
    opacity: 1;
  }
  85% {
    opacity: 1;
  }
  100% {
    opacity: 0;
    transform: translateY(calc(var(--qr-size) - 36px));
  }
}

@keyframes qr-shimmer {
  to {
    background-position: -200% 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .qr.is-ready .qr__scan,
  .qr__placeholder {
    animation: none;
  }
}
</style>

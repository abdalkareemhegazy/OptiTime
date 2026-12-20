<template>
  <figure class="qr" :class="{ 'is-ready': svg }">
    <!-- The SVG is generated locally from the otpauth link; nothing leaves the browser. -->
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div v-if="svg" class="qr__code" role="img" :aria-label="label" v-html="svg"></div>
    <span v-else class="qr__wait" aria-hidden="true"></span>
    <span class="qr__frame" aria-hidden="true"></span>
  </figure>
</template>

<script setup>
import QRCode from 'qrcode'
import { ref, watch } from 'vue'

const props = defineProps({
  value: { type: String, required: true },
  label: { type: String, default: '' },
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
        color: { dark: '#172238', light: '#ffffff' },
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
  inline-size: 212px;
  block-size: 212px;
  margin: 0 auto;
  padding: var(--ot-s-4);
}

.qr__code,
.qr__wait {
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface);
}

.qr__code :deep(svg) {
  display: block;
  inline-size: 100%;
  block-size: 100%;
  animation: ot-fade var(--ot-d-slow) var(--ot-ease) both;
}

.qr__wait {
  background: linear-gradient(
    110deg,
    var(--ot-surface-2) 30%,
    var(--ot-surface) 50%,
    var(--ot-surface-2) 70%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s linear infinite;
}

/* The four corners a camera looks for; they close in once the code is there. */
.qr__frame {
  --corner: var(--ot-s-6);
  --line: linear-gradient(var(--ot-brand-600), var(--ot-brand-600)) no-repeat;

  position: absolute;
  inset: 0;
  background:
    var(--line) top left / var(--corner) var(--ot-rule),
    var(--line) top left / var(--ot-rule) var(--corner),
    var(--line) top right / var(--corner) var(--ot-rule),
    var(--line) top right / var(--ot-rule) var(--corner),
    var(--line) bottom left / var(--corner) var(--ot-rule),
    var(--line) bottom left / var(--ot-rule) var(--corner),
    var(--line) bottom right / var(--corner) var(--ot-rule),
    var(--line) bottom right / var(--ot-rule) var(--corner);
  opacity: 0;
  transform: scale(1.14);
  transition:
    opacity var(--ot-d-slow) var(--ot-ease),
    transform var(--ot-d-stage) var(--ot-ease-out);
  pointer-events: none;
}

.is-ready .qr__frame {
  opacity: 1;
  transform: none;
}

@media (prefers-reduced-motion: reduce) {
  .qr__wait,
  .qr__code :deep(svg) {
    animation: none;
  }
}
</style>

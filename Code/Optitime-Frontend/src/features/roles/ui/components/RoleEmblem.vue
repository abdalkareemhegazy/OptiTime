<template>
  <span
    class="emb"
    :class="[`emb--${size}`, { 'is-lifted': lifted, 'is-muted': muted }]"
    :style="{ '--role': color }"
    aria-hidden="true"
  >
    <span class="emb__plate emb__plate--back"></span>
    <span class="emb__plate emb__plate--mid"></span>
    <span class="emb__face">
      <i v-if="icon" :class="[icon, 'emb__icon']"></i>
      <span v-else class="emb__initials">{{ initials }}</span>
    </span>
  </span>
</template>

<script setup>
/**
 * A role's badge: its colour as a small stack of plates, with the role's icon
 * (system roles) or initials (custom roles) on the front one. The plates fan
 * out when `lifted` is set, which the role card does on hover.
 */
defineProps({
  color: { type: String, required: true },
  icon: { type: String, default: '' },
  initials: { type: String, default: '' },
  size: { type: String, default: 'md' }, // sm | md | lg
  lifted: { type: Boolean, default: false },
  muted: { type: Boolean, default: false },
})
</script>

<style scoped>
.emb {
  --s: 52px;
  position: relative;
  display: inline-grid;
  place-items: center;
  flex-shrink: 0;
  width: var(--s);
  height: var(--s);
  perspective: 420px;
}

.emb--sm {
  --s: 32px;
}

.emb--lg {
  --s: 76px;
}

.emb__plate,
.emb__face {
  position: absolute;
  inset: 0;
  border-radius: 30%;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease),
    filter var(--ot-d-base) var(--ot-ease);
}

.emb__plate--back {
  background: color-mix(in srgb, var(--role) 22%, transparent);
  transform: translate3d(0, 0, 0) rotate(0deg) scale(0.9);
}

.emb__plate--mid {
  background: color-mix(in srgb, var(--role) 45%, transparent);
  transform: translate3d(0, 0, 0) rotate(0deg) scale(0.95);
}

.emb__face {
  display: grid;
  /* A long set of initials would otherwise be cut off on both sides. */
  grid-template-columns: minmax(0, 1fr);
  place-items: center;
  overflow: hidden;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.42), transparent 55%),
    linear-gradient(
      150deg,
      color-mix(in srgb, var(--role) 72%, #fff) 0%,
      var(--role) 48%,
      color-mix(in srgb, var(--role) 72%, #000) 100%
    );
  color: #fff;
  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.35),
    0 10px 22px -10px color-mix(in srgb, var(--role) 80%, transparent);
}

/* A glint that crosses the face now and then. */
.emb__face::after {
  content: '';
  position: absolute;
  inset: -40%;
  background: linear-gradient(
    115deg,
    transparent 42%,
    rgba(255, 255, 255, 0.35) 50%,
    transparent 58%
  );
  transform: translateX(-60%);
  animation: glint 6.5s var(--ot-ease) infinite;
}

@keyframes glint {
  0%,
  70% {
    transform: translateX(-60%);
  }
  100% {
    transform: translateX(60%);
  }
}

.emb__icon {
  position: relative;
  font-size: calc(var(--s) * 0.42);
  filter: drop-shadow(0 2px 3px rgba(0, 0, 0, 0.18));
}

.emb__initials {
  position: relative;
  font-size: calc(var(--s) * 0.36);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  line-height: 1;
}

.emb.is-lifted .emb__plate--back {
  transform: translate3d(calc(var(--s) * 0.16), calc(var(--s) * 0.14), 0) rotate(12deg) scale(0.92);
}

.emb.is-lifted .emb__plate--mid {
  transform: translate3d(calc(var(--s) * 0.08), calc(var(--s) * 0.07), 0) rotate(6deg) scale(0.96);
}

.emb.is-lifted .emb__face {
  transform: translate3d(calc(var(--s) * -0.03), calc(var(--s) * -0.04), 0) rotate(-3deg);
}

html[dir='rtl'] .emb.is-lifted .emb__plate--back {
  transform: translate3d(calc(var(--s) * -0.16), calc(var(--s) * 0.14), 0) rotate(-12deg)
    scale(0.92);
}

html[dir='rtl'] .emb.is-lifted .emb__plate--mid {
  transform: translate3d(calc(var(--s) * -0.08), calc(var(--s) * 0.07), 0) rotate(-6deg) scale(0.96);
}

html[dir='rtl'] .emb.is-lifted .emb__face {
  transform: translate3d(calc(var(--s) * 0.03), calc(var(--s) * -0.04), 0) rotate(3deg);
}

.emb.is-muted .emb__face {
  filter: grayscale(0.85);
  opacity: 0.75;
}

.emb--sm .emb__face::after {
  display: none;
}

@media (prefers-reduced-motion: reduce) {
  .emb__face::after {
    animation: none;
    display: none;
  }
}
</style>

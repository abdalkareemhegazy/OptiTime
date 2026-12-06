<template>
  <span
    class="oemb"
    :class="[`oemb--${size}`, { 'is-muted': muted, 'is-lifted': lifted }]"
    :style="{ '--tone': color }"
    aria-hidden="true"
  >
    <span class="oemb__plate"></span>
    <span class="oemb__face">
      <img v-if="icon" class="oemb__img" :src="icon" alt="" />
      <i v-else-if="fallbackIcon" :class="[fallbackIcon, 'oemb__icon']"></i>
      <span v-else class="oemb__initials">{{ initials }}</span>
    </span>
  </span>
</template>

<script setup>
/**
 * A faculty's or department's badge: its own uploaded icon when it has one,
 * otherwise an icon or its initials on a tile in the faculty's colour.
 */
defineProps({
  color: { type: String, required: true },
  icon: { type: String, default: '' },
  initials: { type: String, default: '' },
  fallbackIcon: { type: String, default: '' },
  size: { type: String, default: 'md' }, // sm | md | lg
  muted: { type: Boolean, default: false },
  lifted: { type: Boolean, default: false },
})
</script>

<style scoped>
.oemb {
  --s: 48px;
  position: relative;
  display: inline-grid;
  place-items: center;
  flex-shrink: 0;
  width: var(--s);
  height: var(--s);
}

.oemb--sm {
  --s: 34px;
}

.oemb--lg {
  --s: 72px;
}

.oemb__plate,
.oemb__face {
  position: absolute;
  inset: 0;
  border-radius: 30%;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    filter var(--ot-d-base) var(--ot-ease);
}

.oemb__plate {
  background: color-mix(in srgb, var(--tone) 32%, transparent);
}

.oemb__face {
  display: grid;
  place-items: center;
  overflow: hidden;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.4), transparent 55%),
    linear-gradient(
      150deg,
      color-mix(in srgb, var(--tone) 74%, #fff) 0%,
      var(--tone) 50%,
      color-mix(in srgb, var(--tone) 72%, #000) 100%
    );
  color: #fff;
  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.34),
    0 8px 18px -10px color-mix(in srgb, var(--tone) 80%, transparent);
}

/* An uploaded icon sits on the tile with room to breathe. */
.oemb__img {
  width: 64%;
  height: 64%;
  object-fit: contain;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.25));
}

.oemb__icon {
  font-size: calc(var(--s) * 0.4);
}

.oemb__initials {
  font-size: calc(var(--s) * 0.34);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1;
}

.oemb.is-lifted .oemb__plate {
  transform: translate3d(calc(var(--s) * 0.14), calc(var(--s) * 0.12), 0) rotate(10deg);
}

html[dir='rtl'] .oemb.is-lifted .oemb__plate {
  transform: translate3d(calc(var(--s) * -0.14), calc(var(--s) * 0.12), 0) rotate(-10deg);
}

.oemb.is-muted .oemb__face {
  filter: grayscale(0.85);
  opacity: 0.75;
}
</style>

<template>
  <span
    class="uav"
    :class="[`uav--${size}`, { 'is-off': !active }]"
    :style="{ '--tone': color }"
    aria-hidden="true"
  >
    <img v-if="avatar" class="uav__img" :src="avatar" alt="" />
    <span v-else class="uav__initials">{{ initials }}</span>
    <span v-if="showStatus" class="uav__dot"></span>
  </span>
</template>

<script setup>
/** An account's picture, or its initials on a tile in its role's colour. */
defineProps({
  initials: { type: String, default: '?' },
  avatar: { type: String, default: '' },
  color: { type: String, required: true },
  active: { type: Boolean, default: true },
  showStatus: { type: Boolean, default: false },
  size: { type: String, default: 'md' }, // sm | md | lg
})
</script>

<style scoped>
.uav {
  --s: 44px;
  position: relative;
  display: inline-grid;
  place-items: center;
  flex-shrink: 0;
  width: var(--s);
  height: var(--s);
  border-radius: 34%;
  overflow: visible;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.38), transparent 55%),
    linear-gradient(
      150deg,
      color-mix(in srgb, var(--tone) 74%, #fff) 0%,
      var(--tone) 52%,
      color-mix(in srgb, var(--tone) 72%, #000) 100%
    );
  color: #fff;
  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.32),
    0 6px 16px -8px color-mix(in srgb, var(--tone) 80%, transparent);
  transition: filter var(--ot-d-base) var(--ot-ease);
}

.uav--sm {
  --s: 32px;
}

.uav--lg {
  --s: 72px;
}

.uav__img {
  width: 100%;
  height: 100%;
  border-radius: inherit;
  object-fit: cover;
}

.uav__initials {
  font-size: calc(var(--s) * 0.36);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  line-height: 1;
}

/* A green dot while the account can sign in, grey once it is switched off. */
.uav__dot {
  position: absolute;
  right: -2px;
  bottom: -2px;
  width: calc(var(--s) * 0.28);
  height: calc(var(--s) * 0.28);
  border-radius: 50%;
  border: 2px solid var(--ot-surface);
  background: var(--ot-emerald);
}

html[dir='rtl'] .uav__dot {
  right: auto;
  left: -2px;
}

.uav.is-off {
  filter: grayscale(0.85);
}

.uav.is-off .uav__dot {
  background: var(--ot-text-faint);
  filter: none;
}
</style>

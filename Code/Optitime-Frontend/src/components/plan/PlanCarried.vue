<template>
  <Teleport to="body">
    <div
      class="plan-carried plan-inks"
      :style="{ transform: `translate3d(${point.x}px, ${point.y}px, 0) rotate(1.5deg)` }"
    >
      <slot />
      <span v-if="where" class="plan-carried__where">{{ where }}</span>
    </div>
  </Teleport>
</template>

<script setup>
/** What the hand carries over the page (the slot), and under it where it would be put if it were let go now. */
defineProps({
  /** @type {import('vue').PropType<{ x: number, y: number }>} */
  point: { type: Object, required: true },
  where: { type: String, default: '' },
})
</script>

<style scoped>
.plan-carried {
  position: fixed;
  inset-block-start: 0;
  left: 0;
  z-index: 1100;
  display: grid;
  justify-items: center;
  gap: var(--ot-s-2);
  pointer-events: none;
}

.plan-carried > :deep(:first-child) {
  border-radius: var(--ot-r-xs);
  opacity: 1;
  box-shadow: var(--ot-shadow-lg);
}

/* What has no shape of its own there: its mark and its name on a slip. */
.plan-carried > :deep(.plan-slip) {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  padding: var(--ot-s-2) var(--ot-s-4);
  border: 1px solid var(--ot-brand-600);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.plan-carried__where {
  padding: var(--ot-s-half) var(--ot-s-3);
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-700);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-on-brand);
  white-space: nowrap;
}
</style>

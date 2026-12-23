<template>
  <div class="legend">
    <p class="legend__hint">
      <i class="bi bi-hand-index" aria-hidden="true"></i>
      <span>{{ hint }}</span>
    </p>
    <div v-if="windows.length" class="legend__key" role="group" :aria-label="label">
      <ul>
        <li v-for="one in windows" :key="one.label">
          <PlanWindow :state="one.state" :use="one.use" />
          {{ one.label }}
        </li>
      </ul>
      <ul v-if="marks.length">
        <li v-for="one in marks" :key="one.label">
          <i :class="one.icon" aria-hidden="true"></i>
          {{ one.label }}
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import PlanWindow from '@/components/plan/PlanWindow.vue'

/**
 * Over a drawing: what a press on it does, what a room's ink and its light
 * mean, and the marks of what is in sight.
 */
defineProps({
  hint: { type: String, required: true },
  /** What the key is called. */
  label: { type: String, default: '' },
  /** @type {import('vue').PropType<Array<{ state: string, use?: number, label: string }>>} */
  windows: { type: Array, default: () => [] },
  /** @type {import('vue').PropType<Array<{ icon: string, label: string }>>} */
  marks: { type: Array, default: () => [] },
})
</script>

<style scoped>
.legend {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--ot-s-2) var(--ot-s-6);
}

.legend__hint {
  display: flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.legend__key {
  --win: var(--ot-s-4);

  display: grid;
  gap: var(--ot-s-1);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.legend__key ul {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-4);
  margin: 0;
  padding: 0;
  list-style: none;
}

.legend__key li {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
}

.legend__key i {
  color: var(--ot-brand-500);
}
</style>

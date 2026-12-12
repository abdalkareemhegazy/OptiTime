<template>
  <dl class="tots">
    <div v-for="item in items" :key="item.key" class="tot" :class="{ 'is-warn': item.warn }">
      <dt class="tot__label">{{ item.label }}</dt>
      <dd class="tot__value" :class="{ 'is-text': item.text }">
        <span dir="ltr">{{ item.value }}</span>
        <small v-if="item.hint">{{ item.hint }}</small>
      </dd>
    </div>
  </dl>
</template>

<script setup>
/**
 * The headline figures above a reading.
 *
 * Every report needs the same strip, so it is one component rather than six
 * near-identical definition lists that drift apart.
 */
defineProps({
  /** `{ key, label, value, hint?, warn?, text? }` — value already formatted. */
  items: { type: Array, default: () => [] },
})
</script>

<style scoped>
.tots {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(clamp(140px, 22%, 200px), 1fr));
  gap: 0;
  margin: 0;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  overflow: hidden;
}

.tot {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  padding: 13px 16px;
  border-inline-start: 1px solid var(--ot-border-soft);
}

.tot:first-child {
  border-inline-start: none;
}

.tot.is-warn {
  background: color-mix(in srgb, var(--ot-amber) 7%, transparent);
}

.tot__label {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.tot__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.tot.is-warn .tot__value {
  color: #92400e;
}

/* A sentence, not a figure: set at reading size so one long cell does not
   stretch the whole strip taller than the numbers beside it. */
.tot__value.is-text {
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-snug);
}

.tot__value small {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: normal;
}

@media (max-width: 720px) {
  .tots {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .tot {
    border-inline-start: none;
    border-top: 1px solid var(--ot-border-soft);
  }

  .tot:nth-child(even) {
    border-inline-start: 1px solid var(--ot-border-soft);
  }

  .tot:nth-child(-n + 2) {
    border-top: none;
  }
}
</style>

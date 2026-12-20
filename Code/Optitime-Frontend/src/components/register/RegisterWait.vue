<template>
  <div class="wait" aria-busy="true">
    <div v-for="n in rows" :key="n" class="wait__row" :style="{ '--i': n }">
      <span class="ot-skeleton wait__code"></span>
      <span class="wait__lines">
        <span class="ot-skeleton" :style="{ '--w': `${45 + ((n * 37) % 40)}%` }"></span>
        <span class="ot-skeleton wait__meta"></span>
      </span>
      <span class="ot-skeleton wait__badge"></span>
    </div>
  </div>
</template>

<script setup>
/** A register while it loads: rows the shape of what comes. */
defineProps({ rows: { type: Number, default: 8 } })
</script>

<style scoped>
.wait {
  display: grid;
}

.wait__row {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ot-s-4);
  padding: var(--ot-s-4) var(--ot-s-5);
  animation: ot-fade var(--ot-d-slow) var(--ot-ease) both;
  animation-delay: calc(min(var(--i), 8) * var(--ot-stagger));
}

.wait__row + .wait__row {
  border-block-start: 1px solid var(--ot-border-soft);
}

.wait__code {
  --w: var(--ot-s-16);
  --h: var(--ot-s-5);
}

.wait__lines {
  display: grid;
  gap: var(--ot-s-2);
}

.wait__meta {
  --w: 30%;
  --h: var(--ot-s-2);
}

.wait__badge {
  --w: var(--ot-s-20);
  --h: var(--ot-s-5);

  border-radius: var(--ot-r-pill);
}
</style>

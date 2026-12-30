<template>
  <span class="share" aria-hidden="true">
    <span
      v-for="part in parts.filter((one) => one.count)"
      :key="part.key"
      :style="{ '--share': part.count, '--ink': part.ink }"
    ></span>
  </span>
</template>

<script setup>
/** How some units are shared among a few things, as one line: the words beside it say it too. */
defineProps({
  /** @type {import('vue').PropType<Array<{ key: string, count: number, ink: string }>>} */
  parts: { type: Array, required: true },
})
</script>

<style scoped>
.share {
  display: flex;
  gap: var(--ot-s-half);
  inline-size: 100%;
  block-size: var(--thick, var(--ot-s-1));
}

/* One of a thousand is still seen. */
.share > span {
  flex: var(--share) 0 0;
  min-inline-size: var(--ot-s-1);
  border-radius: var(--ot-r-pill);
  background: var(--ink);
  transition: flex-grow var(--ot-d-slow) var(--ot-ease-out);
}
</style>

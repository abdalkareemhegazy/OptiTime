<template>
  <header class="title">
    <i :class="icon" aria-hidden="true"></i>
    <div class="title__words">
      <h3 class="title__name">
        {{ name }}
        <span v-if="code" class="ot-code" dir="ltr">{{ code }}</span>
        <slot name="badge" />
      </h3>
      <p class="title__facts">{{ facts }}</p>
    </div>
    <div v-if="$slots.default" class="title__acts ot-presses"><slot /></div>
  </header>
</template>

<script setup>
/** The name of a campus, a building or a store on a drawing, what it holds, and what may be done there. */
defineProps({
  icon: { type: String, required: true },
  name: { type: String, required: true },
  code: { type: String, default: '' },
  facts: { type: String, default: '' },
})
</script>

<style scoped>
.title {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--ot-s-2) var(--ot-s-3);
}

.title > i {
  font-size: var(--ot-t-lg);
  line-height: var(--ot-lh-snug);
  color: var(--ot-brand-500);
}

.title__words {
  flex: 1 1 14rem;
  min-inline-size: 0;
}

.title__name {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.title__facts {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>

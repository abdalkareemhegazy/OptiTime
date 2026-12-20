<template>
  <header class="head">
    <span class="ot-row__mark" aria-hidden="true"><i :class="icon"></i></span>
    <div class="head__words">
      <h3 class="head__title"><slot name="title" /></h3>
      <p class="head__facts"><slot /></p>
    </div>
    <slot name="end" />
  </header>
</template>

<script setup>
/** What the card at the foot of a list or a drawing speaks of: its mark, its name, and a line of it. */
defineProps({ icon: { type: String, required: true } })
</script>

<style scoped>
.head {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-3);
}

.head > .ot-row__mark {
  flex: none;
}

.head__words {
  flex: 1;
  min-inline-size: 0;
}

.head__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.head__facts {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>

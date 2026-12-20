<template>
  <header class="ot-page-head head">
    <div class="head__top">
      <p class="head__line"><slot name="line" /></p>
      <slot name="actions" />
    </div>

    <div v-if="answer" :key="answer.key" class="head__answer" :class="`is-${answer.tone}`">
      <span class="head__mark" aria-hidden="true"><i :class="answer.icon"></i></span>
      <div class="head__words">
        <h2 class="head__title">{{ answer.title }}</h2>
        <p class="head__text">{{ answer.text }}</p>
        <slot name="press" />
      </div>
    </div>
    <div v-else class="head__answer" aria-hidden="true">
      <span class="ot-skeleton head__wait-mark"></span>
      <div class="head__words">
        <span class="ot-skeleton head__wait-title"></span>
        <span class="ot-skeleton head__wait-text"></span>
      </div>
    </div>

    <slot />
  </header>
</template>

<script setup>
/**
 * The head of a page that keeps a register: a line of what it is of and its
 * one main press, then the answer the page is opened for, in a sentence with
 * its colour, and a press under it when the answer is seen elsewhere
 * (`press`). The figures and what holds anything back are its slot.
 */
defineProps({
  /**
   * The answer, or nothing while it loads: `ready` all is well, `held`
   * something needs somebody, `quiet` there is nothing to judge yet.
   *
   * @type {{ key: string, tone: 'ready'|'held'|'quiet', icon: string, title: string, text: string } | null}
   */
  answer: { type: Object, default: null },
})
</script>

<style scoped>
.head {
  gap: var(--ot-s-5);
  padding-block: var(--ot-s-6);
}

.head__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
}

.head__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
  min-inline-size: 0;
  max-inline-size: 100%;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
}

.head__line > :deep(i) {
  color: var(--ot-brand-500);
}

/* Words longer than the line wrap beside its icon, not under it. */
.head__line > :deep(span:not([class])) {
  flex: 1 1 0;
  min-inline-size: 12em;
}

/* What the line is of, in its words or beside them. */
.head__line :deep(b) {
  font-weight: 600;
  color: var(--ot-text);
}

/* ---- The answer: a mark in its colour, and what it means ---- */

.head__answer {
  --tone: var(--ot-success);

  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: var(--ot-s-4);
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) both;
}

.head__answer.is-held {
  --tone: var(--ot-danger);
}

.head__answer.is-quiet {
  --tone: var(--ot-brand-500);
}

.head__mark {
  display: grid;
  place-items: center;
  inline-size: var(--ot-control-lg);
  block-size: var(--ot-control-lg);
  border-radius: 50%;
  background: color-mix(in srgb, var(--tone) 12%, var(--ot-surface));
  font-size: var(--ot-t-lg);
  color: var(--tone);
  box-shadow:
    inset 0 0 0 1px color-mix(in srgb, var(--tone) 40%, transparent),
    0 0 0 var(--ot-s-1) var(--ot-surface),
    0 0 0 calc(var(--ot-s-1) + 1px) color-mix(in srgb, var(--tone) 25%, transparent);
  animation: ot-stamp var(--ot-d-scene) var(--ot-ease-spring) both;
}

.head__words {
  display: grid;
  gap: var(--ot-s-1);
  min-inline-size: 0;
}

.head__title {
  margin: 0;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-xl);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
  text-wrap: balance;
}

.head__text {
  max-inline-size: 72ch;
  margin: 0;
  color: var(--ot-text-muted);
  text-wrap: pretty;
}

/* ---- While it loads ---- */

.head__wait-mark {
  --w: var(--ot-control-lg);
  --h: var(--ot-control-lg);

  border-radius: 50%;
}

.head__wait-title {
  --w: min(420px, 70%);
  --h: var(--ot-s-6);
}

.head__wait-text {
  --w: min(560px, 90%);
}

@media (max-width: 640px) {
  .head {
    gap: var(--ot-s-4);
  }

  .head__answer {
    align-items: start;
    gap: var(--ot-s-3);
  }

  .head__title {
    font-size: var(--ot-t-lg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .head__line,
  .head__answer,
  .head__mark {
    animation: none;
  }
}
</style>

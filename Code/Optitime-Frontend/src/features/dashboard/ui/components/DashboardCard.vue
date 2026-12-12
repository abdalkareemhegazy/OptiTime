<template>
  <section class="card" :style="{ '--i': index }">
    <header v-if="title" class="card__head">
      <div class="card__titles">
        <h2 class="card__title">
          <span v-if="icon" class="card__icon"><i :class="icon" aria-hidden="true"></i></span>
          {{ title }}
        </h2>
        <p v-if="subtitle" class="card__subtitle">{{ subtitle }}</p>
      </div>
      <slot name="action" />
    </header>

    <div class="card__body">
      <slot />
    </div>
  </section>
</template>

<script setup>
defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  icon: { type: String, default: '' },
  /** Drives the staggered entrance across the grid. */
  index: { type: Number, default: 0 },
})
</script>

<style scoped>
.card {
  position: relative;
  display: flex;
  flex-direction: column;
  padding: clamp(16px, 1.6vw, 24px);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: card-rise 700ms var(--ot-ease-out) both calc(var(--i) * 80ms);
}

.card:hover {
  transform: translateY(-3px);
  border-color: var(--ot-border-strong);
  box-shadow: var(--ot-shadow-md);
}

/* Accent hairline that draws in on hover. */
.card::after {
  content: '';
  position: absolute;
  top: 0;
  inset-inline-start: 0;
  width: 100%;
  height: 2px;
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
  transform: scaleX(0);
  transform-origin: left center;
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

html[dir='rtl'] .card::after {
  transform-origin: right center;
}

.card:hover::after {
  transform: scaleX(1);
}

@keyframes card-rise {
  0% {
    opacity: 0;
    transform: translateY(18px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.card__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--ot-s-3);
  margin-bottom: var(--ot-s-5);
}

.card__titles {
  min-width: 0;
}

.card__title {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.card__icon {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  flex-shrink: 0;
  border-radius: 9px;
  background: rgba(109, 94, 252, 0.1);
  color: var(--ot-brand-600);
  font-size: 14px;
}

.card__subtitle {
  margin: 4px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.card__body {
  flex: 1;
  min-height: 0;
}

@media (prefers-reduced-motion: reduce) {
  .card {
    animation: none;
  }

  .card:hover {
    transform: none;
  }
}
</style>

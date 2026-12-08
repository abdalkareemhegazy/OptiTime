<template>
  <div class="empty" role="status">
    <div class="empty__art" aria-hidden="true">
      <span class="empty__wave"></span>
      <span class="empty__wave empty__wave--late"></span>
      <span class="empty__orbit">
        <span class="empty__spark"></span>
        <span class="empty__spark empty__spark--b"></span>
        <span class="empty__spark empty__spark--c"></span>
      </span>
      <span class="empty__core">
        <i :class="icon"></i>
      </span>
    </div>
    <h2 class="empty__title">{{ title }}</h2>
    <p class="empty__text">{{ text }}</p>
    <slot />
  </div>
</template>

<script setup>
defineProps({
  icon: { type: String, default: 'bi bi-bell' },
  title: { type: String, required: true },
  text: { type: String, default: '' },
})
</script>

<style scoped>
.empty {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: clamp(36px, 6vw, 64px) 24px;
  text-align: center;
  animation: empty-in 700ms var(--ot-ease-out) both;
}

@keyframes empty-in {
  0% {
    opacity: 0;
    transform: translateY(14px) scale(0.98);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

/* ---- Illustration: a floating glyph with waves and orbiting sparks ------ */

.empty__art {
  position: relative;
  display: grid;
  place-items: center;
  width: 148px;
  height: 148px;
  margin-bottom: 10px;
}

.empty__wave {
  position: absolute;
  inset: 22px;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--ot-brand-500) 35%, transparent);
  animation: wave 3.2s var(--ot-ease-out) infinite;
}

.empty__wave--late {
  animation-delay: 1.6s;
}

@keyframes wave {
  0% {
    transform: scale(0.7);
    opacity: 0.9;
  }
  100% {
    transform: scale(1.45);
    opacity: 0;
  }
}

.empty__orbit {
  position: absolute;
  inset: 8px;
  animation: orbit 9s linear infinite;
}

@keyframes orbit {
  to {
    transform: rotate(360deg);
  }
}

.empty__spark {
  position: absolute;
  top: 0;
  left: 50%;
  width: 9px;
  height: 9px;
  margin-left: -4.5px;
  border-radius: 50%;
  background: var(--ot-cyan);
  box-shadow: 0 0 12px var(--ot-cyan);
}

.empty__spark--b {
  top: auto;
  bottom: 14%;
  left: 8%;
  width: 7px;
  height: 7px;
  background: var(--ot-pink);
  box-shadow: 0 0 12px var(--ot-pink);
}

.empty__spark--c {
  top: 30%;
  left: auto;
  right: 0;
  width: 6px;
  height: 6px;
  background: var(--ot-amber);
  box-shadow: 0 0 12px var(--ot-amber);
}

.empty__core {
  position: relative;
  display: grid;
  place-items: center;
  width: 84px;
  height: 84px;
  border-radius: 50%;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 34px;
  box-shadow:
    0 18px 40px -12px rgba(76, 64, 196, 0.6),
    inset 0 2px 0 rgba(255, 255, 255, 0.25);
  animation: float 4s var(--ot-ease) infinite;
}

@keyframes float {
  0%,
  100% {
    transform: translateY(0) rotate(0);
  }
  50% {
    transform: translateY(-8px) rotate(-6deg);
  }
}

.empty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.empty__text {
  max-width: 360px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>

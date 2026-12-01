<template>
  <div ref="root" class="auth" @pointermove="onPointerMove" @pointerleave="resetPointer">
    <AuthBackdrop />

    <div class="auth__grid">
      <AuthBrandPanel class="auth__brand" />

      <main class="auth__panel">
        <span class="auth__spotlight" aria-hidden="true"></span>

        <header class="auth__bar">
          <div class="auth__lockup">
            <span class="auth__mark">
              <i class="bi bi-clock-history"></i>
              <span class="auth__mark-ring"></span>
            </span>
            <span class="auth__mark-name">{{ t('common.appName') }}</span>
          </div>
          <LocaleToggle />
        </header>

        <ScheduleBoardAnim class="auth__mobile-board" />

        <div class="auth__form">
          <slot />
        </div>

        <p class="auth__footer">{{ t('pages.login.footer') }}</p>
      </main>
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AuthBackdrop from './AuthBackdrop.vue'
import AuthBrandPanel from './AuthBrandPanel.vue'
import LocaleToggle from './LocaleToggle.vue'
import ScheduleBoardAnim from './ScheduleBoardAnim.vue'

const { t } = useI18n()
const root = ref(null)

let frame = null
const allowParallax =
  typeof window !== 'undefined' &&
  window.matchMedia?.('(pointer: fine)').matches &&
  !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

/**
 * Publishes normalised pointer offsets (-1..1) as CSS variables so the
 * backdrop and board can react without each binding its own listener.
 * Skipped entirely on touch, where there is no hover to track.
 */
function onPointerMove(event) {
  if (!allowParallax || !root.value || frame) return

  frame = window.requestAnimationFrame(() => {
    frame = null
    const el = root.value
    if (!el) return

    const rect = el.getBoundingClientRect()
    const x = (event.clientX - rect.left) / rect.width - 0.5
    const y = (event.clientY - rect.top) / rect.height - 0.5
    el.style.setProperty('--auth-px', (x * 2).toFixed(3))
    el.style.setProperty('--auth-py', (y * 2).toFixed(3))
  })
}

function resetPointer() {
  if (!root.value) return
  root.value.style.setProperty('--auth-px', '0')
  root.value.style.setProperty('--auth-py', '0')
}

onBeforeUnmount(() => {
  if (frame) window.cancelAnimationFrame(frame)
})
</script>

<style scoped>
.auth {
  --auth-px: 0;
  --auth-py: 0;

  position: relative;
  height: 100vh;
  height: 100dvh;
  overflow: hidden;
  background: var(--ot-bg);
  color: var(--ot-text);
  -webkit-tap-highlight-color: transparent;
}

.auth__grid {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
  height: 100%;
}

.auth__brand {
  min-height: 0;
}

/* ---- Form column -------------------------------------------------------
   Transparent: the canvas runs edge to edge and the form floats on it. */

.auth__panel {
  position: relative;
  z-index: 2;
  display: flex;
  flex-direction: column;
  gap: clamp(10px, 1.6vh, 20px);
  padding: clamp(20px, 3vw, 52px);
  padding-top: max(clamp(20px, 3vw, 52px), env(safe-area-inset-top));
  padding-bottom: max(clamp(20px, 3vw, 52px), env(safe-area-inset-bottom));
  min-height: 0;
  overflow: hidden;
}

/* A soft pool of light lifts the form off the canvas without a hard edge. */
.auth__spotlight {
  position: absolute;
  inset: 0;
  pointer-events: none;
  background: radial-gradient(
    58% 46% at 50% 48%,
    rgba(255, 255, 255, 0.92) 0%,
    rgba(255, 255, 255, 0.66) 42%,
    rgba(255, 255, 255, 0) 72%
  );
  animation: spotlight-breathe 9s var(--ot-ease) infinite alternate;
}

@keyframes spotlight-breathe {
  0% {
    transform: scale(1);
    opacity: 0.92;
  }
  100% {
    transform: scale(1.06);
    opacity: 1;
  }
}

.auth__bar {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-4);
  flex-shrink: 0;
  animation: shell-rise 640ms var(--ot-ease-out) both 120ms;
}

.auth__lockup {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.auth__mark {
  position: relative;
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 12px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 15px;
  box-shadow: var(--ot-shadow-glow-soft);
}

.auth__mark-ring {
  position: absolute;
  inset: -4px;
  border-radius: 15px;
  border: 1.5px solid var(--ot-brand-400);
  opacity: 0.35;
  animation: mark-ring 3.4s var(--ot-ease) infinite;
}

@keyframes mark-ring {
  0%,
  100% {
    transform: scale(1);
    opacity: 0.35;
  }
  50% {
    transform: scale(1.14);
    opacity: 0;
  }
}

.auth__mark-name {
  font-size: var(--ot-t-base);
  font-weight: 800;
  letter-spacing: -0.02em;
}

/* The lockup duplicates the brand panel on wide screens. */
@media (min-width: 981px) {
  .auth__lockup {
    display: none;
  }

  .auth__bar {
    justify-content: flex-end;
  }
}

/* ---- Mobile board -------------------------------------------------------
   Hidden by default; the brand panel owns the animation on wide screens.
   Only appears on one-column layouts that have the height to spare. */

.auth__panel .auth__mobile-board {
  display: none;
}

/* ---- Form --------------------------------------------------------------- */

.auth__form {
  position: relative;
  z-index: 1;
  flex: 1;
  min-height: 0;
  display: flex;
  flex-direction: column;
  justify-content: center;
  width: 100%;
  max-width: 400px;
  margin: 0 auto;
  animation: form-in 760ms var(--ot-ease-out) both 180ms;
}

@keyframes form-in {
  0% {
    opacity: 0;
    transform: translateY(20px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.auth__footer {
  position: relative;
  z-index: 1;
  margin: 0;
  flex-shrink: 0;
  text-align: center;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  animation: shell-rise 640ms var(--ot-ease-out) both 700ms;
}

@keyframes shell-rise {
  0% {
    opacity: 0;
    transform: translateY(12px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

/* ---- Responsive ---------------------------------------------------------- */

@media (max-width: 1180px) {
  .auth__grid {
    grid-template-columns: minmax(0, 1fr) minmax(0, 430px);
  }
}

/* Tablet and below: one column, canvas stays visible behind everything. */
@media (max-width: 980px) {
  .auth__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .auth__brand {
    display: none;
  }

  .auth__panel {
    justify-content: center;
    gap: clamp(14px, 2.4vh, 26px);
  }

  .auth__spotlight {
    background: radial-gradient(
      86% 40% at 50% 50%,
      rgba(255, 255, 255, 0.92) 0%,
      rgba(255, 255, 255, 0.6) 46%,
      rgba(255, 255, 255, 0) 76%
    );
  }

  .auth__form {
    flex: 0 1 auto;
    max-width: 420px;
  }

  .auth__mark {
    width: 40px;
    height: 40px;
    font-size: 17px;
  }

  .auth__mark-name {
    font-size: var(--ot-t-md);
  }
}

/* One column with height to spare: bring the animation back above the form. */
@media (max-width: 980px) and (min-height: 760px) {
  /* Scoped through the panel so these win over the component's own
     .board rules regardless of stylesheet order. */
  .auth__panel .auth__mobile-board {
    display: flex;
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 420px;
    margin: 0 auto;
    flex-shrink: 0;
    --row-h: clamp(22px, 2.6vh, 30px);
  }
}

/* Phones: centre the lockup above the form, give it room to breathe. */
@media (max-width: 560px) {
  .auth__panel {
    padding-inline: 20px;
    gap: 18px;
  }

  .auth__bar {
    flex-direction: column;
    gap: 14px;
  }

  .auth__lockup {
    gap: 10px;
  }
}

/* Short viewports: drop the least essential row before anything scrolls. */
@media (max-height: 700px) {
  .auth__footer {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .auth__form,
  .auth__bar,
  .auth__footer,
  .auth__spotlight,
  .auth__mark-ring {
    animation: none;
  }
}
</style>

<template>
  <section
    :id="anchor"
    class="card"
    :class="{ 'is-in': revealed, 'is-dirty': dirty }"
    :aria-labelledby="`${anchor}-title`"
  >
    <span class="card__accent" aria-hidden="true"></span>

    <header class="card__head">
      <i :class="[icon, 'card__glyph']" aria-hidden="true"></i>
      <div class="card__heading">
        <h2 :id="`${anchor}-title`" class="card__title">{{ title }}</h2>
        <p v-if="description" class="card__desc">{{ description }}</p>
      </div>
    </header>

    <div class="card__rows">
      <slot />
    </div>

    <footer class="card__foot" :class="{ 'is-dirty': dirty, 'is-saved': saved && !dirty }">
      <div class="card__status" role="status" aria-live="polite">
        <transition name="foot" mode="out-in">
          <span v-if="dirty" key="dirty" class="card__state card__state--dirty">
            <span class="card__dot" aria-hidden="true"></span>
            {{ t('pages.userSettings.save.pending') }}
          </span>
          <span v-else-if="saved" key="saved" class="card__state card__state--saved">
            <svg class="card__check" viewBox="0 0 20 20" aria-hidden="true">
              <circle cx="10" cy="10" r="9" />
              <path d="M6 10.4l2.6 2.6L14.2 7.4" />
            </svg>
            {{ savedLabel || t('pages.userSettings.save.saved') }}
          </span>
          <span v-else key="note" class="card__state">
            <i v-if="noteIcon" :class="noteIcon" aria-hidden="true"></i>
            {{ note }}
          </span>
        </transition>
      </div>

      <transition name="foot" mode="out-in">
        <div v-if="dirty" key="dirty" class="card__actions">
          <AppActionButton :disabled="saving" variant="quiet" @click="$emit('discard')">
            {{ t('pages.userSettings.save.discard') }}
          </AppActionButton>
          <AppActionButton
            :disabled="saveDisabled"
            icon="bi bi-check2"
            :loading="saving"
            variant="primary"
            @click="$emit('save')"
          >
            {{
              saving ? t('pages.userSettings.save.saving') : t('pages.userSettings.save.saveAll')
            }}
          </AppActionButton>
        </div>
        <div v-else-if="$slots.actions" key="actions" class="card__actions">
          <slot name="actions" />
        </div>
      </transition>
    </footer>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'

defineProps({
  /** Stable id used for the heading and in-page navigation. */
  anchor: { type: String, required: true },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  icon: { type: String, required: true },
  note: { type: String, default: '' },
  noteIcon: { type: String, default: '' },
  revealed: { type: Boolean, default: false },
  dirty: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
  saved: { type: Boolean, default: false },
  savedLabel: { type: String, default: '' },
  saveDisabled: { type: Boolean, default: false },
})

defineEmits(['save', 'discard'])

const { t } = useI18n()
</script>

<style scoped>
.card {
  position: relative;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  scroll-margin-top: 18px;
  opacity: 0;
  transition:
    border-color var(--ot-d-slow) var(--ot-ease),
    box-shadow var(--ot-d-slow) var(--ot-ease);
}

/* --reveal-delay is set by the page so cards revealed together cascade. */
.card.is-in {
  animation: card-in 780ms var(--ot-ease-out) var(--reveal-delay, 0ms) both;
}

@keyframes card-in {
  0% {
    opacity: 0;
    transform: translateY(26px) scale(0.985);
    filter: blur(6px);
  }
  60% {
    filter: blur(0);
  }
  100% {
    opacity: 1;
    transform: none;
    filter: none;
  }
}

.card.is-dirty {
  border-color: color-mix(in srgb, var(--ot-amber) 50%, var(--ot-border));
  box-shadow:
    var(--ot-shadow-md),
    0 0 0 4px color-mix(in srgb, var(--ot-amber) 12%, transparent);
}

/* ---- Accent: a gradient hairline that draws in along the top edge ------- */

.card__accent {
  position: absolute;
  top: -1px;
  inset-inline: 26px;
  height: 2px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(
    90deg,
    transparent,
    var(--ot-brand-500),
    var(--ot-violet),
    var(--ot-cyan),
    transparent
  );
  transform: scaleX(0);
  opacity: 0;
}

.card.is-in .card__accent {
  animation: accent-draw 1200ms var(--ot-ease-out) calc(var(--reveal-delay, 0ms) + 220ms) both;
}

@keyframes accent-draw {
  0% {
    transform: scaleX(0);
    opacity: 0;
  }
  40% {
    opacity: 1;
  }
  100% {
    transform: scaleX(1);
    opacity: 0.75;
  }
}

.card.is-dirty .card__accent {
  background: linear-gradient(90deg, transparent, var(--ot-amber), #fb923c, transparent);
}

/* ---- Head ------------------------------------------------------------------ */

.card__head {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 22px 26px 18px;
  border-bottom: 1px solid var(--ot-border-soft);
}

/* A bare gradient glyph rather than an icon inside another box. */
.card__glyph {
  flex-shrink: 0;
  margin-top: 1px;
  font-size: 20px;
  line-height: 1;
  background: linear-gradient(140deg, var(--ot-brand-500), var(--ot-violet));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.card.is-in .card__glyph {
  animation: glyph-in 700ms var(--ot-ease-spring) calc(var(--reveal-delay, 0ms) + 180ms) both;
}

@keyframes glyph-in {
  0% {
    opacity: 0;
    transform: scale(0.4) rotate(-40deg);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.card__heading {
  min-width: 0;
}

.card__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.card__desc {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

/* ---- Rows: staggered in once the card is revealed ------------------------ */

.card__rows {
  container: srows / inline-size;
}

.card.is-in .card__rows > :deep(*) {
  animation: row-in 620ms var(--ot-ease-out) both;
  animation-delay: calc(var(--reveal-delay, 0ms) + 200ms + var(--r, 0) * 65ms);
}

@keyframes row-in {
  0% {
    opacity: 0;
    transform: translateY(12px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

/* ---- Footer ---------------------------------------------------------------- */

.card__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px 16px;
  min-height: 64px;
  padding: 12px 26px;
  border-top: 1px solid var(--ot-border-soft);
  border-radius: 0 0 calc(var(--ot-r-lg) - 1px) calc(var(--ot-r-lg) - 1px);
  background: var(--ot-surface-2);
  transition:
    background var(--ot-d-slow) var(--ot-ease),
    border-color var(--ot-d-slow) var(--ot-ease);
}

.card__foot.is-dirty {
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  border-top-color: color-mix(in srgb, var(--ot-amber) 30%, transparent);
}

.card__foot.is-saved {
  background: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
}

.card__status {
  min-width: 0;
}

.card__state {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.card__state--dirty {
  font-weight: 700;
  color: #b45309;
}

.card__state--saved {
  font-weight: 700;
  color: #047857;
}

.card__dot {
  position: relative;
  width: 8px;
  height: 8px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--ot-amber);
}

.card__dot::after {
  content: '';
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid var(--ot-amber);
  animation: dot-ping 1.6s var(--ot-ease-out) infinite;
}

@keyframes dot-ping {
  0% {
    transform: scale(0.5);
    opacity: 0.9;
  }
  100% {
    transform: scale(1.8);
    opacity: 0;
  }
}

/* The tick draws itself: circle first, then the check stroke. */
.card__check {
  width: 18px;
  height: 18px;
  flex-shrink: 0;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.card__check circle {
  stroke-dasharray: 57;
  stroke-dashoffset: 57;
  animation: draw 520ms var(--ot-ease-out) forwards;
}

.card__check path {
  stroke-dasharray: 14;
  stroke-dashoffset: 14;
  animation: draw 360ms var(--ot-ease-out) 380ms forwards;
}

@keyframes draw {
  to {
    stroke-dashoffset: 0;
  }
}

.card__actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.foot-enter-active,
.foot-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.foot-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.foot-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@media (max-width: 560px) {
  .card__head {
    padding: 18px 18px 14px;
  }

  .card__foot {
    flex-wrap: wrap;
    padding: 12px 18px;
  }

  .card__actions {
    width: 100%;
    justify-content: flex-end;
  }
}
</style>

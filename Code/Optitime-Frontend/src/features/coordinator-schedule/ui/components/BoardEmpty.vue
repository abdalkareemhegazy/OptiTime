<template>
  <div class="be" role="status">
    <div class="be__card">
      <div class="be__art" aria-hidden="true">
        <span class="be__ghost be__ghost--a"><b></b><i></i></span>
        <span class="be__ghost be__ghost--b"><b></b><i></i></span>
        <span class="be__ghost be__ghost--c"><b></b><i></i></span>
        <span class="be__spark be__spark--1"></span>
        <span class="be__spark be__spark--2"></span>
        <span class="be__spark be__spark--3"></span>
      </div>
      <h3 class="be__title">{{ t('pages.coordinatorWeeklySchedule.board.emptyTitle') }}</h3>
      <p class="be__text">{{ t('pages.coordinatorWeeklySchedule.board.emptyText') }}</p>
      <AppButton v-if="canGenerate" icon="bi bi-magic" variant="primary" @click="$emit('generate')">
        {{ t('pages.coordinatorWeeklySchedule.actions.generateFirst') }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'

defineProps({
  canGenerate: { type: Boolean, default: false },
})

defineEmits(['generate'])

const { t } = useI18n()
</script>

<style scoped>
/* The empty table stays in sight around it; the message is a card over its middle. */
.be {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: grid;
  place-items: center;
  padding: 24px;
  pointer-events: none;
}

.be__card {
  display: grid;
  justify-items: center;
  gap: 10px;
  width: min(420px, 100%);
  padding: 22px 26px 24px;
  border: 1px solid var(--ot-border);
  border-radius: 20px;
  background: var(--ot-surface);
  box-shadow:
    0 24px 48px -28px rgba(15, 23, 42, 0.35),
    0 2px 6px -2px rgba(15, 23, 42, 0.08);
  text-align: center;
  pointer-events: auto;
  animation: ot-rise 700ms var(--ot-ease-out) both;
}

/* Three session blocks drift in formation, waiting to be placed. */
.be__art {
  position: relative;
  width: 220px;
  height: 112px;
  margin-bottom: 4px;
}

.be__ghost {
  position: absolute;
  display: grid;
  gap: 6px;
  width: 110px;
  padding: 10px 12px;
  border-radius: 12px;
  background: hsl(var(--h) 92% 97%);
  border: 1px solid hsl(var(--h) 62% 86%);
  box-shadow: 0 14px 30px -16px hsl(var(--h) 60% 35% / 0.5);
  animation: bob 5s var(--ot-ease) infinite;
}

.be__ghost b,
.be__ghost i {
  display: block;
  height: 7px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 72% 62%);
}

.be__ghost i {
  width: 60%;
  height: 5px;
  background: hsl(var(--h) 40% 82%);
}

.be__ghost--a {
  --h: 248;
  top: 6px;
  inset-inline-start: 0;
  rotate: -8deg;
}

.be__ghost--b {
  --h: 326;
  top: 34px;
  inset-inline-start: 58px;
  z-index: 1;
  animation-delay: -1.6s;
}

.be__ghost--c {
  --h: 176;
  top: 2px;
  inset-inline-end: 0;
  rotate: 9deg;
  animation-delay: -3.2s;
}

@keyframes bob {
  0%,
  100% {
    translate: 0 0;
  }
  50% {
    translate: 0 -10px;
  }
}

.be__spark {
  position: absolute;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-amber);
  box-shadow: 0 0 12px var(--ot-amber);
  animation: twinkle 2.4s var(--ot-ease) infinite;
}

.be__spark--1 {
  top: -6px;
  inset-inline-start: 46%;
}

.be__spark--2 {
  bottom: 4px;
  inset-inline-start: 6%;
  background: var(--ot-cyan);
  box-shadow: 0 0 12px var(--ot-cyan);
  animation-delay: -0.8s;
}

.be__spark--3 {
  bottom: 14px;
  inset-inline-end: 4%;
  background: var(--ot-pink);
  box-shadow: 0 0 12px var(--ot-pink);
  animation-delay: -1.6s;
}

@keyframes twinkle {
  0%,
  100% {
    opacity: 0.2;
    transform: scale(0.6);
  }
  50% {
    opacity: 1;
    transform: scale(1.2);
  }
}

.be__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.be__text {
  max-width: 380px;
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>

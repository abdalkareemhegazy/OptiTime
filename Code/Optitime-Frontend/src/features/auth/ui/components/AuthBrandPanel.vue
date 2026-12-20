<template>
  <aside class="brand">
    <header class="brand__top" data-drift="4">
      <AuthLockup :institution="institution" :busy="busy" />
      <span class="ot-badge is-success">{{ t('pages.login.badge') }}</span>
    </header>

    <div class="brand__copy" data-drift="6">
      <p class="brand__title">{{ t('pages.login.leftTitle') }}</p>
      <p class="brand__text">{{ t('pages.login.leftSubtitle') }}</p>
    </div>

    <div class="brand__board" data-drift="15"><ScheduleBoardAnim /></div>

    <ul class="brand__features" data-drift="9">
      <li v-for="(feature, index) in FEATURES" :key="feature.key" :style="{ '--i': index + 3 }">
        <i :class="feature.icon" aria-hidden="true"></i>
        {{ t(`pages.login.features.${feature.key}`) }}
      </li>
    </ul>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import AuthLockup from './AuthLockup.vue'
import ScheduleBoardAnim from './ScheduleBoardAnim.vue'

const FEATURES = [
  { key: 'autoScheduling', icon: 'bi bi-lightning-charge-fill' },
  { key: 'zeroConflicts', icon: 'bi bi-shield-fill-check' },
  { key: 'instantNotifications', icon: 'bi bi-bell-fill' },
]

defineProps({
  busy: { type: Boolean, default: false },
})

const { t, locale } = useI18n()
const statusStore = useSystemStatusStore()

/** The institution's own name, set on the system settings screen. */
const institution = computed(() => statusStore.institutionName(locale.value))
</script>

<style scoped>
/* One column, as wide as a page of a book, in the middle of its half of the desk. */
.brand {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: clamp(var(--ot-s-5), 3.2vh, var(--ot-s-8));
  inline-size: min(100%, 780px);
  margin-inline: auto;
  padding: var(--ot-s-8) clamp(var(--ot-s-6), 4vw, var(--ot-s-12));
}

.brand__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-4);
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) both;
}

.brand__title {
  margin: 0 0 var(--ot-s-2);
  font-family: var(--ot-font-display);
  font-size: clamp(1.5rem, 2.3vw, var(--ot-t-2xl));
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
  text-wrap: balance;
  animation: ot-write var(--ot-d-scene) var(--ot-ease-out) both;
}

html[dir='ltr'] .brand__title {
  animation-name: ot-write-ltr;
}

.brand__text {
  max-inline-size: 56ch;
  margin: 0;
  color: var(--ot-text-muted);
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) calc(var(--ot-stagger) * 2) both;
}

.brand__features {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2) var(--ot-s-6);
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.brand__features li {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) calc(var(--i) * var(--ot-stagger)) both;
}

.brand__features i {
  color: var(--ot-brand-500);
}

/* A short window gives up what it can do without. */
@media (max-height: 760px) {
  .brand__features {
    display: none;
  }
}

@media (max-height: 640px) {
  .brand__text {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .brand__top,
  .brand__title,
  .brand__text,
  .brand__features li {
    animation: none;
  }
}
</style>

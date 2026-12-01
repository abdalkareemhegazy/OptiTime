<template>
  <aside class="brand">
    <header class="brand__top">
      <div class="brand__lockup">
        <span class="brand__mark">
          <i class="bi bi-clock-history"></i>
          <span class="brand__ring"></span>
        </span>
        <span class="brand__names">
          <span class="brand__name">{{ t('common.appName') }}</span>
          <span v-if="institution" class="brand__institution">{{ institution }}</span>
        </span>
      </div>

      <span class="brand__badge">
        <span class="brand__badge-dot"></span>
        {{ t('pages.login.badge') }}
      </span>
    </header>

    <div class="brand__copy">
      <h1 class="brand__title">
        <span
          v-for="(word, index) in titleWords"
          :key="`${word}-${index}`"
          class="brand__word"
          :style="{ '--i': index }"
          >{{ word }}</span
        >
      </h1>
      <p class="brand__subtitle">{{ t('pages.login.leftSubtitle') }}</p>
    </div>

    <ScheduleBoardAnim class="brand__board" />

    <ul class="brand__features">
      <li v-for="(feature, index) in features" :key="feature.key" :style="{ '--i': index }">
        <i :class="feature.icon"></i>
        <span>{{ feature.title }}</span>
      </li>
    </ul>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLoginPageContent } from '@/features/auth/model/composables/useLoginPageContent'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import ScheduleBoardAnim from './ScheduleBoardAnim.vue'

const { t, locale } = useI18n()
const statusStore = useSystemStatusStore()

/** The institution's own name, set on the system settings screen. */
const institution = computed(() => statusStore.institutionName(locale.value))
const { features } = useLoginPageContent()

const titleWords = computed(() => t('pages.login.leftTitle').split(/\s+/).filter(Boolean))
</script>

<style scoped>
.brand {
  position: relative;
  z-index: 2;
  display: flex;
  flex-direction: column;
  gap: clamp(12px, 2vh, 22px);
  padding: clamp(20px, 3vw, 46px);
  min-width: 0;
  min-height: 0;
  overflow: hidden;
}

/* ---- Header --------------------------------------------------------- */

.brand__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-4);
  flex-shrink: 0;
  animation: rise 700ms var(--ot-ease-out) both 60ms;
}

.brand__lockup {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-3);
}

.brand__mark {
  position: relative;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 14px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 19px;
  box-shadow: var(--ot-shadow-glow-soft);
}

.brand__ring {
  position: absolute;
  inset: -5px;
  border-radius: 18px;
  border: 1.5px solid var(--ot-brand-400);
  opacity: 0.35;
  animation: ring 3.4s var(--ot-ease) infinite;
}

@keyframes ring {
  0%,
  100% {
    transform: scale(1);
    opacity: 0.35;
  }
  50% {
    transform: scale(1.1);
    opacity: 0;
  }
}

.brand__names {
  display: grid;
  gap: 1px;
}

.brand__institution {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  animation: inst-in 700ms var(--ot-ease-out) 200ms backwards;
}

@keyframes inst-in {
  from {
    opacity: 0;
    transform: translateY(4px);
  }
}

.brand__name {
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.brand__badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 13px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-glass);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.brand__badge-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--ot-emerald);
  box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.2);
  animation: blip 2.4s var(--ot-ease) infinite;
}

@keyframes blip {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.35;
  }
}

/* ---- Copy ------------------------------------------------------------ */

.brand__copy {
  flex-shrink: 0;
  max-width: 34ch;
}

.brand__title {
  margin: 0 0 var(--ot-s-3);
  font-size: clamp(1.55rem, 2.5vw, 2.25rem);
  font-weight: 800;
  line-height: var(--ot-lh-tight);
  letter-spacing: -0.035em;
}

.brand__word {
  display: inline-block;
  margin-inline-end: 0.26em;
  background: linear-gradient(115deg, var(--ot-text) 20%, var(--ot-brand-600) 90%);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  animation: word-in 780ms var(--ot-ease-out) both calc(200ms + var(--i) * 70ms);
}

@keyframes word-in {
  0% {
    opacity: 0;
    transform: translateY(20px);
    filter: blur(7px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
    filter: blur(0);
  }
}

.brand__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
  max-width: 46ch;
  animation: rise 700ms var(--ot-ease-out) both 520ms;
}

/* ---- Board ------------------------------------------------------------ */

.brand__board {
  flex: 1;
  min-height: 0;
}

/* ---- Features --------------------------------------------------------- */

.brand__features {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
  flex-shrink: 0;
}

.brand__features li {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px 13px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-glass);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
  animation: rise 640ms var(--ot-ease-out) both calc(900ms + var(--i) * 110ms);
}

.brand__features li:hover {
  transform: translateY(-3px);
  border-color: var(--ot-brand-300);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-sm);
}

.brand__features i {
  color: var(--ot-brand-500);
  font-size: 13px;
}

@keyframes rise {
  0% {
    opacity: 0;
    transform: translateY(16px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Short viewports: drop the least essential rows before anything scrolls. */
@media (max-height: 780px) {
  .brand__subtitle {
    display: none;
  }
}

@media (max-height: 660px) {
  .brand__features {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .brand__top,
  .brand__word,
  .brand__subtitle,
  .brand__features li,
  .brand__ring,
  .brand__badge-dot {
    animation: none;
  }
}
</style>

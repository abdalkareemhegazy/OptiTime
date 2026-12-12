<template>
  <section class="hero">
    <div class="hero__glow" aria-hidden="true"></div>
    <div class="hero__mesh" aria-hidden="true"></div>

    <div class="hero__main">
      <span class="hero__badge">
        <span class="hero__badge-dot"></span>
        {{ badge || t('pages.dashboard.hero.badge') }}
      </span>

      <h1 class="hero__title">
        {{ t('pages.dashboard.greeting', { name: displayName }) }}
      </h1>
      <p class="hero__subtitle">{{ subtitle || t('pages.dashboard.subtitle') }}</p>

      <div class="hero__clock">
        <i class="bi bi-calendar3" aria-hidden="true"></i>
        <span>{{ todayLabel }}</span>
        <span class="hero__dot"></span>
        <span class="hero__time">{{ clock }}</span>
      </div>
    </div>

    <div v-if="term" class="hero__term">
      <div class="term__top">
        <span class="term__chip" :class="`term__chip--${term.phase}`">
          {{ t(`pages.dashboard.hero.semester${phaseSuffix}`) }}
        </span>
        <span class="term__year">{{ term.academicYear }}</span>
      </div>

      <h2 class="term__name">{{ term.name }}</h2>

      <div v-if="term.progress !== null" class="term__meter">
        <div class="term__track">
          <span class="term__fill" :style="{ '--pct': `${term.progress}%` }"></span>
        </div>
        <span class="term__pct">{{ term.progress }}%</span>
      </div>

      <p v-if="term.progress !== null" class="term__meta">
        {{ t('pages.dashboard.hero.termProgress') }} ·
        {{ t('pages.dashboard.hero.elapsed', { done: term.doneWeeks, total: term.totalWeeks }) }}
      </p>
    </div>

    <div v-else class="hero__term hero__term--empty">
      <i class="bi bi-calendar-x" aria-hidden="true"></i>
      <span>{{ t('pages.dashboard.hero.noSemester') }}</span>
    </div>
  </section>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  userName: { type: String, default: '' },
  term: { type: Object, default: null },
  /** What this person's home screen is; the admin wording is the default. */
  badge: { type: String, default: '' },
  subtitle: { type: String, default: '' },
})

const { t, locale } = useI18n()

const displayName = computed(() => props.userName?.trim() || t('pages.dashboard.greetingFallback'))

const phaseSuffix = computed(() => {
  if (props.term?.phase === 'ended') return 'Ended'
  if (props.term?.phase === 'upcoming') return 'Upcoming'
  return 'Active'
})

const now = ref(new Date())
let timer = null

const intlLocale = computed(() => (locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'))

const todayLabel = computed(() => {
  try {
    return new Intl.DateTimeFormat(intlLocale.value, {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    }).format(now.value)
  } catch {
    return now.value.toDateString()
  }
})

const clock = computed(() => {
  try {
    return new Intl.DateTimeFormat(intlLocale.value, {
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    }).format(now.value)
  } catch {
    return ''
  }
})

onMounted(() => {
  timer = window.setInterval(() => {
    now.value = new Date()
  }, 30_000)
})

onBeforeUnmount(() => {
  if (timer) window.clearInterval(timer)
})
</script>

<style scoped>
.hero {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 300px);
  gap: clamp(16px, 2vw, 32px);
  align-items: center;
  padding: clamp(20px, 2.4vw, 34px);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(125deg, #191d4d 0%, #2a2270 45%, #4a32cf 100%);
  color: #fff;
  overflow: hidden;
  box-shadow: var(--ot-shadow-lg);
  animation: hero-in 800ms var(--ot-ease-out) both;
}

@keyframes hero-in {
  0% {
    opacity: 0;
    transform: translateY(-14px) scale(0.99);
  }
  100% {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.hero__glow {
  position: absolute;
  width: 460px;
  height: 460px;
  border-radius: 50%;
  top: -55%;
  inset-inline-end: -8%;
  background: radial-gradient(circle, rgba(34, 211, 238, 0.4) 0%, transparent 65%);
  filter: blur(50px);
  animation: glow-drift 16s var(--ot-ease) infinite alternate;
}

@keyframes glow-drift {
  0% {
    transform: translate3d(0, 0, 0) scale(1);
  }
  100% {
    transform: translate3d(-8%, 14%, 0) scale(1.2);
  }
}

.hero__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.06) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.06) 1px, transparent 1px);
  background-size: 46px 46px;
  mask-image: radial-gradient(90% 100% at 20% 50%, #000, transparent 75%);
  -webkit-mask-image: radial-gradient(90% 100% at 20% 50%, #000, transparent 75%);
}

.hero__main {
  position: relative;
  z-index: 1;
  min-width: 0;
}

.hero__badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.18);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.hero__badge-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--ot-emerald);
  box-shadow: 0 0 8px var(--ot-emerald);
  animation: blip 2.4s var(--ot-ease) infinite;
}

@keyframes blip {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.3;
  }
}

.hero__title {
  margin: var(--ot-s-4) 0 6px;
  font-size: clamp(1.4rem, 2.2vw, 2rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: var(--ot-lh-tight);
}

.hero__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: rgba(255, 255, 255, 0.7);
  max-width: 52ch;
}

.hero__clock {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  margin-top: var(--ot-s-5);
  padding: 8px 14px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.1);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.85);
}

.hero__clock i {
  font-size: 13px;
  color: var(--ot-cyan-soft);
}

.hero__dot {
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.4);
}

.hero__time {
  font-variant-numeric: tabular-nums;
  font-weight: 800;
}

/* ---- Term panel --------------------------------------------------------- */

.hero__term {
  position: relative;
  z-index: 1;
  padding: var(--ot-s-5);
  border-radius: var(--ot-r-lg);
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.16);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  animation: term-in 760ms var(--ot-ease-out) both 220ms;
}

@keyframes term-in {
  0% {
    opacity: 0;
    transform: translateY(14px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.term__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-2);
}

.term__chip {
  padding: 4px 10px;
  border-radius: var(--ot-r-pill);
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.term__chip--active {
  background: rgba(52, 211, 153, 0.22);
  color: #6ee7b7;
}

.term__chip--ended {
  background: rgba(255, 255, 255, 0.16);
  color: rgba(255, 255, 255, 0.75);
}

.term__chip--upcoming {
  background: rgba(34, 211, 238, 0.2);
  color: var(--ot-cyan-soft);
}

.term__year {
  font-size: var(--ot-t-xs);
  color: rgba(255, 255, 255, 0.6);
  font-variant-numeric: tabular-nums;
}

.term__name {
  margin: var(--ot-s-3) 0 var(--ot-s-4);
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
}

.term__meter {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
}

.term__track {
  flex: 1;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.16);
  overflow: hidden;
}

.term__fill {
  display: block;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-cyan), #fff);
  transform-origin: left center;
  animation: fill-grow 1100ms var(--ot-ease-out) both 500ms;
}

html[dir='rtl'] .term__fill {
  transform-origin: right center;
}

@keyframes fill-grow {
  0% {
    transform: scaleX(0);
  }
  100% {
    transform: scaleX(1);
  }
}

.term__pct {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.term__meta {
  margin: var(--ot-s-3) 0 0;
  font-size: var(--ot-t-xs);
  color: rgba(255, 255, 255, 0.6);
}

.hero__term--empty {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: rgba(255, 255, 255, 0.7);
}

@media (max-width: 900px) {
  .hero {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (prefers-reduced-motion: reduce) {
  .hero,
  .hero__glow,
  .hero__term,
  .term__fill,
  .hero__badge-dot {
    animation: none;
  }
}
</style>

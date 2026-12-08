<template>
  <div class="mp">
    <AuthBackdrop />

    <main class="mp__card" aria-labelledby="mp-title">
      <header class="mp__bar">
        <span class="mp__mark"
          ><i class="bi bi-clock-history" aria-hidden="true"></i>{{ t('common.appName') }}</span
        >
        <LocaleToggle />
      </header>

      <!-- A gear train turning while the work is done -->
      <div class="mp__gears" aria-hidden="true">
        <i class="bi bi-gear-wide-connected mp__gear mp__gear--a"></i>
        <i class="bi bi-gear-fill mp__gear mp__gear--b"></i>
        <span class="mp__pulse"></span>
      </div>

      <p v-if="institution" class="mp__institution">{{ institution }}</p>
      <h1 id="mp-title" class="mp__title">{{ t(`${KEY}.title`) }}</h1>
      <p class="mp__message">{{ message || t(`${KEY}.defaultMessage`) }}</p>

      <div v-if="endsAt" class="mp__eta">
        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.backAt`, { at: endsAtText }) }}</span>
        <strong v-if="remaining">{{ remaining }}</strong>
      </div>

      <p class="mp__check" role="status">
        <span class="mp__dot" :class="{ 'is-busy': checking }" aria-hidden="true"></span>
        {{ checking ? t(`${KEY}.checking`) : t(`${KEY}.autoCheck`) }}
      </p>

      <div class="mp__actions">
        <button type="button" class="mp__btn" :disabled="checking" @click="check">
          <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>{{ t(`${KEY}.retry`) }}
        </button>
        <a v-if="supportEmail" class="mp__link" :href="`mailto:${supportEmail}`" dir="ltr">
          <i class="bi bi-envelope" aria-hidden="true"></i>{{ supportEmail }}
        </a>
      </div>
    </main>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AuthBackdrop from '@/features/auth/ui/components/AuthBackdrop.vue'
import LocaleToggle from '@/features/auth/ui/components/LocaleToggle.vue'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { formatDateTime } from '@/lib/formatBytes'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.maintenancePage'
const CHECK_MS = 30 * 1000

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const statusStore = useSystemStatusStore()
const authStore = useAuthStore()

const checking = ref(false)
const now = ref(Date.now())
let checkTimer = null
let clockTimer = null

const institution = computed(() => statusStore.institutionName(locale.value))
const message = computed(() => statusStore.maintenanceMessage(locale.value))
const supportEmail = computed(() => statusStore.settings['app.support_email'] || '')
const endsAt = computed(() => statusStore.maintenance.ends_at || '')
const endsAtText = computed(() => formatDateTime(endsAt.value, locale.value))

/** "in 12 minutes" style countdown, whole minutes. */
const remaining = computed(() => {
  if (!endsAt.value) return ''
  const minutes = Math.ceil((new Date(endsAt.value).getTime() - now.value) / 60000)
  if (minutes <= 0) return ''
  const hours = Math.floor(minutes / 60)
  return hours
    ? t(`${KEY}.remainingHours`, { h: hours, m: minutes % 60 })
    : t(`${KEY}.remainingMinutes`, { m: minutes })
})

async function check() {
  checking.value = true
  try {
    const state = await statusStore.refresh()
    if (!state.active) leave()
  } finally {
    checking.value = false
  }
}

function leave() {
  const redirect =
    typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
      ? route.query.redirect
      : ''
  router.replace(redirect || (authStore.user ? '/dashboard' : '/login'))
}

onMounted(() => {
  check()
  checkTimer = window.setInterval(check, CHECK_MS)
  clockTimer = window.setInterval(() => (now.value = Date.now()), 15000)
})

onBeforeUnmount(() => {
  window.clearInterval(checkTimer)
  window.clearInterval(clockTimer)
})
</script>

<style scoped>
.mp {
  position: relative;
  display: grid;
  place-items: center;
  min-height: 100vh;
  min-height: 100dvh;
  padding: 24px;
  overflow: hidden;
  background: var(--ot-bg);
  color: var(--ot-text);
}

.mp__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 14px;
  width: min(560px, 100%);
  padding: 28px 32px 32px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-xl);
  background: var(--ot-glass-strong);
  backdrop-filter: blur(22px) saturate(1.2);
  -webkit-backdrop-filter: blur(22px) saturate(1.2);
  box-shadow: var(--ot-shadow-xl);
  text-align: center;
  animation: card-in 900ms var(--ot-ease-out) both;
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(24px) scale(0.97);
    filter: blur(6px);
  }
}

.mp__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
}

.mp__mark {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-weight: 900;
  letter-spacing: 0.01em;
}

.mp__mark i {
  color: var(--ot-brand-500);
}

.mp__gears {
  position: relative;
  width: 132px;
  height: 104px;
  margin-top: 6px;
}

.mp__gear {
  position: absolute;
  line-height: 1;
  background: linear-gradient(140deg, var(--ot-brand-300), var(--ot-violet), var(--ot-cyan));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  filter: drop-shadow(0 10px 22px rgba(109, 94, 252, 0.45));
}

.mp__gear--a {
  inset-inline-start: 6px;
  top: 4px;
  font-size: 78px;
  animation: turn 9s linear infinite;
}

.mp__gear--b {
  inset-inline-end: 4px;
  bottom: 0;
  font-size: 50px;
  animation: turn 6s linear infinite reverse;
}

@keyframes turn {
  to {
    transform: rotate(360deg);
  }
}

.mp__pulse {
  position: absolute;
  inset: 20% 16%;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(109, 94, 252, 0.35), transparent 70%);
  animation: pulse 3.2s var(--ot-ease-out) infinite;
}

@keyframes pulse {
  50% {
    transform: scale(1.25);
    opacity: 0.4;
  }
}

.mp__institution {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.mp__title {
  margin: 0;
  font-size: var(--ot-t-2xl);
  font-weight: 900;
  line-height: var(--ot-lh-tight);
  background: linear-gradient(
    120deg,
    var(--ot-brand-800),
    var(--ot-brand-500) 55%,
    var(--ot-violet)
  );
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.mp__message {
  margin: 0;
  max-width: 44ch;
  font-size: var(--ot-t-base);
  line-height: 1.8;
  color: var(--ot-text-muted);
  white-space: pre-line;
}

.mp__eta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 6px 10px;
  padding: 10px 16px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.mp__eta strong {
  color: var(--ot-brand-600);
}

.mp__check {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.mp__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-emerald);
  box-shadow: 0 0 0 4px rgba(52, 211, 153, 0.18);
}

.mp__dot.is-busy {
  animation: blink 0.9s var(--ot-ease) infinite;
}

@keyframes blink {
  50% {
    opacity: 0.3;
  }
}

.mp__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 12px;
}

.mp__btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 44px;
  padding: 0 20px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  font: inherit;
  font-weight: 800;
  color: #fff;
  box-shadow: var(--ot-shadow-glow);
  cursor: pointer;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.mp__btn:hover:not(:disabled) {
  transform: translateY(-2px);
}

.mp__btn:disabled {
  opacity: 0.7;
  cursor: progress;
}

.mp__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
  text-decoration: none;
}

.mp__link:hover {
  color: var(--ot-brand-700);
}

@media (max-width: 560px) {
  .mp__card {
    padding: 22px 18px 26px;
  }

  .mp__title {
    font-size: var(--ot-t-xl);
  }
}

@media (prefers-reduced-motion: reduce) {
  .mp__gear,
  .mp__pulse,
  .mp__card {
    animation: none;
  }
}
</style>

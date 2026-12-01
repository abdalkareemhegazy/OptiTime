<template>
  <div
    ref="root"
    class="es"
    :class="`es--${tone}`"
    @pointermove="onPointer"
    @pointerleave="resetPointer"
  >
    <AuthBackdrop />

    <main class="es__card" :aria-labelledby="`es-title-${code}`">
      <header class="es__bar">
        <RouterLink class="es__mark" :to="homeRoute">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
          <span>{{ t('common.appName') }}</span>
        </RouterLink>
        <LocaleToggle />
      </header>

      <!-- The status, standing in three dimensions and leaning towards the pointer -->
      <div class="es__stage" aria-hidden="true" dir="ltr">
        <div class="es__rig" :style="{ '--rx': `${tilt.x}deg`, '--ry': `${tilt.y}deg` }">
          <span class="es__halo"></span>
          <span class="es__ring es__ring--a"></span>
          <span class="es__ring es__ring--b"></span>
          <template v-if="glyph">
            <span class="es__glyph"><i :class="glyph"></i></span>
          </template>
          <template v-else>
            <span
              v-for="(digit, index) in digits"
              :key="index"
              class="es__digit"
              :style="{ '--d': index }"
              dir="ltr"
              >{{ digit }}</span
            >
          </template>
          <span class="es__spark es__spark--a"></span>
          <span class="es__spark es__spark--b"></span>
          <span class="es__spark es__spark--c"></span>
        </div>
      </div>

      <p class="es__eyebrow">{{ eyebrow }}</p>
      <h1 :id="`es-title-${code}`" class="es__title">{{ title }}</h1>
      <p class="es__message">{{ message }}</p>

      <div v-if="$slots.details" class="es__details">
        <slot name="details" />
      </div>

      <div class="es__actions">
        <slot name="actions" />
      </div>

      <p v-if="supportEmail" class="es__support">
        {{ t('errorPages.support') }}
        <a :href="`mailto:${supportEmail}`" dir="ltr">{{ supportEmail }}</a>
      </p>
    </main>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AuthBackdrop from '@/features/auth/ui/components/AuthBackdrop.vue'
import LocaleToggle from '@/features/auth/ui/components/LocaleToggle.vue'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useAuthStore } from '@/store/auth.store'

const props = defineProps({
  /** 404, 403, 500, … or a word when there is no number (offline). */
  code: { type: String, required: true },
  eyebrow: { type: String, default: '' },
  title: { type: String, required: true },
  message: { type: String, required: true },
  /** An icon instead of digits. */
  glyph: { type: String, default: '' },
  /** violet | amber | rose | cyan */
  tone: { type: String, default: 'violet' },
})

const { t } = useI18n()
const statusStore = useSystemStatusStore()
const authStore = useAuthStore()

const root = ref(null)
const tilt = reactive({ x: 0, y: 0 })

const digits = computed(() => String(props.code).split(''))
const supportEmail = computed(() => statusStore.settings['app.support_email'] || '')
const homeRoute = computed(() => (authStore.user ? { name: 'dashboard' } : { name: 'login' }))

function onPointer(event) {
  const box = root.value?.getBoundingClientRect()
  if (!box) return
  tilt.y = ((event.clientX - box.left) / box.width - 0.5) * 18
  tilt.x = -((event.clientY - box.top) / box.height - 0.5) * 14
}

function resetPointer() {
  tilt.x = 0
  tilt.y = 0
}
</script>

<style scoped>
.es {
  --tone-a: var(--ot-brand-700);
  --tone-b: var(--ot-brand-500);
  --tone-c: var(--ot-violet);
  --tone-glow: rgba(109, 94, 252, 0.34);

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

.es--amber {
  --tone-a: #b45309;
  --tone-b: #f59e0b;
  --tone-c: #fb923c;
  --tone-glow: rgba(245, 158, 11, 0.32);
}

.es--rose {
  --tone-a: #be123c;
  --tone-b: #fb7185;
  --tone-c: #f472b6;
  --tone-glow: rgba(244, 63, 94, 0.3);
}

.es--cyan {
  --tone-a: #0e7490;
  --tone-b: #22d3ee;
  --tone-c: #6366f1;
  --tone-glow: rgba(34, 211, 238, 0.32);
}

.es__card {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 12px;
  width: min(580px, 100%);
  padding: 26px 32px 30px;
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

.es__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
}

.es__mark {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-weight: 900;
  color: var(--ot-text);
  text-decoration: none;
}

.es__mark i {
  color: var(--ot-brand-500);
}

/* ---- The stage ---------------------------------------------------------- */

.es__stage {
  width: 100%;
  height: 150px;
  margin-top: 4px;
  perspective: 900px;
}

.es__rig {
  position: relative;
  direction: ltr;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg));
  transition: transform 500ms var(--ot-ease-out);
}

.es__halo {
  position: absolute;
  inset: 12% 22%;
  border-radius: 50%;
  background: radial-gradient(circle, var(--tone-glow), transparent 70%);
  filter: blur(6px);
  animation: halo 4s var(--ot-ease-in-out, ease-in-out) infinite;
}

@keyframes halo {
  50% {
    transform: scale(1.18);
    opacity: 0.6;
  }
}

.es__ring {
  position: absolute;
  left: 50%;
  top: 50%;
  border: 1.5px solid color-mix(in srgb, var(--tone-b) 35%, transparent);
  border-radius: 50%;
  transform-style: preserve-3d;
}

.es__ring--a {
  width: 250px;
  height: 250px;
  margin: -125px 0 0 -125px;
  transform: rotateX(72deg) translateZ(-10px);
  animation: orbit 14s linear infinite;
}

.es__ring--b {
  width: 190px;
  height: 190px;
  margin: -95px 0 0 -95px;
  border-style: dashed;
  transform: rotateX(72deg) rotateY(18deg);
  animation: orbit 20s linear infinite reverse;
}

@keyframes orbit {
  to {
    rotate: z 360deg;
  }
}

.es__digit {
  position: relative;
  font-family: var(--ot-font-en);
  font-size: clamp(72px, 13vw, 112px);
  font-weight: 900;
  line-height: 1;
  letter-spacing: -0.04em;
  background: linear-gradient(160deg, var(--tone-a), var(--tone-b) 55%, var(--tone-c));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  filter: drop-shadow(0 14px 22px var(--tone-glow));
  transform: translateZ(40px);
  animation:
    digit-in 900ms var(--ot-ease-spring) calc(var(--d) * 110ms + 200ms) backwards,
    digit-float 5s var(--ot-ease-in-out, ease-in-out) calc(var(--d) * 0.4s) infinite;
}

@keyframes digit-in {
  from {
    opacity: 0;
    transform: translateZ(40px) translateY(34px) rotateX(-70deg);
  }
}

@keyframes digit-float {
  50% {
    transform: translateZ(52px) translateY(-8px);
  }
}

.es__glyph {
  display: grid;
  place-items: center;
  width: 108px;
  height: 108px;
  border-radius: 34px;
  background: linear-gradient(145deg, var(--tone-b), var(--tone-a));
  color: #fff;
  font-size: 48px;
  box-shadow: 0 24px 44px var(--tone-glow);
  transform: translateZ(40px);
  animation:
    digit-in 900ms var(--ot-ease-spring) 200ms backwards,
    digit-float 5s var(--ot-ease-in-out, ease-in-out) infinite;
}

.es__spark {
  position: absolute;
  width: 10px;
  height: 10px;
  border-radius: 3px;
  background: var(--tone-c);
  opacity: 0.8;
  transform: translateZ(70px);
  animation: spark 7s var(--ot-ease-in-out, ease-in-out) infinite;
}

.es__spark--a {
  inset-inline-start: 18%;
  top: 18%;
}

.es__spark--b {
  inset-inline-end: 20%;
  top: 70%;
  width: 7px;
  height: 7px;
  background: var(--tone-b);
  animation-delay: -2s;
}

.es__spark--c {
  inset-inline-end: 30%;
  top: 8%;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  animation-delay: -4s;
}

@keyframes spark {
  50% {
    transform: translateZ(70px) translate(8px, -12px) rotate(45deg);
    opacity: 0.4;
  }
}

/* ---- Words ---------------------------------------------------------------- */

.es__eyebrow {
  margin: 0;
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--tone-a);
}

.es__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
}

.es__message {
  margin: 0;
  max-width: 46ch;
  font-size: var(--ot-t-base);
  line-height: 1.8;
  color: var(--ot-text-muted);
}

.es__details {
  display: grid;
  gap: 6px;
  width: 100%;
}

.es__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 10px;
  margin-top: 6px;
}

.es__support {
  margin: 6px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.es__support a {
  font-weight: 700;
  color: var(--ot-brand-700);
  text-decoration: none;
}

@media (max-width: 560px) {
  .es__card {
    padding: 20px 18px 24px;
  }

  .es__stage {
    height: 120px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .es__card,
  .es__halo,
  .es__ring,
  .es__digit,
  .es__glyph,
  .es__spark {
    animation: none;
  }

  .es__rig {
    transform: none;
  }
}
</style>

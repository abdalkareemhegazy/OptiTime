<template>
  <div ref="root" class="auth">
    <LivingDesk />
    <AuthBrandPanel v-if="wide" :busy="busy" />

    <main class="auth__main">
      <header class="auth__bar">
        <AuthLockup v-if="!wide && !roomy" :busy="busy" />
        <LocaleToggle />
      </header>

      <section class="auth__form" data-drift="-7">
        <AuthLockup v-if="!wide && roomy" stacked class="auth__mark" :busy="busy" />
        <slot />
      </section>

      <p class="auth__footer">{{ footer }}</p>
    </main>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import LivingDesk from '@/components/common/LivingDesk.vue'
import '@/features/auth/ui/styles/auth-form.css'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { usePointerDrift } from '@/lib/motion/usePointerDrift'
import { useMedia } from '@/lib/useMedia'
import AuthBrandPanel from './AuthBrandPanel.vue'
import AuthLockup from './AuthLockup.vue'
import LocaleToggle from './LocaleToggle.vue'

/**
 * The frame of every page outside the system: one living desk, and the form
 * floating on it. On a wide screen the week being timetabled stands beside
 * the form; on a phone there is the form alone, under the system's mark.
 */
const props = defineProps({
  /** A longer form (a new password): the mark goes up into the bar on a phone. */
  long: { type: Boolean, default: false },
  /** Something is being waited for: the mark's clock runs. */
  busy: { type: Boolean, default: false },
})

const { t, locale } = useI18n()
const statusStore = useSystemStatusStore()
const root = ref(null)
usePointerDrift(root)

const wide = useMedia('(min-width: 981px)')
const tall = useMedia('(min-height: 720px)')
const roomy = computed(() => tall.value && !props.long)

/** The institution's own name, as the system settings say it. */
const footer = computed(() => statusStore.institutionName(locale.value) || t('pages.login.footer'))
</script>

<style scoped>
.auth {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  min-block-size: 100vh;
  min-block-size: 100svh;
  isolation: isolate;
  overflow: clip;
}

.auth__main {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  grid-template-rows: auto minmax(0, 1fr) auto;
  justify-items: center;
  min-inline-size: 0;
  padding: max(var(--ot-s-4), env(safe-area-inset-top)) var(--ot-s-5)
    max(var(--ot-s-4), env(safe-area-inset-bottom));
}

.auth__bar {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: var(--ot-s-4);
  inline-size: 100%;
}

.auth__bar > :not(:only-child):first-child {
  margin-inline-end: auto;
}

/* Nothing around the form: only a clearing in the light behind it, so it reads. */
.auth__form {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-self: center;
  gap: var(--ot-s-6);
  inline-size: min(100%, 400px);
  padding-block: var(--ot-s-5);
}

.auth__form::before {
  content: '';
  position: absolute;
  inset: -14% -34%;
  z-index: -1;
  background: radial-gradient(
    closest-side,
    color-mix(in srgb, var(--ot-surface) 92%, transparent) 46%,
    transparent
  );
  pointer-events: none;
}

.auth__mark {
  justify-self: center;
}

.auth__footer {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-soft);
  text-align: center;
}

@media (min-width: 981px) {
  .auth {
    grid-template-columns: minmax(0, 1.2fr) minmax(440px, 1fr);
  }

  .auth__main {
    padding: var(--ot-s-8) var(--ot-s-10);
  }
}
</style>

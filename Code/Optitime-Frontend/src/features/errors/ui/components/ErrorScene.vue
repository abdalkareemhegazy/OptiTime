<template>
  <div class="scene ot-desk" :class="`is-${tone}`">
    <main class="scene__sheet" aria-labelledby="scene-title">
      <header class="scene__bar">
        <RouterLink class="scene__home" :to="{ name: authStore.user ? 'dashboard' : 'login' }">
          <AuthLockup />
        </RouterLink>
        <LocaleToggle />
      </header>

      <!-- The status as the hours of a timetable, one session to a digit. -->
      <div class="scene__cells" aria-hidden="true" dir="ltr">
        <span
          v-for="(sign, index) in glyph ? [glyph] : code"
          :key="index"
          class="scene__cell"
          :style="{ '--i': index }"
        >
          <i v-if="glyph" :class="glyph"></i><template v-else>{{ sign }}</template>
        </span>
      </div>

      <div class="scene__words">
        <p v-if="eyebrow" class="scene__eyebrow">{{ eyebrow }}</p>
        <h1 id="scene-title" class="scene__title">{{ title }}</h1>
        <p class="scene__message">{{ message }}</p>
      </div>

      <div v-if="$slots.details" class="scene__details"><slot name="details" /></div>
      <div class="scene__actions"><slot name="actions" /></div>

      <p v-if="supportEmail" class="scene__support">
        {{ t('errorPages.support') }}
        <a class="ot-link" :href="`mailto:${supportEmail}`" dir="ltr">{{ supportEmail }}</a>
      </p>
    </main>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AuthLockup from '@/features/auth/ui/components/AuthLockup.vue'
import LocaleToggle from '@/features/auth/ui/components/LocaleToggle.vue'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useAuthStore } from '@/store/auth.store'
import './errorScene.css'

/** The sheet shown when a page cannot be: what happened, and the ways on. */
defineProps({
  /** 404, 403, 500, … */
  code: { type: String, default: '' },
  /** An icon instead of the number. */
  glyph: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  title: { type: String, required: true },
  message: { type: String, required: true },
  /** brand | warning | danger | info */
  tone: { type: String, default: 'brand' },
})

const { t } = useI18n()
const statusStore = useSystemStatusStore()
const authStore = useAuthStore()

const supportEmail = computed(() => statusStore.settings['app.support_email'] || '')
</script>

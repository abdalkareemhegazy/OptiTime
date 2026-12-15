<template>
  <ErrorScene
    code="404"
    :eyebrow="t('errorPages.notFound.eyebrow')"
    :message="t('errorPages.notFound.message')"
    :title="t('errorPages.notFound.title')"
  >
    <template v-if="missingPath" #details>
      <p class="scene__fact">
        {{ t('errorPages.notFound.asked') }} <code dir="ltr">{{ missingPath }}</code>
      </p>
    </template>

    <template #actions>
      <AppButton v-if="canGoBack" icon="bi bi-arrow-counterclockwise" @click="goBack">
        {{ t('errorPages.actions.back') }}
      </AppButton>
      <AppButton :icon="homeIcon" variant="primary" @click="goHome">
        {{ homeLabel }}
      </AppButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

/** The address that led nowhere: the one in the bar, or the one handed over. */
const missingPath = computed(() => {
  if (route.name === 'not-found' && typeof route.query.from === 'string') return route.query.from
  return route.name === 'not-found' ? '' : route.fullPath
})

const canGoBack = computed(() => typeof window !== 'undefined' && window.history.length > 1)
const homeLabel = computed(() =>
  authStore.user ? t('errorPages.actions.dashboard') : t('errorPages.actions.signIn'),
)
const homeIcon = computed(() => (authStore.user ? 'bi bi-grid-1x2' : 'bi bi-box-arrow-in-right'))

function goBack() {
  router.back()
}

function goHome() {
  router.replace(authStore.user ? { name: 'dashboard' } : { name: 'login' })
}
</script>

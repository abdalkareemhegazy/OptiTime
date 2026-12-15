<template>
  <ErrorScene
    code="500"
    :eyebrow="t(`errorPages.serverError.${isUpdate ? 'updateEyebrow' : 'eyebrow'}`)"
    :glyph="isUpdate ? 'bi bi-cloud-arrow-down' : ''"
    :message="t(`errorPages.serverError.${isUpdate ? 'updateMessage' : 'message'}`)"
    :title="t(`errorPages.serverError.${isUpdate ? 'updateTitle' : 'title'}`)"
    :tone="isUpdate ? 'info' : 'danger'"
  >
    <template v-if="reference && !isUpdate" #details>
      <p class="scene__fact">
        {{ t('errorPages.serverError.reference') }} <code dir="ltr">{{ reference }}</code>
        <button type="button" class="ot-link" @click="copy(reference)">
          {{ t(`errorPages.serverError.${copied ? 'copied' : 'copy'}`) }}
        </button>
      </p>
    </template>

    <template #actions>
      <AppButton icon="bi bi-arrow-clockwise" variant="primary" @click="retry">
        {{ isUpdate ? t('errorPages.actions.reload') : t('errorPages.actions.retry') }}
      </AppButton>
      <AppButton
        v-if="!isUpdate"
        :icon="authStore.user ? 'bi bi-grid-1x2' : 'bi bi-box-arrow-in-right'"
        @click="goHome"
      >
        {{ authStore.user ? t('errorPages.actions.dashboard') : t('errorPages.actions.signIn') }}
      </AppButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import { lastError } from '@/features/errors/lib/errorReports'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import { useCopied } from '@/lib/copyText'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const { copied, copy } = useCopied()

/** A piece of the app could not be loaded: a newer version is on the server. */
const isUpdate = computed(() => route.query.reason === 'update')

const reference = computed(() =>
  typeof route.query.ref === 'string' ? route.query.ref : lastError()?.reference || '',
)

const fromPath = computed(() =>
  typeof route.query.from === 'string' && route.query.from.startsWith('/') ? route.query.from : '',
)

function retry() {
  // A full load, so a fixed server or a new version is picked up.
  window.location.assign(fromPath.value || '/dashboard')
}

function goHome() {
  router.replace(authStore.user ? { name: 'dashboard' } : { name: 'login' })
}
</script>

<template>
  <ErrorScene
    :code="isUpdate ? 'update' : '500'"
    :eyebrow="t(`errorPages.serverError.${isUpdate ? 'updateEyebrow' : 'eyebrow'}`)"
    :glyph="isUpdate ? 'bi bi-cloud-arrow-down' : ''"
    :message="t(`errorPages.serverError.${isUpdate ? 'updateMessage' : 'message'}`)"
    :title="t(`errorPages.serverError.${isUpdate ? 'updateTitle' : 'title'}`)"
    :tone="isUpdate ? 'cyan' : 'rose'"
  >
    <template v-if="reference && !isUpdate" #details>
      <div class="ep-ref">
        <span>{{ t('errorPages.serverError.reference') }}</span>
        <code dir="ltr">{{ reference }}</code>
        <button type="button" @click="copyReference">
          {{ copied ? t('errorPages.serverError.copied') : t('errorPages.serverError.copy') }}
        </button>
      </div>
    </template>

    <template #actions>
      <AppActionButton icon="bi bi-arrow-clockwise" variant="primary" @click="retry">
        {{ isUpdate ? t('errorPages.actions.reload') : t('errorPages.actions.retry') }}
      </AppActionButton>
      <AppActionButton
        v-if="!isUpdate"
        :icon="authStore.user ? 'bi bi-grid-1x2' : 'bi bi-box-arrow-in-right'"
        variant="ghost"
        @click="goHome"
      >
        {{ authStore.user ? t('errorPages.actions.dashboard') : t('errorPages.actions.signIn') }}
      </AppActionButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import AppActionButton from '@/components/common/AppActionButton.vue'
import { lastError } from '@/features/errors/lib/errorReports'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import { useAuthStore } from '@/store/auth.store'
import './errorPages.css'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const copied = ref(false)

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

async function copyReference() {
  try {
    await navigator.clipboard.writeText(reference.value)
    copied.value = true
    window.setTimeout(() => (copied.value = false), 2000)
  } catch {
    // Nothing to do: the reference is on screen to read out.
  }
}
</script>

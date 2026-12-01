<template>
  <ErrorScene
    code="offline"
    :eyebrow="t(`errorPages.connection.${online ? 'eyebrowServer' : 'eyebrowOffline'}`)"
    :glyph="online ? 'bi bi-hdd-network' : 'bi bi-wifi-off'"
    :message="t(`errorPages.connection.${online ? 'messageServer' : 'messageOffline'}`)"
    :title="t(`errorPages.connection.${online ? 'titleServer' : 'titleOffline'}`)"
    tone="cyan"
  >
    <template #details>
      <p class="ep-retry" role="status">
        <span class="ep-retry__dot" :class="{ 'is-busy': checking }" aria-hidden="true"></span>
        {{
          checking
            ? t('errorPages.connection.checking')
            : t('errorPages.connection.nextCheck', { seconds: countdown })
        }}
      </p>
    </template>

    <template #actions>
      <AppActionButton
        icon="bi bi-arrow-clockwise"
        :loading="checking"
        variant="primary"
        @click="check"
      >
        {{ t('errorPages.actions.retryNow') }}
      </AppActionButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppActionButton from '@/components/common/AppActionButton.vue'
import { getApiBaseUrl } from '@/api/config'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import './errorPages.css'

const INTERVAL = 10

const { t } = useI18n()
const route = useRoute()

const online = ref(typeof navigator === 'undefined' ? true : navigator.onLine)
const checking = ref(false)
const countdown = ref(INTERVAL)
let timer = null

/** Whether the server answers its public health probe. */
async function reachable() {
  try {
    const response = await fetch(`${getApiBaseUrl().replace(/\/+$/, '')}/health`, {
      headers: { Accept: 'application/json' },
      cache: 'no-store',
    })
    return response.ok
  } catch {
    return false
  }
}

async function check() {
  if (checking.value) return
  checking.value = true
  online.value = navigator.onLine
  try {
    if (await reachable()) {
      const back =
        typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
          ? route.query.redirect
          : '/dashboard'
      // A full load: the session and every screen start again from the server.
      window.location.assign(back)
      return
    }
  } finally {
    checking.value = false
    countdown.value = INTERVAL
  }
}

function tick() {
  countdown.value -= 1
  if (countdown.value <= 0) check()
}

function onOnline() {
  online.value = true
  check()
}

function onOffline() {
  online.value = false
}

onMounted(() => {
  // Ask at once: the server may already be back by the time this is read.
  check()
  timer = window.setInterval(tick, 1000)
  window.addEventListener('online', onOnline)
  window.addEventListener('offline', onOffline)
})

onBeforeUnmount(() => {
  window.clearInterval(timer)
  window.removeEventListener('online', onOnline)
  window.removeEventListener('offline', onOffline)
})
</script>

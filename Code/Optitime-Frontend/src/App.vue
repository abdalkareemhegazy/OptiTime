<template>
  <!-- A new active role remounts the page, so it is rebuilt for that role. -->
  <RouterView :key="authStore.roleKey || 'guest'" />
  <AppGlobalLoadingOverlay />
  <StepUpDialog />
</template>

<script setup>
import { onBeforeUnmount, onMounted } from 'vue'
import { RouterView } from 'vue-router'
import AppGlobalLoadingOverlay from '@/components/common/AppGlobalLoadingOverlay.vue'
import StepUpDialog from '@/features/account/ui/components/StepUpDialog.vue'
import { useAuthStore } from '@/store/auth.store'
import { useLoadingStore } from '@/store/loading.store'

const loadingStore = useLoadingStore()
const authStore = useAuthStore()

function handleBeforeUnload(event) {
  if (!loadingStore.shouldBlockLeaving) return
  event.preventDefault()
  event.returnValue = ''
}

onMounted(() => {
  window.addEventListener('beforeunload', handleBeforeUnload)
})

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', handleBeforeUnload)
})
</script>

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

let requestSeq = 0

export const useLoadingStore = defineStore('loading', () => {
  const activeRequests = ref(0)
  const generationState = ref({
    active: false,
    algorithm: '',
    jobId: '',
    status: 'queued',
    progress: 0,
    message: '',
  })

  // Inline generation is presented by its own page, so it does not raise the overlay.
  const isLoading = computed(
    () =>
      activeRequests.value > 0 || (generationState.value.active && !generationState.value.inline),
  )
  // Server-side (inline) generation keeps running if the user leaves, and
  // polling resumes on return, so leaving is never blocked for it.
  const shouldBlockLeaving = computed(
    () => generationState.value.active && !generationState.value.inline,
  )

  function beginRequest() {
    activeRequests.value += 1
    requestSeq += 1
    return requestSeq
  }

  function endRequest() {
    activeRequests.value = Math.max(0, activeRequests.value - 1)
  }

  function startGenerationTracking(algorithm, { inline = false } = {}) {
    generationState.value = {
      active: true,
      inline,
      algorithm: `${algorithm || 'genetic'}`.toLowerCase(),
      jobId: '',
      status: 'queued',
      progress: 0,
      message: '',
    }
  }

  function updateGenerationTracking(payload = {}) {
    if (!generationState.value.active) return
    const nextStatus = `${payload.status || generationState.value.status || 'queued'}`.toLowerCase()
    generationState.value = {
      ...generationState.value,
      jobId: payload.jobId ?? generationState.value.jobId,
      status: nextStatus,
      progress: Number.isFinite(Number(payload.progress))
        ? Math.max(0, Math.min(100, Number(payload.progress)))
        : generationState.value.progress,
      queuePosition: Number.isFinite(Number(payload.queuePosition))
        ? Math.max(0, Number(payload.queuePosition))
        : (generationState.value.queuePosition ?? 0),
      // Only an explicit caller-supplied message is stored. Status text is
      // resolved through i18n at render time so it follows the active locale.
      message: payload.message ?? '',
    }
  }

  function finishGenerationTracking() {
    generationState.value = {
      active: false,
      algorithm: '',
      jobId: '',
      status: 'queued',
      progress: 0,
      message: '',
    }
  }

  return {
    isLoading,
    shouldBlockLeaving,
    activeRequests,
    generationState,
    beginRequest,
    endRequest,
    startGenerationTracking,
    updateGenerationTracking,
    finishGenerationTracking,
  }
})

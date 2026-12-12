import { computed, onMounted, ref } from 'vue'
import { adminDashboardService } from '@/features/dashboard/api/adminDashboard.service'

export function useAdminDashboard() {
  const isLoading = ref(true)
  const hasError = ref(false)
  const data = ref(null)

  const totals = computed(() => data.value?.totals ?? null)
  const term = computed(() => data.value?.term ?? null)
  const usersByRole = computed(() => data.value?.usersByRole ?? [])
  const roomsByType = computed(() => data.value?.roomsByType ?? [])
  const yearLevels = computed(() => data.value?.yearLevels ?? [])
  const readiness = computed(() => data.value?.readiness ?? [])
  const activity = computed(() => data.value?.activity ?? [])

  const readinessScore = computed(() => {
    const checks = readiness.value
    if (!checks.length) return 0
    const passed = checks.filter((c) => c.ok).length
    return Math.round((passed / checks.length) * 100)
  })

  const blockingChecks = computed(() => readiness.value.filter((c) => !c.ok))

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      data.value = await adminDashboardService.load()
    } catch {
      hasError.value = true
    } finally {
      isLoading.value = false
    }
  }

  onMounted(load)

  return {
    isLoading,
    hasError,
    totals,
    term,
    usersByRole,
    roomsByType,
    yearLevels,
    readiness,
    readinessScore,
    blockingChecks,
    activity,
    reload: load,
  }
}

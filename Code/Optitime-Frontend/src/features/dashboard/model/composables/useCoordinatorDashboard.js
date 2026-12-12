import { computed, onMounted, ref } from 'vue'
import { coordinatorDashboardService } from '@/features/dashboard/api/coordinatorDashboard.service'

/**
 * The coordinator's dashboard.
 *
 * Kept apart from the admin one because the two are built from different
 * endpoints and answer different questions: an administrator asks how big the
 * system is, a coordinator asks what is waiting for them and whether the week
 * can hold the teaching that has been planned into it.
 */
export function useCoordinatorDashboard() {
  const isLoading = ref(true)
  const hasError = ref(false)
  const data = ref(null)

  const term = computed(() => data.value?.term ?? null)
  const week = computed(
    () =>
      data.value?.week ?? {
        slots: [],
        days: [],
        dayCount: 0,
        blockedStarts: 0,
        teachingHoursPerDay: 0,
        teachingHoursPerWeek: 0,
        longestLectureMinutes: 0,
        lecturesPerInstructorPerWeek: 0,
      },
  )
  const rooms = computed(
    () => data.value?.rooms ?? { total: 0, inService: 0, outOfService: 0, seats: 0, byType: [] },
  )
  const resources = computed(() => data.value?.resources ?? { total: 0, inService: 0, units: 0 })
  const courses = computed(
    () =>
      data.value?.courses ?? {
        total: 0,
        sections: 0,
        withoutSections: 0,
        sectionsWithoutInstructor: 0,
      },
  )
  const requests = computed(
    () =>
      data.value?.requests ?? {
        total: 0,
        pending: 0,
        approved: 0,
        rejected: 0,
        waiting: [],
        apologies: 0,
        makeups: 0,
      },
  )
  const plans = computed(
    () => data.value?.plans ?? { total: 0, published: 0, drafts: 0, current: null },
  )
  const capacity = computed(
    () => data.value?.capacity ?? { placements: 0, needed: 0, rooms: 0, ratio: 0, short: false },
  )
  const readiness = computed(() => data.value?.readiness ?? [])
  const failed = computed(() => data.value?.failed ?? [])

  const readinessScore = computed(() => {
    const checks = readiness.value
    if (!checks.length) return 0
    return Math.round((checks.filter((check) => check.ok).length / checks.length) * 100)
  })

  /** What needs doing, most pressing first, each one a link to where it is done. */
  const blocking = computed(() => readiness.value.filter((check) => !check.ok))

  /** The page has something to show as soon as any source answered. */
  const isEmpty = computed(
    () =>
      !isLoading.value &&
      !hasError.value &&
      rooms.value.total === 0 &&
      courses.value.total === 0 &&
      requests.value.total === 0 &&
      plans.value.total === 0,
  )

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      data.value = await coordinatorDashboardService.load()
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
    isEmpty,
    term,
    week,
    rooms,
    resources,
    courses,
    requests,
    plans,
    capacity,
    readiness,
    readinessScore,
    blocking,
    failed,
    reload: load,
  }
}

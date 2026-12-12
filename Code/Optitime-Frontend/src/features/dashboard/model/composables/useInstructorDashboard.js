import { computed, onMounted, ref } from 'vue'
import { instructorDashboardService } from '@/features/dashboard/api/instructorDashboard.service'
import { useAuthStore } from '@/store/auth.store'

/**
 * The instructor's dashboard.
 *
 * Kept apart from the admin and coordinator ones because it is built from
 * different endpoints and answers a narrower question: what am I teaching
 * today, what is next, how heavy is this week against what I agreed to, and is
 * anything of mine waiting on somebody else.
 */
export function useInstructorDashboard() {
  const authStore = useAuthStore()

  const isLoading = ref(true)
  const hasError = ref(false)
  const data = ref(null)

  /** The teacher's own record, which carries the hours they agreed to. */
  const instructor = computed(() => authStore.user?.instructor ?? null)

  const semester = computed(() => data.value?.semester ?? null)
  const term = computed(() => data.value?.term ?? null)
  const published = computed(() => Boolean(data.value?.published))
  const sessions = computed(() => data.value?.sessions ?? [])
  const grid = computed(
    () => data.value?.grid ?? { enabledStudyDayValues: [], timeSlots: [], blockedSlotStarts: [] },
  )
  const week = computed(
    () =>
      data.value?.week ?? {
        today: 'sun',
        todaysLectures: [],
        remainingToday: [],
        current: null,
        next: null,
        nextIsToday: false,
        perDay: [],
      },
  )
  const workload = computed(
    () =>
      data.value?.load ?? {
        lectures: 0,
        minutes: 0,
        hours: 0,
        courses: 0,
        rooms: 0,
        students: 0,
        range: null,
        under: false,
        over: false,
        fill: 0,
      },
  )
  const availability = computed(
    () =>
      data.value?.availability ?? {
        declared: 0,
        preferred: 0,
        unavailable: 0,
        openHoursPerWeek: 0,
        free: 0,
        untouched: true,
      },
  )
  const requests = computed(
    () =>
      data.value?.requests ?? {
        total: 0,
        pending: 0,
        approved: 0,
        rejected: 0,
        apologies: 0,
        makeups: 0,
        waiting: [],
      },
  )
  const failed = computed(() => data.value?.failed ?? [])

  /**
   * Nothing has been published and nothing has been said: a new teacher before
   * the term starts, which is a state rather than a failure.
   */
  const isEmpty = computed(
    () =>
      !isLoading.value &&
      !hasError.value &&
      sessions.value.length === 0 &&
      requests.value.total === 0 &&
      availability.value.untouched,
  )

  /** What this person can usefully do next, if anything. */
  const prompts = computed(() => {
    const list = []
    if (availability.value.untouched) list.push('availability')
    if (!published.value) list.push('noTimetable')
    if (workload.value.over) list.push('over')
    else if (workload.value.under && workload.value.lectures > 0) list.push('under')
    return list
  })

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      data.value = await instructorDashboardService.load({ instructor: instructor.value })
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
    instructor,
    semester,
    term,
    published,
    sessions,
    grid,
    week,
    workload,
    availability,
    requests,
    prompts,
    failed,
    reload: load,
  }
}

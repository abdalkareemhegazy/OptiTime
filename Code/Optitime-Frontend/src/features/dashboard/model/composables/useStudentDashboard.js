import { computed, onMounted, ref } from 'vue'
import { studentDashboardService } from '@/features/dashboard/api/studentDashboard.service'
import { useAuthStore } from '@/store/auth.store'

/**
 * The student's dashboard.
 *
 * Kept apart from the other three because it is built from the only two
 * endpoints this role may call, and answers a narrower question: what do I have
 * today, what is next, what does this week hold, and how am I doing in it.
 */
export function useStudentDashboard() {
  const authStore = useAuthStore()

  const isLoading = ref(true)
  const hasError = ref(false)
  const data = ref(null)

  /** The student's own record: year, hours completed, standing. */
  const student = computed(() => authStore.user?.student ?? null)

  const semester = computed(() => data.value?.semester ?? null)
  const term = computed(() => data.value?.term ?? null)
  const state = computed(() => data.value?.state ?? '')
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
  const marks = computed(
    () =>
      data.value?.marks ?? {
        courses: 0,
        graded: 0,
        waiting: 0,
        average: null,
        best: null,
        rows: [],
      },
  )
  const failed = computed(() => data.value?.failed ?? [])

  /**
   * Nothing published and nothing enrolled: a student before the term begins,
   * which is a state rather than a failure.
   */
  const isEmpty = computed(
    () =>
      !isLoading.value &&
      !hasError.value &&
      sessions.value.length === 0 &&
      marks.value.courses === 0,
  )

  /** What is worth saying, if anything — each one a fact, not a chore. */
  const prompts = computed(() => {
    const list = []
    if (state.value === 'no_semester') list.push('noSemester')
    else if (state.value === 'not_published') list.push('noTimetable')
    else if (sessions.value.length === 0) list.push('noEnrolment')
    if (marks.value.waiting > 0 && marks.value.courses > 0) list.push('marksWaiting')
    return list
  })

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      data.value = await studentDashboardService.load()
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
    student,
    semester,
    term,
    state,
    published,
    sessions,
    grid,
    week,
    workload,
    marks,
    prompts,
    failed,
    reload: load,
  }
}

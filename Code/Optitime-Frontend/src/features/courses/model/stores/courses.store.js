import { defineStore } from 'pinia'
import { computed, ref, unref } from 'vue'
import { coursesService, pickCurrentSemester } from '@/features/courses/api/courses.service'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useAuthStore } from '@/store/auth.store'

/**
 * Courses and this semester's offerings.
 *
 * The coordinator timetable reads courses, semesterOfferings and
 * ensureInitialized from here, so those keep their names and row shape.
 */
export const useCoursesStore = defineStore('courses', () => {
  const courses = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  const currentSemester = ref(null)
  const semesterOfferings = ref([])
  const togglingCourseIds = ref([])
  let loadPromise = null

  const currentSemesterId = computed(() => currentSemester.value?.id ?? '')

  const coursesCount = computed(() => courses.value.length)
  const coursesWithLabCount = computed(
    () =>
      courses.value.filter((course) =>
        course.sections.some((section) => section.section_type === 'lab'),
      ).length,
  )
  const coursesWithoutLabCount = computed(() => coursesCount.value - coursesWithLabCount.value)
  const activeCoursesCount = computed(
    () => semesterOfferings.value.filter((item) => item.is_active).length,
  )
  const inactiveCoursesCount = computed(() => coursesCount.value - activeCoursesCount.value)
  const isCourseToggleInFlight = computed(
    () => (courseId) => togglingCourseIds.value.includes(courseId),
  )

  async function facultiesList() {
    // Only to name each course's faculty and department. The coordinator keeps
    // the catalogue but may not read the organisation chart, and asking anyway
    // fired two requests that could only ever be refused; the rows simply carry
    // no place name instead.
    if (!useAuthStore().hasPermission('faculties.view')) return []

    const organization = useOrganizationStore()
    await organization.ensureInitialized()
    return unref(organization.faculties) ?? []
  }

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      const faculties = await facultiesList()
      const [rows, semesters] = await Promise.all([
        coursesService.getCourses(faculties),
        coursesService.getSemesters(),
      ])
      courses.value = rows
      currentSemester.value = pickCurrentSemester(semesters)
      semesterOfferings.value = await coursesService.getCourseOfferingsBySemester(
        currentSemesterId.value,
      )
      initialized.value = true
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value) return Promise.resolve(true)
    if (!loadPromise) loadPromise = refresh().finally(() => (loadPromise = null))
    return loadPromise
  }

  function isCourseActiveThisSemester(courseId) {
    return Boolean(semesterOfferings.value.find((item) => item.course_id === courseId)?.is_active)
  }

  /**
   * Throws the API error on failure; the caller turns it into a message.
   *
   * @returns {Promise<{ course: object, removedDraftSessions: number }>}
   */
  async function saveCourse(id, draft) {
    const faculties = await facultiesList()
    const result = await coursesService.saveCourse(id, draft, faculties)
    courses.value = id
      ? courses.value.map((item) => (item.id === id ? result.course : item))
      : [...courses.value, result.course]
    return result
  }

  /** @returns {Promise<number>} lectures removed from draft timetables */
  async function removeCourse(id) {
    const removed = await coursesService.deleteCourse(id)
    courses.value = courses.value.filter((item) => item.id !== id)
    semesterOfferings.value = semesterOfferings.value.filter((item) => item.course_id !== id)
    // Other courses may have listed it as a prerequisite count.
    return removed
  }

  async function refreshCurrentSemesterOfferings() {
    semesterOfferings.value = await coursesService.getCourseOfferingsBySemester(
      currentSemesterId.value,
    )
  }

  /** Throws the API error on failure. */
  async function toggleCourseActivation(courseId) {
    if (!currentSemesterId.value || togglingCourseIds.value.includes(courseId)) return null
    togglingCourseIds.value = [...togglingCourseIds.value, courseId]
    try {
      const updated = await coursesService.setCourseOfferingActivation({
        semesterId: currentSemesterId.value,
        courseId,
        isActive: !isCourseActiveThisSemester(courseId),
      })
      if (!updated?.id) return null
      semesterOfferings.value = semesterOfferings.value.some((item) => item.id === updated.id)
        ? semesterOfferings.value.map((item) => (item.id === updated.id ? updated : item))
        : [...semesterOfferings.value, updated]
      return updated
    } finally {
      togglingCourseIds.value = togglingCourseIds.value.filter((id) => id !== courseId)
    }
  }

  function resetCache() {
    courses.value = []
    semesterOfferings.value = []
    currentSemester.value = null
    initialized.value = false
    loadError.value = false
  }

  return {
    courses,
    initialized,
    loading,
    loadError,
    currentSemester,
    currentSemesterId,
    semesterOfferings,
    coursesCount,
    coursesWithLabCount,
    coursesWithoutLabCount,
    activeCoursesCount,
    inactiveCoursesCount,
    isCourseToggleInFlight,
    refresh,
    ensureInitialized,
    isCourseActiveThisSemester,
    saveCourse,
    removeCourse,
    refreshCurrentSemesterOfferings,
    toggleCourseActivation,
    resetCache,
  }
})

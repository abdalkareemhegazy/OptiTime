import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useCoordinatorScheduleStore } from '@/features/coordinator-schedule/model/stores/coordinatorSchedule.store'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useAuthStore } from '@/store/auth.store'
import { useLoadingStore } from '@/store/loading.store'

export function useCoordinatorWeeklySchedulePage() {
  const scheduleStore = useCoordinatorScheduleStore()
  const coursesStore = useCoursesStore()
  const instructorsStore = useInstructorsStore()
  const organizationStore = useOrganizationStore()
  const roomsStore = useRoomsStore()
  const loadingStore = useLoadingStore()
  const authStore = useAuthStore()
  // A job started earlier (another page, a reload) resumes once data is loaded.
  scheduleStore.ensureInitialized().then(() => scheduleStore.resumeGeneration())

  const selectedAlgorithm = ref('genetic')
  /** The review lives in the store, so a result is still waiting after leaving the page. */
  const previewOpen = computed(
    () => scheduleStore.reviewPending && Boolean(scheduleStore.generatedDraft),
  )

  const {
    loading,
    saving,
    publishing,
    generating,
    initialized,
    editableDraft,
    generatedDraft,
    activeSemester,
    enabledStudyDayValues,
    timeSlots,
    stepMinutes,
    defaultMeetingMinutes,
    dayWindows,
    kpis,
    planStatus,
    hasUnsavedChanges,
    lastGenerationStats,
    lastGenerationFailure,
    activeJob,
    seatShortfalls,
    referenceGaps,
    strandedSessions,
    scopeFacultyId,
    scopeDepartmentId,
    lastPublishProblem,
  } = storeToRefs(scheduleStore)

  /**
   * The colleges a week can be built for. Empty until the structure loads, and
   * the picker hides itself rather than offering a single meaningless choice.
   */
  const faculties = computed(() =>
    (organizationStore.faculties ?? []).filter((item) => item?.is_active !== false),
  )
  const canScopeByFaculty = computed(() => faculties.value.length > 1)

  /**
   * The departments a week can be built for: those of the chosen college, or
   * every one of them while no college is chosen. A week for one department is
   * what a department head actually asks for.
   */
  const departments = computed(() => {
    const all = (organizationStore.departments ?? []).filter((item) => item?.is_active !== false)
    if (!scopeFacultyId.value) return all
    return all.filter((item) => `${item.faculty_id || ''}` === scopeFacultyId.value)
  })
  const canScopeByDepartment = computed(() => departments.value.length > 1)

  /** Every department, whatever college is chosen — for naming them anywhere. */
  const allDepartments = computed(() => organizationStore.departments ?? [])

  /** Live job state (status, progress) while the generator runs. */
  const generation = computed(() => loadingStore.generationState)

  const canUpdate = computed(() => authStore.hasPermission('schedules.update'))
  const canSeeFaculties = computed(() => authStore.hasPermission('faculties.view'))
  const canSeeCourses = computed(() => authStore.hasPermission('courses.view'))
  const canGenerate = computed(() => authStore.hasPermission('schedule.generate'))
  const canPublish = computed(() => authStore.hasPermission('schedules.publish'))

  /* ---- Lookups the board sessions do not carry themselves ------------------ */

  const sectionIndex = computed(() => {
    const index = new Map()
    for (const course of coursesStore.courses) {
      for (const section of course.sections ?? []) index.set(section.id, section)
    }
    return index
  })

  const roomIndex = computed(() => new Map(roomsStore.rooms.map((room) => [room.id, room])))

  /** What a hand-placed lecture can be built out of. */
  const offeredCourses = computed(() =>
    coursesStore.courses.filter((course) => coursesStore.isCourseActiveThisSemester(course.id)),
  )
  const allRooms = computed(() => roomsStore.rooms)
  const allInstructors = computed(() => instructorsStore.instructors)

  function sectionOf(session) {
    return sectionIndex.value.get(session?.section_id) ?? null
  }

  function roomOf(session) {
    return roomIndex.value.get(session?.room_id) ?? null
  }

  /* ---- Actions ---------------------------------------------------------------- */

  /**
   * Runs the generator. The preview opens whenever a schedule came back, even
   * if it has conflicts, so they can be seen rather than hidden behind an error.
   */
  async function generate() {
    const valid = await scheduleStore.generateSchedule(selectedAlgorithm.value)
    return { valid, produced: Boolean(scheduleStore.generatedDraft) }
  }

  async function confirmGenerated() {
    return scheduleStore.confirmAndSaveGeneratedSchedule()
  }

  function cancelPreview() {
    scheduleStore.clearGeneratedDraft()
  }

  return {
    loading,
    saving,
    publishing,
    generating,
    initialized,
    selectedAlgorithm,
    faculties,
    canScopeByFaculty,
    canSeeFaculties,
    referenceGaps,
    scopeFacultyId,
    scopeDepartmentId,
    departments,
    allDepartments,
    canScopeByDepartment,
    inScope: scheduleStore.inScope,
    previewOpen,
    editableDraft,
    generatedDraft,
    activeSemester,
    enabledStudyDayValues,
    timeSlots,
    stepMinutes,
    defaultMeetingMinutes,
    dayWindows,
    kpis,
    planStatus,
    hasUnsavedChanges,
    lastGenerationStats,
    lastGenerationFailure,
    activeJob,
    strandedSessions,
    generation,
    seatShortfalls,
    canUpdate,
    canSeeCourses,
    canGenerate,
    canPublish,
    offeredCourses,
    allRooms,
    allInstructors,
    addSession: scheduleStore.addSession,
    removeSession: scheduleStore.removeSession,
    clearSessions: scheduleStore.clearSessions,
    sectionOf,
    roomOf,
    analyzeDraft: scheduleStore.analyzeDraft,
    moveSession: scheduleStore.moveSession,
    moveGeneratedSession: scheduleStore.moveGeneratedSession,
    lastPublishProblem,
    planDraftRepair: scheduleStore.planDraftRepair,
    saveChanges: scheduleStore.saveEditableDraft,
    publishDraft: scheduleStore.publishEditableDraft,
    getLectureStudents: scheduleStore.getLectureStudents,
    generate,
    confirmGenerated,
    cancelPreview,
  }
}

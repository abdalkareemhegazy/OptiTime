import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useCoordinatorScheduleStore } from '@/features/coordinator-schedule/model/stores/coordinatorSchedule.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useAuthStore } from '@/store/auth.store'
import { useGenerationStore } from '@/store/generation.store'

export function useCoordinatorWeeklySchedulePage() {
  const scheduleStore = useCoordinatorScheduleStore()
  const instructorsStore = useInstructorsStore()
  const organizationStore = useOrganizationStore()
  const roomsStore = useRoomsStore()
  const generationStore = useGenerationStore()
  const authStore = useAuthStore()
  const route = useRoute()
  // A job started earlier (another page, a reload) resumes once data is loaded.
  // A version asked for (from the versions page, a notice) is the one opened,
  // and a term asked for is the one the board builds (Phase 6, step 6).
  scheduleStore
    .ensureInitialized({
      versionId: String(route.query.version ?? ''),
      termId: String(route.query.term ?? ''),
    })
    .then(() => scheduleStore.resumeGeneration())

  // Build, mend, polish: it answers with a week whatever the data (the others
  // remain, for comparing).
  const selectedAlgorithm = ref('hybrid')
  /** The review lives in the store, so a result is still waiting after leaving the page. */
  const previewOpen = computed(
    () => scheduleStore.reviewPending && Boolean(scheduleStore.generatedDraft),
  )

  const {
    loading,
    saving,
    generating,
    initialized,
    editableDraft,
    editableAnalysis,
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
    stoppingGeneration,
    referenceGaps,
    strandedSessions,
    scopeFacultyId,
    scopeDepartmentId,
    lastSaveError,
    lastSaveFailure,
    version,
    termVersions,
    versionsCan,
    versionEditable,
    boardTerms,
    catalogCourses,
    activeCourseIds,
    boardAvailability,
    requirementsState,
    unplaced,
    serverCheck,
    generationMode,
    relaxRule,
    preRunCheck,
    runHistory,
    relaxedProposals,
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
  const generation = computed(() => generationStore.run)

  const canUpdate = computed(() => authStore.hasPermission('schedules.update'))
  const canSeeFaculties = computed(() => authStore.hasPermission('faculties.view'))
  const canGenerate = computed(() => authStore.hasPermission('schedule.generate'))
  /** Sends a version for approval (Phase 6, step 5): whoever prepares the timetable. */
  const canSubmit = computed(() => authStore.hasPermission('schedules.submit'))
  const canCreateVersion = computed(
    () => Boolean(versionsCan.value.create) && authStore.hasPermission('schedules.create'),
  )

  /* ---- Lookups the board sessions do not carry themselves ------------------ */

  // The board term's own sections (Phase 6, step 6), not only the running term's.
  const sectionIndex = computed(() => {
    const index = new Map()
    for (const course of catalogCourses.value) {
      for (const section of course.sections ?? []) index.set(section.id, section)
    }
    return index
  })

  const roomIndex = computed(() => new Map(roomsStore.rooms.map((room) => [room.id, room])))

  /** What a hand-placed lecture can be built out of: the board term's offered courses. */
  const offeredCourses = computed(() =>
    catalogCourses.value.filter((course) => activeCourseIds.value.has(course.id)),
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
  /**
   * @param {{ conflictIds?: Set<string>, relax?: string }} [options] the lectures caught
   *   in a clash, for a run that builds only those again (Phase 6, step 7)
   */
  async function generate(options = {}) {
    const valid = await scheduleStore.generateSchedule(selectedAlgorithm.value, options)
    return { valid, produced: Boolean(scheduleStore.generatedDraft) }
  }

  /** Stops the run under way; nothing it built is kept. */
  async function stopGeneration() {
    return scheduleStore.cancelGeneration()
  }

  function cancelPreview() {
    scheduleStore.clearGeneratedDraft()
  }

  return {
    loading,
    saving,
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
    editableAnalysis,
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
    stoppingGeneration,
    strandedSessions,
    generation,
    canUpdate,
    canGenerate,
    canSubmit,
    canCreateVersion,
    lastSaveError,
    lastSaveFailure,
    version,
    termVersions,
    versionEditable,
    boardTerms,
    switchTerm: scheduleStore.switchTerm,
    boardAvailability,
    requirementsState,
    loadRequirements: scheduleStore.loadRequirements,
    unplaced,
    serverCheck,
    generationMode,
    relaxRule,
    preRunCheck,
    runHistory,
    relaxedProposals,
    checkBeforeRun: scheduleStore.checkBeforeRun,
    loadRunHistory: scheduleStore.loadRunHistory,
    openRun: scheduleStore.openRun,
    restoreSession: scheduleStore.restoreSession,
    setSessionWeeks: scheduleStore.setSessionWeeks,
    setSessionLock: scheduleStore.setSessionLock,
    resizeSession: scheduleStore.resizeSession,
    switchVersion: scheduleStore.switchVersion,
    startVersion: scheduleStore.startVersion,
    reloadVersion: scheduleStore.reloadVersion,
    refreshVersion: scheduleStore.refreshVersion,
    refreshVersions: scheduleStore.refreshVersions,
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
    ignoreConflict: scheduleStore.ignoreConflict,
    restoreConflict: scheduleStore.restoreConflict,
    suggestFixes: scheduleStore.suggestFixes,
    planDraftRepair: scheduleStore.planDraftRepair,
    saveChanges: scheduleStore.saveEditableDraft,
    generate,
    stopGeneration,
    acceptGenerated: scheduleStore.acceptGenerated,
    cancelPreview,
  }
}

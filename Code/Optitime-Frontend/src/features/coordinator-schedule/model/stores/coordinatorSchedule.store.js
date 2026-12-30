import { defineStore } from 'pinia'
import { computed, ref, shallowRef, watch } from 'vue'
import { coordinatorScheduleService } from '@/features/coordinator-schedule/api/coordinatorSchedule.service'
import { lecturesOf } from '@/features/coordinator-schedule/api/weekAnswers'
import { scheduleBoardService } from '@/features/coordinator-schedule/api/scheduleBoard.service'
import {
  boardSessionsToKeptPayload,
  boardSessionsToLockedPayload,
  deriveWeeklyBoardGrid,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { coursesService } from '@/features/courses/api/courses.service'
import { planRepair } from '@/features/coordinator-schedule/lib/scheduleRepair'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import i18n from '@/i18n'
import { isLabRoom } from '@/features/rooms/lib/roomDirectory'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import { apiErrorCode } from '@/lib/apiErrors'
import { dayIsOpen } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { useAuthStore } from '@/store/auth.store'
import { useGenerationStore } from '@/store/generation.store'
import { localName } from '@/lib/names'
import { toMinutes, toTime } from '@/lib/clock'

function ensureArray(value) {
  return Array.isArray(value) ? value : []
}

/** How long a lecture lasts, in minutes; zero when it does not say. */
function sessionMinutes(session) {
  const span =
    toMinutes(`${session?.end || ''}`.trim()) - toMinutes(`${session?.start || ''}`.trim())
  return Number.isFinite(span) && span > 0 ? span : 0
}

function cloneDraft(draft) {
  return {
    semester_id: draft?.semester_id ?? '',
    sessions: ensureArray(draft?.sessions).map((item) => ({ ...item })),
  }
}

function sleep(ms) {
  return new Promise((resolve) => {
    setTimeout(resolve, ms)
  })
}

function normalizeText(value) {
  return `${value || ''}`.trim().toLowerCase()
}

export const useCoordinatorScheduleStore = defineStore('coordinatorSchedule', () => {
  const initialized = ref(false)
  const loading = ref(false)
  const saving = ref(false)
  const generating = ref(false)
  // A change to the week makes a new one; nothing of it is changed in place. So the thousands
  // of lectures in it need not be watched one by one.
  const editableDraft = shallowRef({ semester_id: '', sessions: [] })
  const generatedDraft = shallowRef(null)
  const validationErrors = shallowRef([])
  const conflictSessionIds = shallowRef([])

  /**
   * What the next generation covers: a college, or one department inside it,
   * '' meaning everything. A department head wants their own week, not the
   * whole institution's, and a narrower problem is also a faster and
   * better-packed one.
   *
   * The scope is not only an instruction to the generator. It also decides
   * what the board shows, so that choosing Informatics and then Business
   * Administration does not leave the first department's week on screen while
   * the second is being built.
   */
  const scopeFacultyId = ref('')
  const scopeDepartmentId = ref('')

  /** Keeps hand-placed lectures apart from one another before they are saved. */
  let manualCounter = 0

  /**
   * Reference lists the board needs but could not load, so the page can say
   * which checks it could not run instead of quietly passing or failing them.
   */
  const referenceGaps = shallowRef([])

  const activePlanId = ref('')
  const planStatus = ref('draft')
  const lastSaveError = ref('')
  /** The last refusal of a save, as the server sent it, for the page to put in words. */
  const lastSaveFailure = shallowRef(null)

  /* ---- Versions (Phase 6, step 5) ------------------------------------------------------
     A term's timetable is kept as numbered versions with a workflow, and the
     board works on one at a time: changed while it is a draft or returned,
     submitted for approval from here, and read only once submitted, approved
     or published. */

  /** The version on the board, as the server presents it; null before the term has one. */
  const version = shallowRef(null)
  /** The term's versions the person can see, for moving between them. */
  const termVersions = shallowRef([])
  /** What the person may do with the term's versions: { create, review }. */
  const versionsCan = shallowRef({ create: false, review: false })
  /** The faculties a version may be made for. */
  const versionFaculties = shallowRef([])

  /**
   * Whether the week on the board can be changed: a draft or a returned
   * version the person reaches, or — before the term has any version — by
   * whoever may make one, its first save making it.
   */
  const versionEditable = computed(() => {
    if (!version.value) return Boolean(versionsCan.value.create)
    return Boolean(version.value.can?.update)
  })
  // Positions as last loaded or saved; anything else is an unsaved change.
  const savedSignature = ref('')
  /** @type {import('vue').Ref<{ algorithm: string, durationMs: number, finishedAt: string }|null>} */
  const lastGenerationStats = shallowRef(null)
  /** @type {import('vue').Ref<{ code: string, reason?: string, hardViolations?: number }|null>} */
  const lastGenerationFailure = shallowRef(null)
  /** @type {import('vue').Ref<{ jobId: string, algorithm: string, startedAt: number, userId: string, semesterId: string }|null>} */
  const activeJob = shallowRef(null)
  /** A stop has been asked for and the server has not answered yet. */
  const stoppingGeneration = ref(false)
  /** A generated result is waiting to be reviewed (survives leaving the page). */
  const reviewPending = ref(false)
  /** @type {import('vue').Ref<Record<string, unknown>|null>} */
  const lastGenerationRequest = shallowRef(null)
  /**
   * What the next run builds (Phase 6, step 7): every lecture not locked
   * ('all'), only those still missing from the week ('missing'), or those
   * and the ones caught in a clash ('conflicts') — the rest kept as it is.
   */
  const generationMode = ref('all')
  /** A hard rule the next run may let bend, as a heavy wish; '' for none. */
  const relaxRule = ref('')
  /**
   * What a run would start from, asked before running it.
   * @type {import('vue').ShallowRef<{ state: 'idle'|'checking'|'ready'|'failed', data: Record<string, any>|null, key: string }>}
   */
  const preRunCheck = shallowRef({ state: 'idle', data: null, key: '' })
  /**
   * The reader's latest runs for the term, without their weeks.
   * @type {import('vue').ShallowRef<{ state: 'idle'|'loading'|'ready'|'failed', items: Array<Record<string, any>> }>}
   */
  const runHistory = shallowRef({ state: 'idle', items: [] })
  /**
   * Lectures an accepted run placed only by bending the rule it let bend:
   * not saved, but offered where the run put them, once that is settled.
   * @type {import('vue').Ref<Array<Record<string, any>>>}
   */
  const relaxedProposals = shallowRef([])
  /** @type {import('vue').Ref<Record<string, unknown>|null>} */
  const scheduleBoardContext = shallowRef(null)

  const coursesStore = useCoursesStore()
  const instructorsStore = useInstructorsStore()
  const roomsStore = useRoomsStore()
  const organizationStore = useOrganizationStore()
  const semestersStore = useSemestersStore()
  const generationStore = useGenerationStore()

  /* ---- The term the board builds (Phase 6, step 6) ------------------------------------
     The board used to work on the running term only, while a timetable is
     prepared for the next one. It now works on the term chosen: the one an
     opened version belongs to, the one asked for, the one last worked on, else
     the term whose timetable is being built. Its courses, sections and
     offerings are that term's own. */

  const boardTermId = ref('')
  /** The terms a timetable is built for: those not closed, from the versions overview. */
  const boardTerms = shallowRef([])
  /** The board term's courses (with that term's sections) and offerings, when it is not the running one. */
  const termCatalog = shallowRef({ semesterId: '', courses: null, offerings: null })

  /** The term on the board; the running one until the board knows better. */
  const activeSemester = computed(() => {
    const id = boardTermId.value
    if (id) {
      return (
        semestersStore.semesters.find((item) => item.id === id) ??
        boardTerms.value.find((item) => item.id === id) ??
        null
      )
    }
    return semestersStore.semesters.find((item) => item.is_active) ?? null
  })

  const usesOwnCatalog = computed(
    () =>
      Boolean(termCatalog.value.courses) &&
      termCatalog.value.semesterId === `${activeSemester.value?.id ?? ''}`,
  )
  /** The courses a lecture of the board term is built from, with that term's sections. */
  const catalogCourses = computed(() =>
    usesOwnCatalog.value ? termCatalog.value.courses : coursesStore.courses,
  )
  /** The board term's offerings. */
  const catalogOfferings = computed(() =>
    usesOwnCatalog.value ? (termCatalog.value.offerings ?? []) : coursesStore.semesterOfferings,
  )

  /** Reads a term's own courses and offerings, unless it is the term the courses store holds. */
  async function loadCatalog(semesterId) {
    if (!semesterId || semesterId === `${coursesStore.currentSemesterId || ''}`) {
      termCatalog.value = { semesterId: '', courses: null, offerings: null }
      return
    }
    try {
      const faculties = useAuthStore().hasPermission('faculties.view')
        ? (organizationStore.faculties ?? [])
        : []
      const [courses, offerings] = await Promise.all([
        coursesService.getCourses(faculties, semesterId),
        coursesService.getCourseOfferingsBySemester(semesterId),
      ])
      termCatalog.value = { semesterId, courses, offerings }
    } catch {
      // The checks that need them say they could not be run.
      termCatalog.value = { semesterId, courses: [], offerings: [] }
    }
  }

  function termMemoryKey() {
    return `optitime.boardTerm.${currentUserId()}`
  }

  function rememberTerm(id) {
    try {
      if (id) window.localStorage.setItem(termMemoryKey(), id)
    } catch {
      // Storage unavailable (private mode): the board picks the term itself.
    }
  }

  function rememberedTerm() {
    try {
      return window.localStorage.getItem(termMemoryKey()) || ''
    } catch {
      return ''
    }
  }

  /**
   * Which term the board opens on: the one an asked-for version belongs to,
   * the one asked for by address, the one last worked on while it is still
   * open, else the term whose timetable is being built — the versions' own
   * default; the running term when the versions cannot be read.
   *
   * @param {Record<string, unknown>|null} general the versions' own overview, null when it cannot be read
   * @returns {Promise<{ id: string, overview: Record<string, unknown>|null }>}
   */
  async function chooseBoardTerm(general, { versionId = '', termId = '' } = {}) {
    const running = `${semestersStore.semesters.find((item) => item.is_active)?.id ?? ''}`
    if (!general) return { id: running, overview: null }
    boardTerms.value = Array.isArray(general.terms) ? general.terms : []
    const open = new Set(boardTerms.value.map((item) => `${item.id}`))
    const known = (id) => open.has(id) || semestersStore.semesters.some((item) => item.id === id)
    const pick = (id) => ({ id, overview: id === `${general.term?.id ?? ''}` ? general : null })

    if (versionId) {
      try {
        const asked = await scheduleVersionsService.show(versionId)
        if (asked?.semester_id) return pick(`${asked.semester_id}`)
      } catch {
        // A version that cannot be read opens nothing; the term is chosen as usual.
      }
    }
    if (termId && known(termId)) return pick(termId)
    const remembered = rememberedTerm()
    if (remembered && open.has(remembered)) return pick(remembered)
    return pick(`${general.term?.id ?? running}`)
  }

  /* ---- What the board weighs a move against (Phase 6, step 6) --------------------------- */

  /** The faculty whose version the board context was read for, to read it again when it changes. */
  let contextFacultyId = ''

  /**
   * The grid, and for the board term the closed hours and other faculties'
   * timetables. Read again for another faculty's version, a failure keeps the
   * grid the board already has: the week must not be cut to a default one.
   */
  async function loadBoardContext(semesterId = '', facultyId = '') {
    contextFacultyId = facultyId
    try {
      scheduleBoardContext.value = await scheduleBoardService.getCoordinatorScheduleBoardContext({
        semesterId,
        facultyId,
      })
    } catch {
      // Nothing read before: the board says what it could not check, as it did.
    }
  }

  /**
   * The times each teacher closed for the term, and what the other faculties'
   * versions in force hold: a teacher busy elsewhere, a room taken elsewhere.
   */
  const boardAvailability = computed(() => {
    const raw = scheduleBoardContext.value?.availability
    const byId = (source) =>
      new Map(
        Object.entries(source && typeof source === 'object' ? source : {}).map(([id, list]) => [
          id,
          Array.isArray(list) ? list : [],
        ]),
      )
    return {
      closed: byId(raw?.teachers),
      teachersElsewhere: byId(raw?.elsewhere?.teachers),
      roomsElsewhere: byId(raw?.elsewhere?.rooms),
    }
  })

  /** Departments by id, for deciding which week a lecture belongs to. */
  const departmentById = computed(
    () => new Map((organizationStore.departments ?? []).map((item) => [item.id, item])),
  )

  /**
   * Which college and department a lecture belongs to, through its course.
   *
   * A session carries a course, and a course belongs to a department which
   * belongs to a college; the board needs the other two to answer "is this
   * lecture part of the week I am looking at".
   */
  const scopeOfCourse = computed(() => {
    const index = new Map()
    for (const course of catalogCourses.value) {
      const departmentId = `${course.department_id || ''}`
      const department = departmentById.value.get(departmentId)
      index.set(course.id, {
        departmentId,
        facultyId: `${department?.faculty_id || ''}`,
      })
    }
    return index
  })

  /**
   * Whether a lecture belongs to the week currently in scope.
   *
   * With no scope chosen every lecture belongs. A lecture whose course cannot
   * be placed in the structure is kept rather than hidden: dropping a lecture
   * silently is worse than showing one that may not belong.
   */
  function inScope(session) {
    if (!scopeDepartmentId.value && !scopeFacultyId.value) return true
    const where = scopeOfCourse.value.get(`${session?.course_id || ''}`)
    if (!where) return true
    if (scopeDepartmentId.value) return where.departmentId === scopeDepartmentId.value
    return where.facultyId === scopeFacultyId.value
  }

  const boardGrid = computed(() => deriveWeeklyBoardGrid(scheduleBoardContext.value))

  const enabledStudyDayValues = computed(() => boardGrid.value.enabledStudyDayValues)

  const timeSlots = computed(() => boardGrid.value.timeSlots)

  const blockedSlotStarts = computed(() => boardGrid.value.blockedSlotStarts)

  /** How far apart the start times are, and how long a lecture lasts by default. */
  const stepMinutes = computed(() => boardGrid.value.stepMinutes ?? 30)

  const defaultMeetingMinutes = computed(() => boardGrid.value.defaultMeetingMinutes ?? 60)

  /** The start times a lecture may begin at. */
  const openSlotStarts = computed(
    () => new Set(timeSlots.value.filter((item) => !item.blocked).map((item) => item.start)),
  )

  /** When each day is open; empty for a day nobody has shaped. */
  const dayWindows = computed(() => boardGrid.value.dayWindows ?? {})

  const dayEndMinutes = computed(() => {
    const last = timeSlots.value[timeSlots.value.length - 1]
    return last ? toMinutes(last.end) : NaN
  })

  /**
   * Whether a lecture of this length may sit here.
   *
   * A lecture is no longer one cell of the board: it starts on one of the
   * grid's start times and runs for as long as it runs, so what matters is
   * that it begins on a start time and that the whole of it fits before the
   * day ends and clear of the breaks. A two-hour lecture at 08:00 is legal on
   * a half-hour grid, and the next one may begin at 10:00.
   */
  function slotFits(start, end, day = '') {
    const from = toMinutes(start)
    const to = toMinutes(end)
    if (!Number.isFinite(from) || !Number.isFinite(to) || to <= from) return false
    if (!openSlotStarts.value.has(start)) return false
    if (Number.isFinite(dayEndMinutes.value) && to > dayEndMinutes.value) return false
    // A day may be shaped — a half-day Thursday, an evening session — and
    // then a lecture has to sit inside one of its open stretches.
    if (day && !dayIsOpen(dayWindows.value, day, from, to)) return false

    return !timeSlots.value.some(
      (slot) => slot.blocked && toMinutes(slot.start) < to && from < toMinutes(slot.end),
    )
  }

  const activeCourseIds = computed(
    () =>
      new Set(
        catalogOfferings.value
          .filter((item) => item.semester_id === activeSemester.value?.id && item.is_active)
          .map((item) => item.course_id),
      ),
  )

  /**
   * Every pair of lectures in one list that share a moment in time.
   *
   * Comparing each lecture only with the one before it misses the long one:
   * a lecture from eight to twelve, then one at nine and another at eleven,
   * sorts as three in a row, and the third starts after the second ends — so
   * the clash with the four-hour lecture underneath them both went unreported.
   * What matters is the latest end seen so far, not the previous one.
   *
   * @param {Array<{start: number, end: number, id: string}>} intervals
   * @returns {Set<string>} the ids of every lecture caught in an overlap
   */
  function overlappingIds(intervals) {
    const sorted = [...intervals].sort((a, b) => a.start - b.start)
    const caught = new Set()
    for (let index = 1; index < sorted.length; index += 1) {
      const current = sorted[index]
      // Only the ones that really reach into it, which is why this walks back
      // rather than keeping a single running maximum: the offenders have to be
      // named, not just counted.
      for (let before = index - 1; before >= 0; before -= 1) {
        if (sorted[before].end <= current.start) continue
        if (sorted[before].id) caught.add(sorted[before].id)
        if (current.id) caught.add(current.id)
      }
    }
    return caught
  }

  function analyzeDraft(draft) {
    const errors = []
    const conflicted = new Set()
    const daySet = new Set(enabledStudyDayValues.value)
    const roomIndex = new Map()
    const instructorIndex = new Map()

    const roomById = new Map(roomsStore.rooms.map((item) => [item.id, item]))
    const instructorById = new Map(instructorsStore.instructors.map((item) => [item.id, item]))
    const courseById = new Map(catalogCourses.value.map((item) => [item.id, item]))

    // A list that never arrived cannot prove a session wrong. Each of these
    // checks asks "is this room / teacher / course one I know of", and answers
    // no for everything when the list behind it is empty — so a single refused
    // request used to mark every lecture in a generated week as a conflict,
    // which read as though the generator had produced nothing but clashes.
    // Absence of data is not evidence of a clash: the check is skipped and the
    // gap reported instead, while the room and instructor overlap checks below
    // carry on, since those read the draft itself. (Students' clashes are the
    // server's to find: it knows who sits in each section.)
    const known = {
      rooms: roomById.size > 0,
      instructors: instructorById.size > 0,
      courses: courseById.size > 0,
      offerings: activeCourseIds.value.size > 0,
    }
    const sessions = ensureArray(draft?.sessions)
    // A list matters only when there is a lecture to check against it: an
    // empty week on a catalogue with no courses yet was told, on every visit,
    // that the courses had not arrived. Nor is a list this role may not read
    // one that failed to arrive.
    const auth = useAuthStore()
    const mayRead = {
      rooms: auth.hasPermission('rooms.view'),
      instructors: auth.hasPermission('instructors.view'),
    }
    const gaps = sessions.length
      ? Object.entries(known)
          .filter(([name, loaded]) => !loaded && mayRead[name] !== false)
          .map(([name]) => name)
      : []
    for (const session of sessions) {
      const sessionId = `${session?.id || ''}`.trim()
      const day = `${session?.day || ''}`.trim()
      const start = `${session?.start || ''}`.trim()
      const end = `${session?.end || ''}`.trim()
      const courseId = `${session?.course_id || ''}`.trim()
      const sectionId = `${session?.section_id || ''}`.trim()
      const instructorId = `${session?.instructor_id || ''}`.trim()
      const roomId = `${session?.room_id || ''}`.trim()
      const startMinutes = toMinutes(start)
      const endMinutes = toMinutes(end)

      if (!day || !daySet.has(day)) {
        errors.push('invalid-day')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      if (
        !Number.isFinite(startMinutes) ||
        !Number.isFinite(endMinutes) ||
        startMinutes >= endMinutes
      ) {
        errors.push('invalid-time-range')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      if (!slotFits(start, end, day)) {
        errors.push('invalid-slot')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      if (!courseId || !sectionId || !instructorId || !roomId) {
        errors.push('missing-relations')
        if (sessionId) conflicted.add(sessionId)
        continue
      }

      const roomEntity = roomById.get(roomId)
      // Out of service itself, or in a building that is closed.
      if (
        known.rooms &&
        (!roomEntity || roomEntity.status !== 'available' || roomEntity.in_service === false)
      ) {
        errors.push('room-unavailable')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      const instructorEntity = instructorById.get(instructorId)
      if (known.instructors && (!instructorEntity || !instructorEntity.is_active)) {
        errors.push('instructor-unavailable')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      const courseEntity = courseById.get(courseId)
      if (known.courses && !courseEntity) {
        errors.push('course-inactive')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      if (known.offerings && !activeCourseIds.value.has(courseId)) {
        errors.push('course-inactive')
        if (sessionId) conflicted.add(sessionId)
        continue
      }

      const section = courseEntity
        ? (courseEntity.sections ?? []).find((item) => item.id === sectionId)
        : null
      if (courseEntity && !section) {
        errors.push('section-missing')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      if (
        section &&
        known.instructors &&
        (!Array.isArray(section.instructor_ids) || !section.instructor_ids.includes(instructorId))
      ) {
        errors.push('section-instructor-mismatch')
        if (sessionId) conflicted.add(sessionId)
        continue
      }
      const requiresLab = section
        ? section.section_type === 'lab'
        : Boolean(session?.is_lab ?? session?.requires_lab)
      // A lab of any kind — computer, engineering — takes a practical section,
      // as the server's own rule has it; only the old single type was looked for.
      if (requiresLab && roomEntity && !isLabRoom(roomEntity)) {
        errors.push('room-type-mismatch')
        if (sessionId) conflicted.add(sessionId)
        continue
      }

      const roomKey = `${day}|${roomId}`
      const instructorKey = `${day}|${instructorId}`

      if (!roomIndex.has(roomKey)) roomIndex.set(roomKey, [])
      if (!instructorIndex.has(instructorKey)) instructorIndex.set(instructorKey, [])

      roomIndex.get(roomKey).push({ start: startMinutes, end: endMinutes, id: sessionId })
      instructorIndex
        .get(instructorKey)
        .push({ start: startMinutes, end: endMinutes, id: sessionId })
    }

    for (const intervals of roomIndex.values()) {
      const caught = overlappingIds(intervals)
      if (caught.size) {
        errors.push('room-overlap')
        for (const id of caught) conflicted.add(id)
      }
    }
    for (const intervals of instructorIndex.values()) {
      const caught = overlappingIds(intervals)
      if (caught.size) {
        errors.push('instructor-overlap')
        for (const id of caught) conflicted.add(id)
      }
    }

    return {
      errors,
      conflictIds: [...conflicted],
      gaps,
    }
  }

  const editableAnalysis = computed(() => analyzeDraft(editableDraft.value))

  function validateDraft(draft) {
    const analysis = draft === editableDraft.value ? editableAnalysis.value : analyzeDraft(draft)
    validationErrors.value = analysis.errors
    conflictSessionIds.value = analysis.conflictIds
    referenceGaps.value = analysis.gaps
    return analysis.errors.length === 0
  }

  /**
   * A name in the reading language, Arabic first.
   *
   * The board used to take `name_en` for both the course and the room whatever
   * language the page was in, so an Arabic reader got an English timetable.
   */

  function enrichDraftRelations(draft) {
    const courseById = new Map(catalogCourses.value.map((item) => [item.id, item]))
    const courseByCode = new Map(
      catalogCourses.value.map((item) => [normalizeText(item.code), item]),
    )
    const instructorById = new Map(instructorsStore.instructors.map((item) => [item.id, item]))
    const instructorByName = new Map(
      instructorsStore.instructors.map((item) => [normalizeText(item.name), item]),
    )
    const roomById = new Map(roomsStore.rooms.map((item) => [item.id, item]))
    const roomByName = new Map(roomsStore.rooms.map((item) => [normalizeText(item.name_en), item]))

    return {
      semester_id: draft?.semester_id ?? '',
      sessions: ensureArray(draft?.sessions).map((session) => {
        const next = { ...session }
        if (!next.course_id) {
          const resolvedCourse = courseByCode.get(normalizeText(next.course_code))
          next.course_id = resolvedCourse?.id ?? ''
        }
        if (!next.instructor_id) {
          const resolvedInstructor = instructorByName.get(normalizeText(next.instructor_name))
          next.instructor_id = resolvedInstructor?.id ?? ''
        }
        if (!next.room_id) {
          const resolvedRoom = roomByName.get(normalizeText(next.room_name))
          next.room_id = resolvedRoom?.id ?? ''
        }

        const course = courseById.get(next.course_id)
        if (!next.section_id && course) {
          const sectionWithInstructor = (course.sections ?? []).find(
            (item) =>
              Array.isArray(item.instructor_ids) &&
              item.instructor_ids.includes(next.instructor_id),
          )
          next.section_id = sectionWithInstructor?.id ?? course.sections?.[0]?.id ?? ''
        }

        const room = roomById.get(next.room_id)
        const instructor = instructorById.get(next.instructor_id)
        next.course_code = next.course_code || course?.code || ''
        // Always the reading language, never whatever the server happened to
        // send: the generator returns English names for every locale.
        next.course_name = localName(course) || next.course_name || ''
        next.room_name = localName(room) || next.room_name || ''
        // Which group of the course this is — the board shows several sections
        // of one course side by side and they are otherwise indistinguishable.
        const section = (course?.sections ?? []).find((item) => item.id === next.section_id)
        next.section_name = section?.section_name || next.section_name || ''
        next.is_lab = section ? section.section_type === 'lab' : Boolean(next.is_lab)
        next.instructor_name = next.instructor_name || instructor?.name || ''
        // What a lecture's card says beside its course: the part of the course
        // it is (lectures, a lab group, a tutorial), how many it seats and how
        // many are seated, and the room's own code.
        next.section_component =
          section?.component || (next.is_lab ? 'lab' : `${next.section_component || 'theory'}`)
        next.section_capacity = Number(section?.capacity) || Number(next.section_capacity) || 0
        next.students_count = Number(next.students_count) || 0
        next.room_code = room?.code || next.room_code || ''
        next.room_capacity = Number(room?.capacity) || Number(next.room_capacity) || 0
        next.course_level = Number(course?.level) || Number(next.course_level) || 0
        next.department_id = course?.department_id || next.department_id || ''
        return next
      }),
    }
  }

  /**
   * Lectures the board cannot show, because they do not sit on its grid.
   *
   * A stored lecture starts at a particular time on a particular day and runs
   * for its own length. Change the grid's step, the study days or the breaks
   * and a lecture may no longer start on a step or may no longer fit before
   * the day ends; those are dropped on the way in — which showed an empty week
   * for a timetable that was still there, with nothing to say why. The count
   * is kept so the page can say it.
   */
  const strandedSessions = ref(0)

  function sanitizeDraft(draft) {
    const daySet = new Set(enabledStudyDayValues.value)
    const all = ensureArray(draft?.sessions)
    const kept = all.filter((session) => {
      const day = `${session?.day || ''}`.trim()
      const start = `${session?.start || ''}`.trim()
      const end = `${session?.end || ''}`.trim()
      if (!daySet.has(day)) return false
      if (!slotFits(start, end, day)) return false
      return true
    })

    strandedSessions.value = all.length - kept.length

    return { semester_id: draft?.semester_id ?? '', sessions: kept }
  }

  function signatureOf(sessions) {
    return ensureArray(sessions)
      .map((item) => `${item.id}|${item.day}|${item.start}|${item.end}|${item.room_id}`)
      .sort()
      .join(';')
  }

  function markSaved() {
    savedSignature.value = signatureOf(editableDraft.value?.sessions)
  }

  /**
   * Re-reads every name on the board when the reading language changes.
   *
   * Course, room and group names are resolved once, when a draft is loaded, and
   * stored on the session — which is what the board, the inspector, the details
   * dialog and the PDF export all read. Switching language re-rendered all of
   * them from the same stored strings, so the timetable stayed in the language
   * it was loaded in. Re-enriching here fixes every one of those at once.
   *
   * The saved signature is built from ids and times, never from names, so this
   * cannot make an untouched board look edited.
   */
  watch(
    () => i18n.global.locale.value,
    () => {
      if (!initialized.value) return
      if (editableDraft.value) {
        editableDraft.value = enrichDraftRelations(editableDraft.value)
      }
      if (generatedDraft.value) {
        const meta = generatedDraft.value.meta
        generatedDraft.value = { ...enrichDraftRelations(generatedDraft.value), meta }
      }
    },
  )

  const hasUnsavedChanges = computed(
    () => initialized.value && signatureOf(editableDraft.value?.sessions) !== savedSignature.value,
  )

  /**
   * @param {{ versionId?: string }} [options] the version to open on, when the
   *   board was asked for one (from the versions page, a notice, a link)
   */
  async function ensureInitialized({ versionId = '', termId = '' } = {}) {
    if (initialized.value) return
    loading.value = true
    // Asked for side by side: the lists the week is read with, and the versions,
    // of which the board needs only the terms to choose. The structure is loaded
    // here in its own right, not as a side effect of the roster: the board needs
    // the colleges to offer a generation scope, and a dependency that only holds
    // by accident stops holding.
    const lists = Promise.all([
      semestersStore.ensureInitialized(),
      roomsStore.ensureInitialized(),
      instructorsStore.ensureInitialized(),
      coursesStore.ensureInitialized(),
      organizationStore.ensureInitialized(),
    ])
    const general = scheduleVersionsService.overview().catch(() => null)
    try {
      await semestersStore.ensureInitialized()
      const chosen = await chooseBoardTerm(await general, { versionId, termId })
      boardTermId.value = chosen.id
      if (chosen.id && chosen.overview) rememberTerm(chosen.id)
      // The week of the version it will open on is on its way meanwhile.
      const week = chosen.overview ? weekAhead(chosen.id, versionId, chosen.overview) : null
      await Promise.all([lists, loadBoardContext(chosen.id)])
      await loadCatalog(chosen.id)
      const semesterId = activeSemester.value?.id ?? ''
      if (!semesterId) {
        editableDraft.value = cloneDraft({ semester_id: '', sessions: [] })
        activePlanId.value = ''
        planStatus.value = 'draft'
        validateDraft(editableDraft.value)
        initialized.value = true
        return
      }

      await openVersioned(semesterId, versionId, chosen.overview, week)
    } finally {
      loading.value = false
      markSaved()
      initialized.value = true
      // The week as it opens is checked too, not only after its first change.
      scheduleServerCheck()
    }
  }

  /* ---- The version on the board ---------------------------------------------------------- */

  function versionMemoryKey(semesterId) {
    return `optitime.boardVersion.${currentUserId()}.${semesterId}`
  }

  /** The version last worked on in this term, so a reload opens on it again. */
  function rememberVersion(id) {
    const semesterId = activeSemester.value?.id
    if (!semesterId) return
    try {
      if (id) window.localStorage.setItem(versionMemoryKey(semesterId), id)
      else window.localStorage.removeItem(versionMemoryKey(semesterId))
    } catch {
      // Storage unavailable (private mode): the board picks a version itself.
    }
  }

  function rememberedVersion(semesterId) {
    try {
      return window.localStorage.getItem(versionMemoryKey(semesterId)) || ''
    } catch {
      return ''
    }
  }

  function applyOverview(overview) {
    termVersions.value = Array.isArray(overview?.versions) ? overview.versions : []
    if (Array.isArray(overview?.terms) && overview.terms.length) boardTerms.value = overview.terms
    versionsCan.value = {
      create: Boolean(overview?.can?.create),
      review: Boolean(overview?.can?.review),
    }
    versionFaculties.value = Array.isArray(overview?.faculties) ? overview.faculties : []
  }

  /**
   * Which version the board opens on: the one asked for, the one last worked
   * on, the newest still being drafted, the newest awaiting a decision, the
   * one in force — in that order.
   */
  function chooseVersion(semesterId, askedId) {
    const list = termVersions.value
    const byId = (id) => (id ? list.find((item) => item.id === id) : undefined)
    if (byId(askedId)) return byId(askedId)
    const remembered = byId(rememberedVersion(semesterId))
    if (remembered && remembered.status !== 'archived') return remembered
    const newest = (keep) =>
      list
        .filter(keep)
        .sort((a, b) => String(b.updated_at ?? '').localeCompare(String(a.updated_at ?? '')))[0]
    return (
      newest((item) => ['returned', 'draft'].includes(item.status) && item.can?.update) ??
      newest((item) => ['submitted', 'approved'].includes(item.status)) ??
      list.find((item) => item.in_force) ??
      null
    )
  }

  /**
   * Opens the board on a version of the term. Versions that cannot be read
   * leave the board empty, with nothing on it to change.
   */
  async function openVersioned(semesterId, askedId = '', preloaded = null, ahead = null) {
    let overview = preloaded
    try {
      overview ??= await scheduleVersionsService.overview(semesterId)
    } catch {
      overview = null
    }
    applyOverview(overview)
    const chosen = chooseVersion(semesterId, askedId)
    if (!chosen) {
      clearVersion(semesterId)
      return
    }
    try {
      await loadVersion(chosen.id, ahead?.id === chosen.id ? ahead.answer : readVersion(chosen.id))
    } catch {
      clearVersion(semesterId)
    }
  }

  const readVersion = (id) =>
    Promise.all([scheduleVersionsService.show(id), scheduleVersionsService.lectures(id)])

  /** The version the board will open on, asked for before what it is read with has come. */
  function weekAhead(semesterId, askedId, overview) {
    applyOverview(overview)
    const chosen = chooseVersion(semesterId, askedId)
    if (!chosen) return null
    const answer = readVersion(chosen.id)
    // Said where it is put on the board (openVersioned).
    answer.catch(() => {})
    return { id: chosen.id, answer }
  }

  /** No version yet: an empty week, its first save making the term's first version. */
  function clearVersion(semesterId) {
    version.value = null
    resetServerCheck()
    activePlanId.value = ''
    planStatus.value = 'draft'
    editableDraft.value = cloneDraft({ semester_id: semesterId, sessions: [] })
    validateDraft(editableDraft.value)
    markSaved()
  }

  function patchTermVersion(presented) {
    if (!presented?.id) return
    const at = termVersions.value.findIndex((item) => item.id === presented.id)
    termVersions.value =
      at < 0
        ? [presented, ...termVersions.value]
        : termVersions.value.map((item) =>
            item.id === presented.id ? { ...item, ...presented } : item,
          )
  }

  /** Puts a version on the board: what it is, and its lectures. */
  async function loadVersion(id, answer = readVersion(id)) {
    const [presented, week] = await answer
    const hadFaculty = Boolean(version.value?.faculty)
    // What another faculty's timetable holds is read for this version's faculty.
    const facultyId = `${presented.faculty?.id ?? ''}`
    if (facultyId !== contextFacultyId) {
      await loadBoardContext(`${activeSemester.value?.id ?? ''}`, facultyId)
    }
    if (presented.id !== version.value?.id) resetServerCheck()
    version.value = presented
    activePlanId.value = id
    planStatus.value = presented.status || 'draft'
    editableDraft.value = sanitizeDraft(
      enrichDraftRelations({
        semester_id: activeSemester.value?.id || '',
        sessions: lecturesOf(week),
      }),
    )
    validateDraft(editableDraft.value)
    markSaved()
    // A faculty's version is that faculty's week: the board shows it and generates for it.
    if (presented.faculty?.id) scopeFacultyId.value = presented.faculty.id
    else if (hadFaculty) scopeFacultyId.value = ''
    patchTermVersion(presented)
    rememberVersion(id)
    return presented
  }

  /** The version on the board again, after a step was taken on it. */
  async function refreshVersion() {
    if (!version.value?.id) return
    try {
      const presented = await scheduleVersionsService.show(version.value.id)
      version.value = presented
      planStatus.value = presented.status || planStatus.value
      patchTermVersion(presented)
    } catch {
      // The board keeps what it has; the next step reads the version again.
    }
  }

  /** The term's versions again, for the switcher. */
  async function refreshVersions() {
    const semesterId = activeSemester.value?.id
    if (!semesterId) return
    try {
      applyOverview(await scheduleVersionsService.overview(semesterId))
    } catch {
      // The switcher keeps the list it has.
    }
  }

  /**
   * A new draft of the term's timetable to work on: empty, or a copy of
   * another version (which keeps that version's scope). Its scope is the
   * board's — the faculty chosen, else the whole institution, or the one
   * faculty the person reaches. It becomes the version on the board; nothing
   * on the board is saved into it here.
   */
  async function createWorkingVersion({ fromId = null } = {}) {
    const semesterId = activeSemester.value?.id
    if (!semesterId) return null
    const facultyId =
      scopeFacultyId.value ||
      (useAuthStore().holdsEverywhere('schedules.create')
        ? null
        : (versionFaculties.value[0]?.id ?? null))
    const created = await scheduleVersionsService.create({
      semester_id: semesterId,
      faculty_id: fromId ? null : facultyId,
      clone_from_id: fromId,
    })
    if (!created?.id) return null
    version.value = created
    activePlanId.value = created.id
    planStatus.value = created.status || 'draft'
    patchTermVersion(created)
    rememberVersion(created.id)
    return created
  }

  /**
   * Puts another term on the board (Phase 6, step 6): its courses, its
   * teachers' closed hours, and its versions — the one last worked on there,
   * else the one the board would choose. A generated week waiting for review
   * belongs to the term it was made for, and goes.
   */
  async function switchTerm(id, { versionId = '' } = {}) {
    if (!id || id === activeSemester.value?.id || generating.value) return false
    loading.value = true
    try {
      boardTermId.value = id
      rememberTerm(id)
      generatedDraft.value = null
      lastGenerationRequest.value = null
      reviewPending.value = false
      requirements.value = []
      requirementsState.value = 'idle'
      resetServerCheck()
      await Promise.all([loadBoardContext(id), loadCatalog(id)])
      await openVersioned(id, versionId)
      return true
    } finally {
      loading.value = false
    }
  }

  /** Puts another of the term's versions on the board. */
  async function switchVersion(id) {
    if (!id || id === version.value?.id) return false
    loading.value = true
    try {
      await loadVersion(id)
      return true
    } finally {
      loading.value = false
    }
  }

  /** The version on the board, read again: what changed elsewhere replaces what the board held. */
  async function reloadVersion() {
    if (!version.value?.id) return
    loading.value = true
    try {
      await loadVersion(version.value.id)
    } finally {
      loading.value = false
    }
  }

  /** A new draft on the board: empty, or a copy of the version shown. */
  async function startVersion({ copy = false } = {}) {
    const created = await createWorkingVersion({
      fromId: copy ? (version.value?.id ?? null) : null,
    })
    if (!created) return null
    loading.value = true
    try {
      await loadVersion(created.id)
    } finally {
      loading.value = false
    }
    return created
  }

  /** What a save brought back: the lectures with their ids, and the version's new lock. */
  function applySynced(synced) {
    const sessions = lecturesOf(synced)
    planStatus.value = synced?.version?.status || planStatus.value
    const normalized = sanitizeDraft(
      enrichDraftRelations({ semester_id: activeSemester.value?.id || '', sessions }),
    )
    editableDraft.value = cloneDraft(normalized)
    validateDraft(editableDraft.value)
    markSaved()
    if (version.value && synced?.version) {
      version.value = {
        ...version.value,
        lock_version: Number(synced.version.lock_version) || 0,
        lectures_count: sessions.length,
      }
      patchTermVersion(version.value)
    }
  }

  /**
   * A week with one lecture moved, or null when the move cannot be made.
   *
   * A lecture keeps its length when it moves: a two-hour lecture dropped at
   * 10:00 runs to 12:00 rather than shrinking to the grid's step.
   *
   * @param {string|null} nextRoomId  null keeps the room the lecture already has
   */
  function draftWithMove(draft, sessionId, nextDay, nextStart, nextRoomId = null) {
    const session = ensureArray(draft?.sessions).find((item) => item.id === sessionId)
    // A locked lecture is kept where it is (Phase 6, step 6): unlocked first, it moves.
    if (!session || session.is_locked) return null
    const slot = timeSlots.value.find((item) => item.start === nextStart && !item.blocked)
    if (!slot) return null
    if (!enabledStudyDayValues.value.includes(nextDay)) return null
    const room = nextRoomId ? roomsStore.rooms.find((item) => item.id === nextRoomId) : null
    if (nextRoomId && !room) return null

    const minutes = sessionMinutes(session) || defaultMeetingMinutes.value
    const nextEnd = toTime(toMinutes(slot.start) + minutes)
    if (!slotFits(slot.start, nextEnd, nextDay)) return null

    return {
      ...draft,
      sessions: draft.sessions.map((item) =>
        item.id === sessionId
          ? {
              ...item,
              day: nextDay,
              start: slot.start,
              end: nextEnd,
              ...(room ? { room_id: room.id, room_name: localName(room) || item.room_name } : {}),
            }
          : item,
      ),
    }
  }

  /** @param {string|null} nextRoomId  null keeps the room the lecture already has */
  function moveSession(sessionId, nextDay, nextStart, nextRoomId = null) {
    if (!versionEditable.value) return false
    const next = draftWithMove(editableDraft.value, sessionId, nextDay, nextStart, nextRoomId)
    if (!next) return false
    editableDraft.value = next
    return true
  }

  /**
   * Moves a lecture in a generated week that has not been accepted yet.
   *
   * A generated week is a proposal, and the first thing anybody does with a
   * proposal is adjust it: this lets a lecture be dragged somewhere better
   * before the week is accepted, instead of only after it has been saved.
   */
  function moveGeneratedSession(sessionId, nextDay, nextStart, nextRoomId = null) {
    if (!generatedDraft.value) return false
    const next = draftWithMove(generatedDraft.value, sessionId, nextDay, nextStart, nextRoomId)
    if (!next) return false
    generatedDraft.value = { ...next, meta: generatedDraft.value.meta }
    validateDraft(generatedDraft.value)
    return true
  }

  /**
   * Puts a lecture on the board by hand.
   *
   * A generated week is one way to fill a timetable; building it a lecture at a
   * time is the other, and a coordinator who knows their institution often
   * wants that. The session is assembled from the same identifiers the server
   * stores — the section-instructor link and the term's offering — so a
   * hand-placed lecture and a generated one are the same thing by the time they
   * are saved, and every check the board runs applies to both.
   *
   * @returns {string} the new session's id, or '' when it could not be placed
   */
  function addSession({
    sectionInstructorId,
    sectionId,
    courseId,
    instructorId,
    roomId,
    day,
    start,
    minutes,
    end,
    weeks = 'every',
  }) {
    if (!versionEditable.value) return ''

    const slot = timeSlots.value.find((item) => item.start === start && !item.blocked)
    if (!slot) return ''
    if (!enabledStudyDayValues.value.includes(day)) return ''
    if (!sectionInstructorId || !roomId || !courseId || !sectionId) return ''

    // How long it lasts is the caller's to say; the default length is only
    // what it falls back to.
    const asked =
      Number(minutes) || toMinutes(end) - toMinutes(start) || defaultMeetingMinutes.value
    const finish = toTime(toMinutes(slot.start) + Math.max(5, asked))
    if (!slotFits(slot.start, finish, day)) return ''

    // Which offering of this course the term is running; a session belongs to
    // that, not to the course directly.
    const semesterId = activeSemester.value?.id ?? ''
    const offering = catalogOfferings.value.find(
      (item) => item.course_id === courseId && `${item.semester_id}` === `${semesterId}`,
    )
    if (!offering?.id) return ''

    manualCounter += 1
    const id = `manual-${Date.now()}-${manualCounter}`

    const next = enrichDraftRelations({
      ...editableDraft.value,
      sessions: [
        ...ensureArray(editableDraft.value?.sessions),
        {
          id,
          course_id: courseId,
          section_id: sectionId,
          instructor_id: instructorId,
          room_id: roomId,
          section_instructor_id: sectionInstructorId,
          course_offering_id: `${offering.id}`,
          day,
          start: slot.start,
          end: finish,
          week_pattern: normalizeWeeks(weeks),
          is_locked: false,
        },
      ],
    })
    editableDraft.value = next

    return id
  }

  /**
   * Sets what was given of a lecture: where and when (keeping its length
   * unless its end is given), its room, its weeks, its lock. Undo and redo put
   * a lecture back through here, and the inspector changes it (Phase 6, step 6).
   *
   * @param {{ day?: string, start?: string, end?: string, room_id?: string, week_pattern?: string, is_locked?: boolean }} fields
   */
  function restoreSession(sessionId, fields) {
    if (!versionEditable.value || !fields) return false
    const sessions = ensureArray(editableDraft.value?.sessions)
    const session = sessions.find((item) => item.id === sessionId)
    if (!session) return false
    const next = { ...session }
    if (fields.day !== undefined) next.day = `${fields.day}`
    if (fields.start !== undefined) next.start = `${fields.start}`
    if (fields.end !== undefined) next.end = `${fields.end}`
    else if (fields.start !== undefined) {
      next.end = toTime(
        toMinutes(next.start) + (sessionMinutes(session) || defaultMeetingMinutes.value),
      )
    }
    if (fields.day !== undefined || fields.start !== undefined || fields.end !== undefined) {
      if (!enabledStudyDayValues.value.includes(next.day)) return false
      if (!slotFits(next.start, next.end, next.day)) return false
    }
    if (fields.room_id) {
      const room = roomsStore.rooms.find((item) => item.id === fields.room_id)
      if (!room) return false
      next.room_id = room.id
      next.room_name = localName(room) || next.room_name
    }
    if (fields.week_pattern !== undefined) next.week_pattern = normalizeWeeks(fields.week_pattern)
    if (fields.is_locked !== undefined) next.is_locked = Boolean(fields.is_locked)
    editableDraft.value = {
      ...editableDraft.value,
      sessions: sessions.map((item) => (item.id === sessionId ? next : item)),
    }
    return true
  }

  /** Which weeks a lecture is held in: every week, the odd ones, the even ones. */
  function setSessionWeeks(sessionId, weeks) {
    return restoreSession(sessionId, { week_pattern: normalizeWeeks(weeks) })
  }

  /** Locks a lecture where it is, so a new generation keeps it; or lets it go again. */
  function setSessionLock(sessionId, locked) {
    return restoreSession(sessionId, { is_locked: Boolean(locked) })
  }

  /** Makes a lecture longer or shorter, from the same start: each meeting its own length. */
  function resizeSession(sessionId, minutes) {
    const session = ensureArray(editableDraft.value?.sessions).find((item) => item.id === sessionId)
    const length = Math.round(Number(minutes) || 0)
    if (!session || length < 5) return false
    return restoreSession(sessionId, { end: toTime(toMinutes(session.start) + length) })
  }

  /** Takes a lecture off the board. */
  function removeSession(sessionId) {
    if (!versionEditable.value) return false
    const sessions = ensureArray(editableDraft.value?.sessions)
    const next = sessions.filter((item) => item.id !== sessionId)
    if (next.length === sessions.length) return false

    editableDraft.value = { ...editableDraft.value, sessions: next }

    return true
  }

  /** Empties the board, so a week can be built from nothing; a locked lecture stays. */
  function clearSessions() {
    if (!versionEditable.value) return false
    const sessions = ensureArray(editableDraft.value?.sessions)
    const kept = sessions.filter((item) => item.is_locked)
    if (kept.length === sessions.length) return false

    editableDraft.value = { ...editableDraft.value, sessions: kept }

    return true
  }

  /* ---- What is still to be placed (Phase 6, step 6) -------------------------------------
     The term's sections in the board's scope, each with the meetings its week
     asks for — the same plan the generator works from — less what the board
     already holds of each. Listed beside the week, to be dragged onto it. */

  const requirements = shallowRef([])
  /** 'idle' | 'loading' | 'ready' | 'failed' */
  const requirementsState = ref('idle')
  let requirementsKey = ''

  async function loadRequirements({ force = false } = {}) {
    const semesterId = `${activeSemester.value?.id ?? ''}`
    if (!semesterId || !useAuthStore().hasPermission('schedules.update')) {
      requirements.value = []
      requirementsState.value = 'idle'
      return
    }
    // Someone who builds one faculty's timetables lists that faculty's sections
    // while the board has no scope yet (the term's first version is theirs).
    const facultyId =
      scopeFacultyId.value ||
      (useAuthStore().holdsEverywhere('schedules.update')
        ? ''
        : `${versionFaculties.value[0]?.id ?? ''}`)
    const key = [semesterId, facultyId, scopeDepartmentId.value].join('|')
    if (!force && key === requirementsKey && requirementsState.value === 'ready') return
    requirementsKey = key
    requirementsState.value = 'loading'
    try {
      const rows = await coordinatorScheduleService.getRequirements({
        semesterId,
        facultyId,
        departmentId: scopeDepartmentId.value,
        settingsId: `${scheduleBoardContext.value?.settings_id ?? ''}`,
      })
      if (requirementsKey !== key) return
      requirements.value = rows
      requirementsState.value = 'ready'
    } catch {
      if (requirementsKey !== key) return
      requirements.value = []
      requirementsState.value = 'failed'
    }
  }

  /**
   * The meetings the week still lacks, section by section: what each asks
   * for, less what the board holds of it — a lecture of the same length
   * first, then any (a meeting made longer on the board still stands for it).
   */
  const unplaced = computed(() => {
    const held = new Map()
    for (const session of ensureArray(editableDraft.value?.sessions)) {
      const key = `${session.section_instructor_id || ''}`
      if (!key) continue
      held.set(key, [...(held.get(key) ?? []), sessionMinutes(session)])
    }
    const out = []
    for (const row of requirements.value) {
      const left = [...(held.get(`${row.section_instructor_id}`) ?? [])]
      const wanted = ensureArray(row.meetings)
        .map((minutes) => Math.round(Number(minutes) || 0))
        .filter((minutes) => minutes > 0)
      const unmatched = []
      for (const minutes of wanted) {
        const at = left.indexOf(minutes)
        if (at >= 0) left.splice(at, 1)
        else unmatched.push(minutes)
      }
      const missing = []
      for (const minutes of unmatched) {
        if (left.length) left.shift()
        else missing.push(minutes)
      }
      if (missing.length) out.push({ ...row, missing })
    }
    return out
  })

  /* ---- The server's word on every move (Phase 6, step 6) ---------------------------------
     A moment after each change the week on the board, unsaved, is checked
     against every rule the server holds — the teachers' closed hours, a team
     teaching together, the other faculties' timetables, a room's turnaround —
     and each lecture is told which it breaks. How far the wishes are met is
     compared with the check before. */

  const EMPTY_CHECK = {
    state: 'idle',
    lectures: {},
    breakdown: {},
    hardCount: 0,
    softPenalty: null,
    softDelta: null,
    signature: '',
    // Phase 6, step 8: the week's conflicts one by one and its quality out of
    // 100; `source` says whether they are the unsaved week's ('live') or, on
    // a version the board cannot change, the saved one's ('saved').
    conflicts: [],
    quality: null,
    source: '',
  }
  const serverCheck = shallowRef({ ...EMPTY_CHECK })
  let checkTimer = null
  let checkAbort = null

  function resetServerCheck() {
    clearTimeout(checkTimer)
    checkAbort?.abort()
    checkAbort = null
    serverCheck.value = { ...EMPTY_CHECK }
  }

  function checkSignature(sessions) {
    return ensureArray(sessions)
      .map(
        (item) =>
          `${item.id}|${item.day}|${item.start}|${item.end}|${item.room_id}|${normalizeWeeks(item.week_pattern)}`,
      )
      .sort()
      .join(';')
  }

  async function runServerCheck() {
    const planId = activePlanId.value
    if (!planId) return
    if (!versionEditable.value || !useAuthStore().hasPermission('schedules.update')) {
      // Read only: the version's own list and quality, as its last check kept them.
      if (useAuthStore().hasPermission('schedules.view')) await loadSavedConflicts(planId)
      return
    }
    const sessions = ensureArray(editableDraft.value?.sessions)
    const signature = checkSignature(sessions)
    if (signature === serverCheck.value.signature && serverCheck.value.state === 'ready') return
    checkAbort?.abort()
    const controller = new AbortController()
    checkAbort = controller
    serverCheck.value = { ...serverCheck.value, state: 'checking' }
    try {
      const result = await coordinatorScheduleService.checkPlanSessions(planId, sessions, {
        signal: controller.signal,
      })
      if (checkAbort !== controller) return
      const before = serverCheck.value
      serverCheck.value = {
        state: 'ready',
        lectures: result.lectures,
        breakdown: result.breakdown,
        hardCount: result.hard_count,
        softPenalty: result.soft_penalty,
        softDelta:
          before.softPenalty !== null && result.soft_penalty !== null && before.signature
            ? Math.round((result.soft_penalty - before.softPenalty) * 100) / 100
            : null,
        signature,
        conflicts: result.conflicts,
        quality: result.quality,
        source: 'live',
      }
    } catch {
      if (controller.signal.aborted || checkAbort !== controller) return
      serverCheck.value = { ...serverCheck.value, state: 'failed', signature: '' }
    }
  }

  /** A version the board does not change: its conflicts and quality as kept (Phase 6, step 8). */
  async function loadSavedConflicts(planId) {
    const signature = `saved:${planId}:${version.value?.lock_version ?? ''}`
    if (serverCheck.value.signature === signature && serverCheck.value.state !== 'failed') return
    checkAbort?.abort()
    const controller = new AbortController()
    checkAbort = controller
    serverCheck.value = { ...EMPTY_CHECK, state: 'checking', signature }
    try {
      const saved = await scheduleVersionsService.conflicts(planId)
      if (checkAbort !== controller) return
      serverCheck.value = {
        ...EMPTY_CHECK,
        state: 'ready',
        hardCount: saved.counts.hard,
        conflicts: saved.conflicts,
        quality: saved.quality,
        source: 'saved',
        signature,
      }
    } catch {
      if (checkAbort === controller) serverCheck.value = { ...EMPTY_CHECK, state: 'failed' }
    }
  }

  /** What became of one conflict, said on the board at once. */
  function markConflict(key, fields) {
    serverCheck.value = {
      ...serverCheck.value,
      conflicts: serverCheck.value.conflicts.map((item) =>
        item.key === key ? { ...item, ...fields } : item,
      ),
    }
  }

  /** Sets a soft conflict aside with the reason; it stays aside while it lasts (step 8). */
  async function ignoreConflict(conflict, reason) {
    const planId = activePlanId.value
    if (!planId || !conflict?.key) return false
    const ignored = await scheduleVersionsService.ignoreConflict(planId, conflict, reason)
    const me = useAuthStore().user
    markConflict(conflict.key, {
      status: 'ignored',
      note: ignored.note ?? reason,
      ignored_at: ignored.ignored_at ?? new Date().toISOString(),
      ignored_by: me
        ? { id: `${me.id}`, name: me.full_name ?? me.name ?? '', name_en: me.name_en ?? '' }
        : null,
    })
    return true
  }

  async function restoreConflict(conflict) {
    const planId = activePlanId.value
    if (!planId || !conflict?.key) return false
    await scheduleVersionsService.restoreConflict(planId, conflict.key)
    markConflict(conflict.key, { status: 'open', note: null, ignored_at: null, ignored_by: null })
    return true
  }

  /**
   * The ways to mend one conflict of the week on the board, found on the
   * server against the week as it stands, unsaved; a locked lecture is not
   * moved (step 8).
   */
  async function suggestFixes(conflict, { signal } = {}) {
    const planId = activePlanId.value
    if (!planId || !conflict?.key) return { conflict: null, suggestions: [] }
    const sessions = ensureArray(editableDraft.value?.sessions)
    const locked = sessions.filter((item) => item.is_locked).map((item) => `${item.id}`)
    return coordinatorScheduleService.suggestFixes(planId, sessions, conflict.key, locked, {
      signal,
    })
  }

  function scheduleServerCheck() {
    clearTimeout(checkTimer)
    checkTimer = setTimeout(runServerCheck, 650)
  }

  /**
   * The moves that would clear every clash the board can clear, and the lectures
   * no move can help. Applying the moves is left to the caller, so each one goes
   * through the board's own history and can be undone.
   */
  function planDraftRepair() {
    const sectionById = new Map()
    for (const course of catalogCourses.value) {
      for (const section of course.sections ?? []) sectionById.set(section.id, section)
    }

    return planRepair({
      sessions: ensureArray(editableDraft.value?.sessions),
      days: enabledStudyDayValues.value,
      slots: timeSlots.value,
      rooms: roomsStore.rooms,
      sectionById,
      instructorById: new Map(instructorsStore.instructors.map((item) => [item.id, item])),
      activeCourseIds: activeCourseIds.value,
    })
  }

  async function saveEditableDraft() {
    if (!versionEditable.value) return false
    editableDraft.value = enrichDraftRelations(editableDraft.value)
    editableDraft.value = sanitizeDraft(editableDraft.value)
    if (!validateDraft(editableDraft.value)) return false
    if (!activeSemester.value?.id) return false
    saving.value = true
    lastSaveError.value = ''
    lastSaveFailure.value = null
    try {
      // The term's first version is made by the board's first save.
      if (!version.value && !(await createWorkingVersion())) return false
      const synced = await coordinatorScheduleService.syncPlanSessions(
        activePlanId.value,
        editableDraft.value.sessions,
        { lockVersion: version.value?.lock_version ?? null },
      )
      applySynced(synced)
      return true
    } catch (error) {
      lastSaveFailure.value = error
      if (apiErrorCode(error) === 'SCH_VERSION_STALE') lastSaveError.value = 'stale'
      return false
    } finally {
      saving.value = false
    }
  }

  /* ---- Generation -------------------------------------------------------------
     The job runs on the server (cron), so it does not depend on this page:
     users can navigate away, reload or come back later. The active job is
     remembered per user and polling resumes; the result waits for review. */

  let pollPromise = null

  function currentUserId() {
    return `${useAuthStore().user?.id || ''}`
  }

  function failureFromResult(result) {
    if (!result || typeof result !== 'object') return { code: 'timeout' }
    // The locked lectures break a rule among themselves: nothing was placed around them.
    // What the week asks for against what it has, said before the search ran.
    const preflight = Array.isArray(result.meta?.preflight) ? result.meta.preflight : []
    if (result.meta?.locked_conflict) {
      return {
        code: result.meta.kept_only ? 'kept' : 'locked',
        lockedIds: Object.keys(result.meta.locked_lectures ?? {}),
        hardViolations: Number(result.meta?.hard_violations ?? 0) || 0,
        preflight,
      }
    }
    return {
      code: 'infeasible',
      reason: `${result.reason || ''}`,
      hardViolations: Number(result.meta?.hard_violations ?? 0) || 0,
      preflight,
    }
  }

  function finishJob() {
    activeJob.value = null
    generationStore.remember(null)
    generating.value = false
    generationStore.finish()
    // However it ended, the run is in the history now (Phase 6, step 7).
    void loadRunHistory()
  }

  /**
   * The week a run is asked to build, as the run and the check before it
   * both send it: the term, its settings, the college or department, the
   * lectures locked on the board — and, for a run that builds only part of
   * the week (Phase 6, step 7), the rest kept where it is for that run
   * alone, and a hard rule it may let bend.
   *
   * @param {{ mode?: string, relax?: string, conflictIds?: Set<string>|null }} [options]
   * @returns {Record<string, unknown>}
   */
  function runBody({
    mode = generationMode.value,
    relax = relaxRule.value,
    conflictIds = null,
  } = {}) {
    // A full regeneration from the semester's courses, sections and rooms.
    // Sending the current draft as baseDraft locked every existing session in
    // place (and flattened lab/enrollment data), so nothing could change.
    /** @type {Record<string, unknown>} */
    const body = { semester_id: activeSemester.value?.id || '' }
    const settingsId = scheduleBoardContext.value?.settings_id
    if (settingsId) body.settings_id = settingsId
    // A department is the narrower of the two, and the server reads it first.
    if (scopeFacultyId.value) body.faculty_id = scopeFacultyId.value
    if (scopeDepartmentId.value) body.department_id = scopeDepartmentId.value
    // The lectures locked on the board stay where they are (Phase 6, step 6).
    const sessions = ensureArray(editableDraft.value?.sessions)
    const locked = boardSessionsToLockedPayload(sessions)
    if (locked.length) body.locked_sessions = locked
    // Only part of the week built again: the rest of the college's week kept
    // for this run, not locked (Phase 6, step 7).
    const what = ['missing', 'conflicts'].includes(mode) ? mode : 'all'
    body.mode = what
    if (what !== 'all') {
      const wrong = conflictIds instanceof Set ? conflictIds : new Set()
      const kept = sessions.filter(
        (session) => inScope(session) && (what === 'missing' || !wrong.has(`${session.id || ''}`)),
      )
      const payload = boardSessionsToKeptPayload(kept)
      if (payload.length) body.kept_sessions = payload
    }
    if (relax) body.relax_rule = relax

    return body
  }

  async function generateSchedule(algorithm, options = {}) {
    if (!activeSemester.value?.id || generating.value) return false
    const algo = ['backtracking', 'hybrid'].includes(algorithm) ? algorithm : 'genetic'
    generating.value = true
    lastGenerationFailure.value = null
    generationStore.start(algo)

    const body = {
      algorithm: algo,
      ...runBody(options),
      seed: Math.floor(Math.random() * 2147483647),
    }

    const { ok, status, data } = await coordinatorScheduleService
      .generateSchedule(body)
      .catch(() => ({ ok: false, status: 0, data: null }))
    const jobId = `${data?.job_id || ''}`.trim()
    if (!ok || !jobId) {
      finishJob()
      // Refused because the term's timetabling window is shut: said with its name.
      lastGenerationFailure.value =
        data?.code === 'GEN_WINDOW_CLOSED'
          ? { code: 'window', error: { status, data } }
          : { code: 'request', reason: `${data?.reason || data?.message || ''}` }
      return false
    }

    const job = {
      jobId,
      algorithm: algo,
      startedAt: Date.now(),
      userId: currentUserId(),
      semesterId: activeSemester.value.id,
    }
    activeJob.value = job
    generationStore.remember(job)
    lastGenerationRequest.value = { ...body }
    generationStore.update({
      jobId,
      status: `${data?.status || 'queued'}`.toLowerCase(),
      progress: Number(data?.progress ?? 0),
    })
    return pollActiveJob()
  }

  let checkController = null

  /**
   * What a run would start from, asked before running it (Phase 6, step 7):
   * the run's own preparation, without the search. A check asked for the
   * same week again while one is on its way is the one answered.
   *
   * @param {{ mode?: string, relax?: string, conflictIds?: Set<string>|null }} [options]
   */
  async function checkBeforeRun(options = {}) {
    if (!activeSemester.value?.id) return null
    const body = runBody(options)
    const key = JSON.stringify([
      body.semester_id,
      body.faculty_id,
      body.department_id,
      body.mode,
      body.relax_rule,
      ensureArray(body.locked_sessions).length,
      ensureArray(body.kept_sessions).length,
    ])
    checkController?.abort()
    const controller = new AbortController()
    checkController = controller
    preRunCheck.value = { state: 'checking', data: preRunCheck.value.data, key }
    try {
      const data = await coordinatorScheduleService.checkGeneration(body, {
        signal: controller.signal,
      })
      if (checkController !== controller) return null
      preRunCheck.value = { state: data ? 'ready' : 'failed', data, key }
      return data
    } catch {
      if (checkController !== controller) return null
      preRunCheck.value = { state: 'failed', data: null, key }
      return null
    } finally {
      if (checkController === controller) checkController = null
    }
  }

  /** The reader's latest runs for the term (Phase 6, step 7). */
  async function loadRunHistory() {
    const semesterId = activeSemester.value?.id
    if (!semesterId) return []
    runHistory.value = { state: 'loading', items: runHistory.value.items }
    try {
      const items = await coordinatorScheduleService.listGenerationRuns(semesterId)
      if (activeSemester.value?.id !== semesterId) return []
      runHistory.value = { state: 'ready', items }
      return items
    } catch {
      runHistory.value = { state: 'failed', items: runHistory.value.items }
      return []
    }
  }

  /**
   * A finished run of the reader's, opened again for review: its week comes
   * back as the proposal it was, to be accepted or let go.
   *
   * @param {Record<string, any>} run a row of the history
   */
  async function openRun(run) {
    if (!run?.job_id || generating.value || !activeSemester.value?.id) return false
    const polled = await coordinatorScheduleService
      .getScheduleGenerationJob(run.job_id)
      .catch(() => ({ ok: false, data: null }))
    if (!polled.ok || polled.data?.status !== 'completed') return false
    return receiveResult(
      {
        jobId: run.job_id,
        algorithm: `${run.algorithm || polled.data.algorithm || ''}`,
        startedAt: Date.parse(run.started_at || '') || Date.now(),
        semesterId: activeSemester.value.id,
      },
      polled.data.result,
      { durationMs: Number(run.duration_ms) || 0, finishedAt: run.finished_at || '' },
    )
  }

  /**
   * Stops the generation that is running (or waiting): the server marks it
   * stopped at once and the run ends within a second or so, keeping nothing.
   * When it had finished a moment before (409), the next poll brings its
   * outcome as usual.
   */
  async function cancelGeneration() {
    const job = activeJob.value
    if (!job || stoppingGeneration.value) return false
    stoppingGeneration.value = true
    try {
      const { ok, status } = await coordinatorScheduleService
        .cancelScheduleGeneration(job.jobId)
        .catch(() => ({ ok: false, status: 0 }))
      if (activeJob.value?.jobId !== job.jobId) return false
      if (ok || status === 404) {
        lastGenerationFailure.value = { code: 'stopped' }
        finishJob()
        return true
      }
      return false
    } finally {
      stoppingGeneration.value = false
    }
  }

  /** Picks up a job this user started earlier in this browser. */
  function resumeGeneration() {
    if (pollPromise) return pollPromise
    if (activeJob.value) return pollActiveJob()
    const job = generationStore.remembered(currentUserId())
    if (!job) return null
    activeJob.value = job
    lastGenerationRequest.value = { algorithm: job.algorithm, semester_id: job.semesterId }
    generating.value = true
    generationStore.start(job.algorithm)
    generationStore.update({ jobId: job.jobId, status: 'queued', progress: 0 })
    return pollActiveJob()
  }

  function pollActiveJob() {
    if (!pollPromise) {
      pollPromise = pollUntilDone().finally(() => {
        pollPromise = null
      })
    }
    return pollPromise
  }

  async function pollUntilDone() {
    const job = activeJob.value
    if (!job) return false
    try {
      // Every 2 s for the first two minutes, then every 5 s (about 45 minutes in all).
      for (let round = 0; round < 600; round += 1) {
        await sleep(round < 60 ? 2000 : 5000)
        if (activeJob.value?.jobId !== job.jobId) return false

        const polled = await coordinatorScheduleService
          .getScheduleGenerationJob(job.jobId)
          .catch(() => ({ ok: false, status: 0, data: null }))
        if (polled.status === 403 || polled.status === 404) {
          lastGenerationFailure.value = { code: 'job' }
          finishJob()
          return false
        }
        if (!polled.ok || !polled.data) continue

        const status = `${polled.data.status || ''}`.toLowerCase()
        generationStore.update({
          jobId: job.jobId,
          status,
          progress: Number(polled.data.progress ?? 0),
          queuePosition: Number(polled.data.queue_position ?? 0),
          // What the engine is doing (Phase 6, step 7), once the server keeps it.
          phase: polled.data.phase ?? undefined,
          best: polled.data.best_objective ?? undefined,
          live: Array.isArray(polled.data.live) ? polled.data.live : undefined,
          engine: polled.data.state ?? undefined,
        })
        if (status === 'completed') return receiveResult(job, polled.data.result)
        // Stopped, here or from another tab: nothing of it is kept.
        if (status === 'cancelled') {
          lastGenerationFailure.value = { code: 'stopped' }
          finishJob()
          return false
        }
        if (status === 'failed') {
          lastGenerationFailure.value = polled.data.result
            ? failureFromResult(polled.data.result)
            : { code: 'job', reason: `${polled.data.error_message || ''}` }
          finishJob()
          return false
        }
      }
      lastGenerationFailure.value = { code: 'timeout' }
      finishJob()
      return false
    } catch {
      lastGenerationFailure.value = { code: 'job' }
      finishJob()
      return false
    }
  }

  async function receiveResult(job, result, opened = null) {
    if (!result || result.success !== true || !Array.isArray(result.sessions)) {
      lastGenerationFailure.value = failureFromResult(result)
      finishJob()
      return false
    }
    // The job may finish while the user is on another page; names for the
    // board come from the reference stores, so make sure they are loaded.
    await ensureInitialized()
    generatedDraft.value = {
      ...enrichDraftRelations({
        semester_id: job.semesterId || activeSemester.value?.id || '',
        sessions: result.sessions.map((session, index) => ({
          ...session,
          id: session.id || `gen-${index + 1}`,
        })),
      }),
      meta: result.meta && typeof result.meta === 'object' ? { ...result.meta } : {},
    }
    lastGenerationStats.value = {
      algorithm: job.algorithm,
      durationMs: opened ? opened.durationMs : Date.now() - Number(job.startedAt || Date.now()),
      finishedAt: opened?.finishedAt || new Date().toISOString(),
      jobId: job.jobId,
    }
    reviewPending.value = true
    if (!opened) finishJob()
    return validateDraft(generatedDraft.value)
  }

  /**
   * A week generated for Informatics says nothing about Business
   * Administration, so moving the scope drops the preview built for the old
   * one rather than leaving it on screen as though it were the new answer.
   */
  watch([scopeFacultyId, scopeDepartmentId], ([faculty], [wasFaculty]) => {
    // Picking a different college drops a department belonging to the old one.
    if (faculty !== wasFaculty && scopeDepartmentId.value) {
      const department = departmentById.value.get(scopeDepartmentId.value)
      if (!faculty || `${department?.faculty_id || ''}` !== faculty) {
        scopeDepartmentId.value = ''
      }
    }
    if (generatedDraft.value) clearGeneratedDraft()
  })

  function clearGeneratedDraft() {
    generatedDraft.value = null
    lastGenerationRequest.value = null
    reviewPending.value = false
    validateDraft(editableDraft.value)
  }

  /**
   * The whole week to save, once a scoped generation is accepted.
   *
   * Saving replaces every lecture in the plan, so a week generated for one
   * department alone would quietly delete every other department's. What is
   * saved is therefore the new lectures plus the ones already stored that this
   * run was never asked about.
   */
  function weekAfterAccepting(generated) {
    // A lecture placed only by bending the rule the run let bend is not
    // saved (Phase 6, step 7): it is offered where the run put it instead.
    const fresh = ensureArray(generated?.sessions).filter((session) => !session.bends)
    // A locked lecture the run could not take (its section left the plan)
    // still stays: only its coordinator takes it off the week.
    const back = new Set(fresh.map((session) => session.id))
    const lockedLeft = ensureArray(editableDraft.value?.sessions).filter(
      (session) => session.is_locked && inScope(session) && !back.has(session.id),
    )
    if (!scopeDepartmentId.value && !scopeFacultyId.value) return [...lockedLeft, ...fresh]

    const untouched = ensureArray(editableDraft.value?.sessions).filter(
      (session) => !inScope(session),
    )

    return [...untouched, ...lockedLeft, ...fresh]
  }

  /**
   * A generated week, accepted into the version on the board — or, when that
   * one can no longer change, into a new draft — with the algorithm that made
   * it. Nothing is published: the version is submitted for approval after.
   */
  async function acceptGenerated() {
    if (!generatedDraft.value || !activeSemester.value?.id) return false
    generating.value = true
    lastSaveError.value = ''
    lastSaveFailure.value = null
    try {
      const wholeWeek = weekAfterAccepting(generatedDraft.value)
      if (!version.value?.can?.update && !(await createWorkingVersion())) return false
      const algorithm =
        lastGenerationStats.value?.algorithm || lastGenerationRequest.value?.algorithm || ''
      const synced = await coordinatorScheduleService.syncPlanSessions(
        activePlanId.value,
        wholeWeek,
        { lockVersion: version.value?.lock_version ?? null, algorithm: `${algorithm}` },
      )
      applySynced(synced)
      relaxedProposals.value = proposalsOf(generatedDraft.value)
      // A rule let bend is for one run: the next one keeps every rule unless asked again.
      if (generatedDraft.value?.meta?.relaxed) relaxRule.value = ''
      generatedDraft.value = null
      lastGenerationRequest.value = null
      reviewPending.value = false
      await refreshVersion()
      return true
    } catch (error) {
      lastSaveFailure.value = error
      if (apiErrorCode(error) === 'SCH_VERSION_STALE') lastSaveError.value = 'stale'
      return false
    } finally {
      generating.value = false
    }
  }

  /**
   * The lectures a generated week placed only by bending its rule, with
   * where it put them and what they bent.
   *
   * @param {Record<string, any>|null} generated
   */
  function proposalsOf(generated) {
    const relaxed = generated?.meta?.relaxed
    if (!relaxed || !Array.isArray(relaxed.lectures)) return []
    return relaxed.lectures.map((lecture) => ({ ...lecture, rule: relaxed.rule }))
  }

  const kpis = computed(() => {
    const source = generatedDraft.value ?? editableDraft.value
    const sessions = ensureArray(source?.sessions)
    const totalSessions = sessions.length

    const roomLoad = new Map()
    const instructorLoad = new Map()

    sessions.forEach((item) => {
      roomLoad.set(item.room_name, (roomLoad.get(item.room_name) ?? 0) + 1)
      instructorLoad.set(item.instructor_name, (instructorLoad.get(item.instructor_name) ?? 0) + 1)
    })

    const roomUsageValues = [...roomLoad.values()]
    const avgRoomUsage =
      roomUsageValues.length > 0
        ? roomUsageValues.reduce((sum, value) => sum + value, 0) / roomUsageValues.length
        : 0

    const instructorValues = [...instructorLoad.values()]
    const minInstructorLoad = instructorValues.length > 0 ? Math.min(...instructorValues) : 0
    const maxInstructorLoad = instructorValues.length > 0 ? Math.max(...instructorValues) : 0
    const balanceScore =
      maxInstructorLoad === 0
        ? 100
        : Math.max(0, 100 - (maxInstructorLoad - minInstructorLoad) * 10)

    return {
      totalSessions,
      roomUtilization: `${Math.round(avgRoomUsage * 10) / 10}`,
      instructorBalance: `${balanceScore}%`,
      conflicts: validationErrors.value.length,
    }
  })

  watch(editableDraft, (draft) => {
    if (!draft) return
    validateDraft(draft)
    if (initialized.value) scheduleServerCheck()
  })

  // A version opened, saved or reloaded is checked as it now stands.
  watch(activePlanId, () => {
    if (initialized.value) scheduleServerCheck()
  })

  return {
    loading,
    saving,
    generating,
    editableDraft,
    editableAnalysis,
    generatedDraft,
    activePlanId,
    planStatus,
    activeSemester,
    boardTerms,
    switchTerm,
    catalogCourses,
    activeCourseIds,
    boardAvailability,
    requirements,
    requirementsState,
    loadRequirements,
    unplaced,
    serverCheck,
    ignoreConflict,
    restoreConflict,
    suggestFixes,
    runServerCheck,
    restoreSession,
    setSessionWeeks,
    setSessionLock,
    resizeSession,
    enabledStudyDayValues,
    timeSlots,
    blockedSlotStarts,
    stepMinutes,
    defaultMeetingMinutes,
    dayWindows,
    validationErrors,
    conflictSessionIds,
    referenceGaps,
    strandedSessions,
    scopeFacultyId,
    scopeDepartmentId,
    inScope,
    lastSaveError,
    lastSaveFailure,
    hasUnsavedChanges,
    version,
    termVersions,
    versionsCan,
    versionFaculties,
    versionEditable,
    switchVersion,
    startVersion,
    reloadVersion,
    refreshVersion,
    refreshVersions,
    acceptGenerated,
    lastGenerationStats,
    lastGenerationFailure,
    initialized,
    kpis,
    ensureInitialized,
    moveSession,
    moveGeneratedSession,
    addSession,
    removeSession,
    clearSessions,
    planDraftRepair,
    saveEditableDraft,
    generateSchedule,
    generationMode,
    relaxRule,
    preRunCheck,
    checkBeforeRun,
    runHistory,
    loadRunHistory,
    openRun,
    relaxedProposals,
    cancelGeneration,
    stoppingGeneration,
    resumeGeneration,
    activeJob,
    reviewPending,
    clearGeneratedDraft,
    validateDraft,
    analyzeDraft,
  }
})

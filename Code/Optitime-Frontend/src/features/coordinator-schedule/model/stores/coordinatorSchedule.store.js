import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { coordinatorScheduleService } from '@/features/coordinator-schedule/api/coordinatorSchedule.service'
import { scheduleBoardService } from '@/features/coordinator-schedule/api/scheduleBoard.service'
import {
  deriveWeeklyBoardGrid,
  mapCoordinatorPlanToDraftShape,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import {
  planRepair,
  summarizeSeatShortfalls,
} from '@/features/coordinator-schedule/lib/scheduleRepair'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import i18n from '@/i18n'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { useStudentsStore } from '@/features/students/model/stores/students.store'
import { dayIsOpen } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { useAuthStore } from '@/store/auth.store'
import { useLoadingStore } from '@/store/loading.store'

const PRIORITY_STUDENT_IDS = new Set(['student-4', 'student-6', 'student-8'])

function ensureArray(value) {
  return Array.isArray(value) ? value : []
}

function toMinutes(time) {
  if (typeof time !== 'string' || !/^\d{2}:\d{2}$/.test(time)) return NaN
  const [h, m] = time.split(':').map(Number)
  if (!Number.isFinite(h) || !Number.isFinite(m)) return NaN
  return h * 60 + m
}

function toTime(minutes) {
  const safe = Math.max(0, Math.round(Number(minutes) || 0))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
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

function buildCourseEnrollmentPlan({ course, students }) {
  const prioritizedStudents = [...students].sort((a, b) => {
    const aPriority = PRIORITY_STUDENT_IDS.has(a.id) ? 1 : 0
    const bPriority = PRIORITY_STUDENT_IDS.has(b.id) ? 1 : 0
    return bPriority - aPriority
  })

  const sections = Array.isArray(course.sections)
    ? course.sections.map((item) => ({
        section_id: item.id,
        capacity: Number(item.capacity) || 0,
        assigned_student_ids: [],
      }))
    : []
  if (sections.length === 0) {
    return {
      course_id: course.id,
      total_eligible: students.length,
      total_assigned: 0,
      overflow_count: students.length,
      sections: [],
    }
  }

  const primarySection = sections[0]
  for (const student of prioritizedStudents) {
    if (
      PRIORITY_STUDENT_IDS.has(student.id) &&
      primarySection &&
      primarySection.assigned_student_ids.length < primarySection.capacity
    ) {
      primarySection.assigned_student_ids.push(student.id)
      continue
    }

    let assigned = false
    for (let attempts = 0; attempts < sections.length; attempts += 1) {
      const index = attempts % sections.length
      const section = sections[index]
      if (section.assigned_student_ids.length < section.capacity) {
        section.assigned_student_ids.push(student.id)
        assigned = true
        break
      }
    }
    if (!assigned) {
      // no free capacity left in any section
      continue
    }
  }

  const totalAssigned = sections.reduce(
    (sum, section) => sum + section.assigned_student_ids.length,
    0,
  )
  return {
    course_id: course.id,
    total_eligible: students.length,
    total_assigned: totalAssigned,
    overflow_count: Math.max(0, students.length - totalAssigned),
    sections,
  }
}

function normalizeText(value) {
  return `${value || ''}`.trim().toLowerCase()
}

function resolveInstructorIdForUser(instructors, user) {
  const userId = `${user?.id || ''}`.trim()
  const userEmail = normalizeText(user?.email)
  const userName = normalizeText(user?.name)
  const match = instructors.find((item) => {
    return (
      item.id === userId ||
      item.user_id === userId ||
      normalizeText(item.email) === userEmail ||
      normalizeText(item.name) === userName
    )
  })
  return match?.id ?? ''
}

function resolveStudentIdForUser(students, user) {
  const userId = `${user?.id || ''}`.trim()
  const userEmail = normalizeText(user?.email)
  const userName = normalizeText(user?.name)
  const match = students.find((item) => {
    return (
      item.id === userId ||
      item.user_id === userId ||
      normalizeText(item.email) === userEmail ||
      normalizeText(item.name) === userName
    )
  })
  return match?.id ?? ''
}

export const useCoordinatorScheduleStore = defineStore('coordinatorSchedule', () => {
  const initialized = ref(false)
  const loading = ref(false)
  const saving = ref(false)
  const generating = ref(false)
  const editableDraft = ref({ semester_id: '', sessions: [] })
  const generatedDraft = ref(null)
  const validationErrors = ref([])
  const conflictSessionIds = ref([])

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
  const referenceGaps = ref([])

  /** Whether this role may read the student lists at all. */
  const mayReadStudents = computed(() => useAuthStore().hasPermission('users.view'))
  const activePlanId = ref('')
  const planStatus = ref('draft')
  const lastSaveError = ref('')
  const publishing = ref(false)
  // Positions as last loaded or saved; anything else is an unsaved change.
  const savedSignature = ref('')
  /** @type {import('vue').Ref<{ algorithm: string, durationMs: number, finishedAt: string }|null>} */
  const lastGenerationStats = ref(null)
  /** @type {import('vue').Ref<{ code: string, reason?: string, hardViolations?: number }|null>} */
  const lastGenerationFailure = ref(null)
  /** @type {import('vue').Ref<{ jobId: string, algorithm: string, startedAt: number, userId: string, semesterId: string }|null>} */
  const activeJob = ref(null)
  /** A generated result is waiting to be reviewed (survives leaving the page). */
  const reviewPending = ref(false)
  /** @type {import('vue').Ref<Record<string, unknown>|null>} */
  const lastGenerationRequest = ref(null)
  /** @type {import('vue').Ref<Record<string, unknown>|null>} */
  const scheduleBoardContext = ref(null)

  const coursesStore = useCoursesStore()
  const instructorsStore = useInstructorsStore()
  const roomsStore = useRoomsStore()
  const organizationStore = useOrganizationStore()
  const semestersStore = useSemestersStore()
  const studentsStore = useStudentsStore()
  const loadingStore = useLoadingStore()

  const activeSemester = computed(
    () => semestersStore.semesters.find((item) => item.is_active) ?? null,
  )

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
    for (const course of coursesStore.courses) {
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
        coursesStore.semesterOfferings
          .filter((item) => item.semester_id === activeSemester.value?.id && item.is_active)
          .map((item) => item.course_id),
      ),
  )

  const enrollmentPlan = computed(() => {
    const activeCourses = coursesStore.courses.filter((item) => activeCourseIds.value.has(item.id))
    const activeStudents = studentsStore.students.filter(
      (item) => item.is_active && item.study_status === 'regular',
    )

    return activeCourses.map((course) => {
      const minLevel = Number(course.min_student_year_level)
      const maxLevel = Number(course.max_student_year_level)
      // An unset bound arrives as null or '', and Number() turns both into 0. Read
      // as a real bound, an unset maximum used to exclude every single student.
      const hasMin =
        course.min_student_year_level !== null &&
        course.min_student_year_level !== '' &&
        Number.isFinite(minLevel)
      const hasMax =
        course.max_student_year_level !== null &&
        course.max_student_year_level !== '' &&
        Number.isFinite(maxLevel)
      const eligible = activeStudents.filter((student) => {
        if (student.faculty_id !== course.faculty_id) return false
        if (student.department_id !== course.department_id) return false
        if (hasMin && student.year_level < minLevel) return false
        if (hasMax && student.year_level > maxLevel) return false
        return true
      })
      return buildCourseEnrollmentPlan({ course, students: eligible })
    })
  })

  /**
   * Courses whose sections cannot seat everyone who could take them. It holds
   * before a single lecture exists, so it is a note on the page rather than a
   * conflict, and it never blocks saving or publishing.
   */
  const seatShortfalls = computed(() =>
    summarizeSeatShortfalls(
      enrollmentPlan.value,
      new Map(coursesStore.courses.map((item) => [item.id, item])),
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
    const courseById = new Map(coursesStore.courses.map((item) => [item.id, item]))

    // A list that never arrived cannot prove a session wrong. Each of these
    // checks asks "is this room / teacher / course one I know of", and answers
    // no for everything when the list behind it is empty — so a single refused
    // request used to mark every lecture in a generated week as a conflict,
    // which read as though the generator had produced nothing but clashes.
    // Absence of data is not evidence of a clash: the check is skipped and the
    // gap reported instead, while the room, instructor and student overlap
    // checks below carry on, since those read the draft itself.
    const known = {
      rooms: roomById.size > 0,
      instructors: instructorById.size > 0,
      courses: courseById.size > 0,
      offerings: activeCourseIds.value.size > 0,
      // A list this role may not read is not a list that failed to arrive.
      // Reporting it as a gap told every coordinator, on every visit, that
      // their week had not been fully checked — and read as though the
      // students' timetables had gone missing.
      students: !mayReadStudents.value || studentsStore.students.length > 0,
    }
    const gaps = Object.entries(known)
      .filter(([, loaded]) => !loaded)
      .map(([name]) => name)
    for (const session of ensureArray(draft?.sessions)) {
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
      if (known.rooms && (!roomEntity || roomEntity.status !== 'available')) {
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
      if (requiresLab && roomEntity && roomEntity.type !== 'lab') {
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

    // Sections that cannot seat every eligible student used to be counted here,
    // which reported conflicts on an empty board and blocked saving a draft that
    // had nothing wrong with it. It is a fact about the courses, not about this
    // week, so it lives in seatShortfalls and blocks nothing.

    const studentScheduleMap = new Map()
    const sessions = ensureArray(draft?.sessions)
    for (const session of sessions) {
      const courseId = `${session?.course_id || ''}`.trim()
      const sectionId = `${session?.section_id || ''}`.trim()
      const day = `${session?.day || ''}`.trim()
      const startMinutes = toMinutes(`${session?.start || ''}`.trim())
      const endMinutes = toMinutes(`${session?.end || ''}`.trim())
      const sessionId = `${session?.id || ''}`.trim()
      if (
        !courseId ||
        !sectionId ||
        !day ||
        !Number.isFinite(startMinutes) ||
        !Number.isFinite(endMinutes)
      ) {
        continue
      }

      const coursePlan = enrollmentPlan.value.find((item) => item.course_id === courseId)
      const sectionPlan = coursePlan?.sections?.find((item) => item.section_id === sectionId)
      const studentIds = Array.isArray(sectionPlan?.assigned_student_ids)
        ? sectionPlan.assigned_student_ids
        : []

      for (const studentId of studentIds) {
        const key = `${studentId}|${day}`
        if (!studentScheduleMap.has(key)) studentScheduleMap.set(key, [])
        studentScheduleMap.get(key).push({ start: startMinutes, end: endMinutes, id: sessionId })
      }
    }

    for (const intervals of studentScheduleMap.values()) {
      const caught = overlappingIds(intervals)
      if (caught.size) {
        errors.push('student-overlap')
        for (const id of caught) conflicted.add(id)
      }
    }

    return {
      errors,
      conflictIds: [...conflicted],
      gaps,
    }
  }

  function validateDraft(draft) {
    const analysis = analyzeDraft(draft)
    validationErrors.value = analysis.errors
    conflictSessionIds.value = analysis.conflictIds
    referenceGaps.value = analysis.gaps
    return analysis.errors.length === 0
  }

  function getLectureStudents(session) {
    return Array.isArray(session?.students) ? session.students : []
  }

  function getInstructorSessionsForUser(user) {
    const instructorId = resolveInstructorIdForUser(instructorsStore.instructors, user)
    if (!instructorId) return []
    return ensureArray(editableDraft.value?.sessions)
      .filter((session) => `${session?.instructor_id || ''}`.trim() === instructorId)
      .map((session) => ({ ...session }))
  }

  function getStudentSessionsForUser(user) {
    const studentId = resolveStudentIdForUser(studentsStore.students, user)
    if (!studentId) return []

    return ensureArray(editableDraft.value?.sessions)
      .filter((session) => {
        const courseId = `${session?.course_id || ''}`.trim()
        const sectionId = `${session?.section_id || ''}`.trim()
        if (!courseId || !sectionId) return false
        const plan = enrollmentPlan.value.find((item) => item.course_id === courseId)
        const sectionPlan = plan?.sections?.find((item) => item.section_id === sectionId)
        return Array.isArray(sectionPlan?.assigned_student_ids)
          ? sectionPlan.assigned_student_ids.includes(studentId)
          : false
      })
      .map((session) => ({ ...session }))
  }

  /**
   * A name in the reading language, Arabic first.
   *
   * The board used to take `name_en` for both the course and the room whatever
   * language the page was in, so an Arabic reader got an English timetable.
   */
  function localName(entity) {
    if (!entity) return ''
    const ar = `${entity.name_ar || ''}`.trim()
    const en = `${entity.name_en || ''}`.trim()
    return i18n.global.locale.value === 'ar' ? ar || en : en || ar
  }

  function enrichDraftRelations(draft) {
    const courseById = new Map(coursesStore.courses.map((item) => [item.id, item]))
    const courseByCode = new Map(
      coursesStore.courses.map((item) => [normalizeText(item.code), item]),
    )
    const instructorById = new Map(instructorsStore.instructors.map((item) => [item.id, item]))
    const instructorByName = new Map(
      instructorsStore.instructors.map((item) => [normalizeText(item.name), item]),
    )
    const roomById = new Map(roomsStore.rooms.map((item) => [item.id, item]))
    const roomByName = new Map(roomsStore.rooms.map((item) => [normalizeText(item.name_en), item]))

    return {
      ...cloneDraft(draft),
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

    return { ...cloneDraft(draft), sessions: kept }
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

  async function ensureInitialized() {
    if (initialized.value) return
    loading.value = true
    try {
      try {
        scheduleBoardContext.value = await scheduleBoardService.getCoordinatorScheduleBoardContext()
      } catch {
        scheduleBoardContext.value = null
      }
      // The structure is loaded here in its own right, not as a side effect of
      // the roster: the board needs the colleges to offer a generation scope,
      // and a dependency that only holds by accident stops holding.
      await Promise.all([
        semestersStore.ensureInitialized(),
        roomsStore.ensureInitialized(),
        instructorsStore.ensureInitialized(),
        // Student records belong to whoever administers accounts, not to
        // whoever builds the timetable. Asking anyway fired a request that
        // could only ever be refused; the clash check that needs them reports
        // itself as unavailable instead.
        mayReadStudents.value ? studentsStore.ensureInitialized() : Promise.resolve(false),
        coursesStore.ensureInitialized(),
        organizationStore.ensureInitialized(),
      ])
      const semesterId = activeSemester.value?.id ?? ''
      if (!semesterId) {
        editableDraft.value = cloneDraft({ semester_id: '', sessions: [] })
        activePlanId.value = ''
        planStatus.value = 'draft'
        validateDraft(editableDraft.value)
        initialized.value = true
        return
      }

      try {
        const resolved = await coordinatorScheduleService.resolveOrCreateDraftPlan(semesterId)
        activePlanId.value = resolved.planId
        planStatus.value = resolved.status || 'draft'
        const normalizedFetched = sanitizeDraft(
          enrichDraftRelations({
            semester_id: resolved.semester_id || semesterId,
            sessions: resolved.sessions,
          }),
        )
        editableDraft.value = cloneDraft(normalizedFetched)
        validateDraft(editableDraft.value)
      } catch {
        activePlanId.value = ''
        planStatus.value = 'draft'
        editableDraft.value = cloneDraft({ semester_id: semesterId, sessions: [] })
        validateDraft(editableDraft.value)
      }
    } finally {
      loading.value = false
      markSaved()
      initialized.value = true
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
    if (!session) return null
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
    if (`${planStatus.value}` === 'published') return false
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
  function moveGeneratedSession(sessionId, nextDay, nextStart) {
    if (!generatedDraft.value) return false
    const next = draftWithMove(generatedDraft.value, sessionId, nextDay, nextStart)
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
  }) {
    if (`${planStatus.value}` === 'published') return ''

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
    const offering = coursesStore.semesterOfferings.find(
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
        },
      ],
    })
    editableDraft.value = next

    return id
  }

  /** Takes a lecture off the board. */
  function removeSession(sessionId) {
    if (`${planStatus.value}` === 'published') return false
    const sessions = ensureArray(editableDraft.value?.sessions)
    const next = sessions.filter((item) => item.id !== sessionId)
    if (next.length === sessions.length) return false

    editableDraft.value = { ...editableDraft.value, sessions: next }

    return true
  }

  /** Empties the board, so a week can be built from nothing. */
  function clearSessions() {
    if (`${planStatus.value}` === 'published') return false
    if (ensureArray(editableDraft.value?.sessions).length === 0) return false

    editableDraft.value = { ...editableDraft.value, sessions: [] }

    return true
  }

  /**
   * The moves that would clear every clash the board can clear, and the lectures
   * no move can help. Applying the moves is left to the caller, so each one goes
   * through the board's own history and can be undone.
   */
  function planDraftRepair() {
    const sectionById = new Map()
    for (const course of coursesStore.courses) {
      for (const section of course.sections ?? []) sectionById.set(section.id, section)
    }
    const studentsBySection = new Map()
    for (const plan of enrollmentPlan.value) {
      for (const section of plan.sections ?? []) {
        studentsBySection.set(section.section_id, section.assigned_student_ids ?? [])
      }
    }

    return planRepair({
      sessions: ensureArray(editableDraft.value?.sessions),
      days: enabledStudyDayValues.value,
      slots: timeSlots.value,
      rooms: roomsStore.rooms,
      sectionById,
      instructorById: new Map(instructorsStore.instructors.map((item) => [item.id, item])),
      activeCourseIds: activeCourseIds.value,
      studentsBySection,
    })
  }

  async function saveEditableDraft() {
    if (`${planStatus.value}` === 'published') return false
    if (!activePlanId.value) return false
    editableDraft.value = enrichDraftRelations(editableDraft.value)
    editableDraft.value = sanitizeDraft(editableDraft.value)
    if (!validateDraft(editableDraft.value)) return false
    if (!activeSemester.value?.id) return false
    saving.value = true
    try {
      const synced = await coordinatorScheduleService.syncPlanSessions(
        activePlanId.value,
        editableDraft.value.sessions,
      )
      const mapped = mapCoordinatorPlanToDraftShape(synced)
      planStatus.value = mapped.status || planStatus.value
      const normalized = sanitizeDraft(
        enrichDraftRelations({
          semester_id: mapped.semester_id || activeSemester.value.id,
          sessions: mapped.sessions,
        }),
      )
      editableDraft.value = cloneDraft(normalized)
      validateDraft(editableDraft.value)
      markSaved()
      lastSyncError = null
      return true
    } catch (error) {
      lastSyncError = error
      return false
    } finally {
      saving.value = false
    }
  }

  /* ---- Generation -------------------------------------------------------------
     The job runs on the server (cron), so it does not depend on this page:
     users can navigate away, reload or come back later. The active job is
     remembered per user and polling resumes; the result waits for review. */

  const GENERATION_STORAGE_KEY = 'optitime.generationJob'
  let pollPromise = null

  function currentUserId() {
    return `${useAuthStore().user?.id || ''}`
  }

  function persistJob(job) {
    try {
      if (job) window.localStorage.setItem(GENERATION_STORAGE_KEY, JSON.stringify(job))
      else window.localStorage.removeItem(GENERATION_STORAGE_KEY)
    } catch {
      // Storage unavailable (private mode): polling still works for this visit.
    }
  }

  function readPersistedJob() {
    try {
      const job = JSON.parse(window.localStorage.getItem(GENERATION_STORAGE_KEY) || 'null')
      if (!job?.jobId || job.userId !== currentUserId()) return null
      // After a day the server has long finished or failed it.
      if (Date.now() - Number(job.startedAt || 0) > 24 * 3600 * 1000) return null
      return job
    } catch {
      return null
    }
  }

  function failureFromResult(result) {
    return result && typeof result === 'object'
      ? {
          code: 'infeasible',
          reason: `${result.reason || ''}`,
          hardViolations: Number(result.meta?.hard_violations ?? 0) || 0,
        }
      : { code: 'timeout' }
  }

  function finishJob() {
    activeJob.value = null
    persistJob(null)
    generating.value = false
    loadingStore.finishGenerationTracking()
  }

  async function generateSchedule(algorithm) {
    if (!activeSemester.value?.id || generating.value) return false
    const algo = algorithm === 'backtracking' ? 'backtracking' : 'genetic'
    generating.value = true
    lastGenerationFailure.value = null
    loadingStore.startGenerationTracking(algo, { inline: true })

    // A full regeneration from the semester's courses, sections and rooms.
    // Sending the current draft as baseDraft locked every existing session in
    // place (and flattened lab/enrollment data), so nothing could change.
    /** @type {Record<string, unknown>} */
    const body = {
      algorithm: algo,
      semester_id: activeSemester.value.id,
      seed: Math.floor(Math.random() * 2147483647),
    }
    const settingsId = scheduleBoardContext.value?.settings_id
    if (settingsId) body.settings_id = settingsId
    // A department is the narrower of the two, and the server reads it first.
    if (scopeFacultyId.value) body.faculty_id = scopeFacultyId.value
    if (scopeDepartmentId.value) body.department_id = scopeDepartmentId.value

    const { ok, data } = await coordinatorScheduleService
      .generateSchedule(body)
      .catch(() => ({ ok: false, data: null }))
    const jobId = `${data?.job_id || ''}`.trim()
    if (!ok || !jobId) {
      finishJob()
      lastGenerationFailure.value = {
        code: 'request',
        reason: `${data?.reason || data?.message || ''}`,
      }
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
    persistJob(job)
    lastGenerationRequest.value = { ...body }
    loadingStore.updateGenerationTracking({
      jobId,
      status: `${data?.status || 'queued'}`.toLowerCase(),
      progress: Number(data?.progress ?? 0),
    })
    return pollActiveJob()
  }

  /** Picks up a job this user started earlier in this browser. */
  function resumeGeneration() {
    if (pollPromise) return pollPromise
    if (activeJob.value) return pollActiveJob()
    const job = readPersistedJob()
    if (!job) return null
    activeJob.value = job
    lastGenerationRequest.value = { algorithm: job.algorithm, semester_id: job.semesterId }
    generating.value = true
    loadingStore.startGenerationTracking(job.algorithm, { inline: true })
    loadingStore.updateGenerationTracking({ jobId: job.jobId, status: 'queued', progress: 0 })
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
        loadingStore.updateGenerationTracking({
          jobId: job.jobId,
          status,
          progress: Number(polled.data.progress ?? 0),
          queuePosition: Number(polled.data.queue_position ?? 0),
        })
        if (status === 'completed') return receiveResult(job, polled.data.result)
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

  async function receiveResult(job, result) {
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
      durationMs: Date.now() - Number(job.startedAt || Date.now()),
      finishedAt: new Date().toISOString(),
    }
    reviewPending.value = true
    finishJob()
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
    const fresh = ensureArray(generated?.sessions)
    if (!scopeDepartmentId.value && !scopeFacultyId.value) return fresh

    const untouched = ensureArray(editableDraft.value?.sessions).filter(
      (session) => !inScope(session),
    )

    return [...untouched, ...fresh]
  }

  async function confirmAndSaveGeneratedSchedule() {
    if (!generatedDraft.value || !lastGenerationRequest.value) return false
    if (!activeSemester.value?.id) return false
    generating.value = true
    lastSaveError.value = ''
    lastPublishProblem.value = null
    try {
      // Persist exactly the previewed generated sessions as published,
      // instead of triggering a second generation on publish.
      const publishedPlan = await coordinatorScheduleService.createPlan({
        semester_id: activeSemester.value.id,
        status: 'draft',
      })
      const publishedId = publishedPlan?.id
      if (!publishedId) return false
      const wholeWeek = weekAfterAccepting(generatedDraft.value)
      await coordinatorScheduleService.syncPlanSessions(publishedId, wholeWeek)
      await coordinatorScheduleService.updatePlanMetadata(publishedId, {
        status: 'published',
      })

      // Best-effort UX continuity: if this follow-up fails, keep publish success.
      try {
        const editablePlan = await coordinatorScheduleService.createPlan({
          semester_id: activeSemester.value.id,
          status: 'draft',
        })
        const editableId = editablePlan?.id
        if (editableId) {
          const synced = await coordinatorScheduleService.syncPlanSessions(editableId, wholeWeek)
          const mapped = mapCoordinatorPlanToDraftShape(synced)
          activePlanId.value = mapped.planId
          planStatus.value = mapped.status || 'draft'
          editableDraft.value = cloneDraft(
            sanitizeDraft(
              enrichDraftRelations({
                semester_id: mapped.semester_id || activeSemester.value.id,
                sessions: mapped.sessions,
              }),
            ),
          )
          validateDraft(editableDraft.value)
          markSaved()
        }
      } catch {
        lastSaveError.value = 'published_but_draft_copy_failed'
      }

      generatedDraft.value = null
      lastGenerationRequest.value = null
      reviewPending.value = false
      return true
    } catch (error) {
      lastSaveError.value = 'publish_failed'
      lastPublishProblem.value = publishProblemFrom(error)
      return false
    } finally {
      generating.value = false
    }
  }

  /**
   * Saves the editable draft, then publishes a copy of it. Instructors and
   * students read the newest published plan, so this supersedes the old one.
   * The editable plan stays a draft for further changes.
   */
  /**
   * Why the last publish was refused, in terms the page can translate.
   *
   * The server says which checks refused a week — before students are placed
   * (hard_breakdown: a room or teacher double-booked, a section missing, a
   * teacher over their maximum…) and after (problems: a student in two
   * places, a room over capacity…). Each is kept with its count, so the
   * screen can name every one of them. An earlier version guessed a single
   * reason from whether any error text came back at all, and told a
   * coordinator their students clashed when a teacher's contract was the
   * issue. The server's own English sentences are never shown.
   *
   * @type {import('vue').Ref<null | { kind: string, reasons: Array<{ key: string, count: number }> }>}
   */
  const lastPublishProblem = ref(null)

  /** The last refusal of a save, kept so a publish that saved first can explain it. */
  let lastSyncError = null

  function publishProblemFrom(error) {
    if (!error) return { kind: 'server', reasons: [] }
    if (!error.status) return { kind: 'network', reasons: [] }
    const meta = error.data?.meta ?? {}
    const counts = new Map()
    for (const source of [meta.hard_breakdown, meta.problems]) {
      for (const [key, value] of Object.entries(source ?? {})) {
        const count = Number(value) || 0
        if (count > 0) counts.set(key, (counts.get(key) ?? 0) + count)
      }
    }
    if (counts.size) {
      return {
        kind: 'reasons',
        reasons: [...counts.entries()].map(([key, count]) => ({ key, count })),
      }
    }
    return { kind: 'server', reasons: [] }
  }

  async function publishEditableDraft() {
    if (!activeSemester.value?.id) return false
    lastPublishProblem.value = null
    lastSyncError = null
    if (!(await saveEditableDraft())) {
      // Refused by the server while saving, or stopped here because the board
      // itself still shows problems — the two are told apart.
      lastPublishProblem.value = lastSyncError
        ? publishProblemFrom(lastSyncError)
        : { kind: 'board', reasons: [] }
      return false
    }
    publishing.value = true
    lastSaveError.value = ''
    try {
      const plan = await coordinatorScheduleService.createPlan({
        semester_id: activeSemester.value.id,
        status: 'draft',
      })
      if (!plan?.id) return false
      await coordinatorScheduleService.syncPlanSessions(plan.id, editableDraft.value.sessions)
      await coordinatorScheduleService.updatePlanMetadata(plan.id, { status: 'published' })
      return true
    } catch (error) {
      lastSaveError.value = 'publish_failed'
      lastPublishProblem.value = publishProblemFrom(error)
      return false
    } finally {
      publishing.value = false
    }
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

  watch(
    editableDraft,
    (nextValue) => {
      if (!nextValue) return
      const analysis = analyzeDraft(nextValue)
      validationErrors.value = analysis.errors
      conflictSessionIds.value = analysis.conflictIds
      referenceGaps.value = analysis.gaps
    },
    { deep: true },
  )

  return {
    loading,
    saving,
    generating,
    editableDraft,
    generatedDraft,
    activePlanId,
    planStatus,
    activeSemester,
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
    publishing,
    hasUnsavedChanges,
    lastGenerationStats,
    lastGenerationFailure,
    initialized,
    kpis,
    enrollmentPlan,
    seatShortfalls,
    ensureInitialized,
    moveSession,
    moveGeneratedSession,
    lastPublishProblem,
    addSession,
    removeSession,
    clearSessions,
    planDraftRepair,
    saveEditableDraft,
    generateSchedule,
    resumeGeneration,
    activeJob,
    reviewPending,
    clearGeneratedDraft,
    confirmAndSaveGeneratedSchedule,
    publishEditableDraft,
    validateDraft,
    analyzeDraft,
    getLectureStudents,
    getInstructorSessionsForUser,
    getStudentSessionsForUser,
  }
})

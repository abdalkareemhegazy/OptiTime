import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  CODE_PATTERN,
  MAX_HOURS,
  MAX_MEETING_MINUTES,
  MAX_MEETINGS,
  MAX_SECTION_CAPACITY,
  MAX_SECTIONS,
  MAX_YEAR_LEVEL,
  MIN_MEETING_MINUTES,
  unitsFor,
  wouldCreateLoop,
} from '@/features/courses/lib/courseCatalog'
import {
  courseErrorKey,
  courseFieldErrors,
  protectionFrom,
} from '@/features/courses/lib/courseErrors'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'

const KEY = 'pages.coursesManagement.editor'

let keySeed = 0
/** Client keys are never reused, so removing a section can never collide two others. */
function nextKey() {
  keySeed += 1
  return `s${keySeed}`
}

function blank(value) {
  return value === null || value === undefined ? '' : value
}

function snapshot(draft) {
  return JSON.stringify({
    ...draft,
    // The client key is not part of the course; JSON drops the undefined.
    sections: draft.sections.map((section) => ({ ...section, key: undefined })),
  })
}

/**
 * State for the course panel, returned as one reactive object.
 *
 * The panel protects the timetable while it edits the course: a teacher or a
 * section whose lectures are published, or already carry marks, cannot be taken
 * out; prerequisites that would close a loop cannot be chosen; and whatever a
 * save would remove from draft timetables is counted before it happens.
 */
export function useCourseEditor({
  courses,
  faculties,
  departmentIndex,
  instructorIndex,
  roomFit,
  canUpdate,
}) {
  const store = useCoursesStore()
  const instructorsStore = useInstructorsStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive({
    code: '',
    name_ar: '',
    name_en: '',
    faculty_id: '',
    department_id: '',
    required_hours: 3,
    room_consumed_hours: '',
    lab_consumed_hours: '',
    min_student_year_level: '',
    max_student_year_level: '',
    prerequisite_course_ids: [],
    sections: [],
  })
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const confirmingDiscard = ref(false)
  const prerequisiteQuery = ref('')
  const teacherPicker = reactive({ key: '', query: '' })

  const readOnly = computed(() => mode.value === 'view')

  function sectionDraft(type, index) {
    return {
      key: nextKey(),
      id: null,
      section_name: t(`${KEY}.defaults.${type}`, { count: index }),
      section_type: type,
      capacity: type === 'lab' ? 25 : 40,
      // Left empty on purpose: the timetable works the meetings out from the
      // course's weekly hours unless this group says otherwise.
      meetings_per_week: '',
      meeting_minutes: '',
      instructor_ids: [],
    }
  }

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    serverFields.value = {}
    confirmingDiscard.value = false
    prerequisiteQuery.value = ''
    teacherPicker.key = ''
    teacherPicker.query = ''
    open.value = true
  }

  function openCreate() {
    load(
      {
        code: '',
        name_ar: '',
        name_en: '',
        faculty_id: '',
        department_id: '',
        required_hours: 3,
        room_consumed_hours: '',
        lab_consumed_hours: '',
        min_student_year_level: '',
        max_student_year_level: '',
        prerequisite_course_ids: [],
        sections: [sectionDraft('room', 1)],
      },
      'create',
      null,
    )
  }

  function openCourse(target) {
    const row = target.row
    load(
      {
        code: row.code,
        name_ar: row.name_ar,
        name_en: row.name_en,
        faculty_id: target.facultyId,
        department_id: row.department_id,
        required_hours: row.required_hours,
        room_consumed_hours: blank(row.room_consumed_hours),
        lab_consumed_hours: blank(row.lab_consumed_hours),
        min_student_year_level: blank(row.min_student_year_level),
        max_student_year_level: blank(row.max_student_year_level),
        prerequisite_course_ids: [...(row.prerequisite_course_ids || [])],
        sections: (row.sections || []).map((section) => ({
          key: nextKey(),
          id: section.id,
          section_name: section.section_name,
          section_type: section.section_type,
          capacity: section.capacity,
          meetings_per_week: section.meetings_per_week ?? '',
          meeting_minutes: section.meeting_minutes ?? '',
          instructor_ids: [...(section.instructor_ids || [])],
        })),
      },
      canUpdate.value ? 'edit' : 'view',
      target,
    )
  }

  /* ---- What the saved course already holds --------------------------------------- */

  /** Saved section id → its lectures, and each teacher's lectures in it. */
  const savedUsage = computed(() => {
    const index = new Map()
    for (const section of view.value?.row?.sections || []) {
      index.set(section.id, {
        type: section.section_type,
        sessions: section.sessions_count,
        published: section.published_sessions_count,
        graded: section.graded_count,
        teachers: new Map(
          (section.assignments || []).map((item) => [
            item.instructor_id,
            {
              sessions: item.sessions_count,
              published: item.published_sessions_count,
              graded: item.graded_count,
            },
          ]),
        ),
      })
    }
    return index
  })

  function isProtected(usage) {
    return Boolean(usage && (usage.published > 0 || usage.graded > 0))
  }

  /** A teacher whose lectures in this section are published or marked stays. */
  function teacherLocked(section, instructorId) {
    if (!section.id) return false
    return isProtected(savedUsage.value.get(section.id)?.teachers.get(instructorId))
  }

  /** So does a section holding any such lecture. */
  function sectionLocked(section) {
    if (!section.id) return false
    return isProtected(savedUsage.value.get(section.id))
  }

  /** Lectures in draft timetables that saving would remove. */
  const draftLecturesLost = computed(() => {
    let lost = 0
    for (const [sectionId, usage] of savedUsage.value) {
      const kept = draft.sections.find((section) => section.id === sectionId)
      if (!kept) {
        lost += usage.sessions - usage.published
        continue
      }
      // Switched between classroom and lab: every lecture it has sits in the
      // wrong kind of room, whichever teachers stay.
      if (kept.section_type !== usage.type) {
        lost += usage.sessions
        continue
      }
      for (const [instructorId, teacherUsage] of usage.teachers) {
        if (!kept.instructor_ids.includes(instructorId)) lost += teacherUsage.sessions
      }
    }
    return lost
  })

  /* ---- Editing ------------------------------------------------------------------- */

  function clearServerField(path) {
    if (serverFields.value[path]) {
      const next = { ...serverFields.value }
      delete next[path]
      serverFields.value = next
    }
    serverError.value = ''
  }

  function setField(field, value) {
    if (readOnly.value) return
    if (
      [
        'required_hours',
        'room_consumed_hours',
        'lab_consumed_hours',
        'min_student_year_level',
        'max_student_year_level',
      ].includes(field)
    ) {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    if (field === 'code') value = String(value ?? '').toUpperCase()

    if (field === 'faculty_id') {
      draft.faculty_id = value
      const stillInside = (faculties.value || [])
        .find((item) => item.id === value)
        ?.departments?.some((item) => item.id === draft.department_id)
      if (!stillInside) draft.department_id = ''
      clearServerField('department_id')
      return
    }
    if (field === 'department_id') {
      draft.department_id = value
      const place = departmentIndex.value.get(value)
      if (place) draft.faculty_id = place.facultyId
      clearServerField('department_id')
      clearServerField('code')
      return
    }

    draft[field] = value
    clearServerField(field)
  }

  function addSection(type) {
    if (readOnly.value || draft.sections.length >= MAX_SECTIONS) return
    const sameType = draft.sections.filter((section) => section.section_type === type).length
    draft.sections.push(sectionDraft(type, sameType + 1))
    serverError.value = ''
  }

  function removeSection(key) {
    if (readOnly.value) return
    const index = draft.sections.findIndex((section) => section.key === key)
    if (index < 0 || sectionLocked(draft.sections[index])) return
    draft.sections.splice(index, 1)
    if (teacherPicker.key === key) teacherPicker.key = ''
    serverError.value = ''
  }

  function sectionPath(key, field) {
    const index = draft.sections.findIndex((section) => section.key === key)
    return `sections.${index}.${field}`
  }

  function setSectionField(key, field, value) {
    if (readOnly.value) return
    const section = draft.sections.find((item) => item.key === key)
    if (!section) return
    if (field === 'capacity' || field === 'meetings_per_week' || field === 'meeting_minutes') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    // A section with published lectures keeps its kind: a lab turned into a room
    // would leave those lectures in the wrong kind of room.
    if (field === 'section_type' && sectionLocked(section)) return
    section[field] = value
    clearServerField(sectionPath(key, field))
  }

  function toggleTeacher(key, instructorId) {
    if (readOnly.value) return
    const section = draft.sections.find((item) => item.key === key)
    if (!section) return
    const index = section.instructor_ids.indexOf(instructorId)
    if (index >= 0) {
      if (teacherLocked(section, instructorId)) return
      section.instructor_ids.splice(index, 1)
    } else {
      section.instructor_ids.push(instructorId)
    }
    clearServerField(sectionPath(key, 'instructor_ids'))
  }

  function openTeacherPicker(key) {
    teacherPicker.key = teacherPicker.key === key ? '' : key
    teacherPicker.query = ''
  }

  function setTeacherQuery(value) {
    teacherPicker.query = String(value ?? '')
  }

  function setPrerequisiteQuery(value) {
    prerequisiteQuery.value = String(value ?? '')
  }

  function togglePrerequisite(courseId) {
    if (readOnly.value) return
    const index = draft.prerequisite_course_ids.indexOf(courseId)
    if (index >= 0) {
      draft.prerequisite_course_ids.splice(index, 1)
    } else {
      if (wouldCreateLoop(courses.value, view.value?.id, courseId)) return
      draft.prerequisite_course_ids.push(courseId)
    }
    clearServerField('prerequisite_course_ids')
  }

  /* ---- Choices ------------------------------------------------------------------- */

  const departmentOptions = computed(() => {
    const list = faculties.value || []
    const within = draft.faculty_id ? list.filter((item) => item.id === draft.faculty_id) : list
    return within.flatMap((faculty) =>
      (faculty.departments || []).map((department) => ({
        id: department.id,
        entity: department,
        faculty: draft.faculty_id ? null : faculty,
      })),
    )
  })

  const programmeYears = computed(
    () => departmentIndex.value.get(draft.department_id)?.programmeYears || 0,
  )

  /** Teachers for the open picker: the course's own department first. */
  const teacherChoices = computed(() => {
    const section = draft.sections.find((item) => item.key === teacherPicker.key)
    if (!section) return []
    const needle = teacherPicker.query.trim().toLowerCase()
    return [...instructorIndex.value.values()]
      .filter(
        (person) =>
          !needle ||
          person.name.toLowerCase().includes(needle) ||
          person.email.toLowerCase().includes(needle),
      )
      .map((person) => ({
        ...person,
        chosen: section.instructor_ids.includes(person.id),
        locked: teacherLocked(section, person.id),
        sameDepartment: Boolean(draft.department_id) && person.departmentId === draft.department_id,
      }))
      .sort(
        (a, b) =>
          Number(b.chosen) - Number(a.chosen) ||
          Number(b.sameDepartment) - Number(a.sameDepartment) ||
          Number(b.isActive) - Number(a.isActive) ||
          a.name.localeCompare(b.name),
      )
  })

  const prerequisiteChoices = computed(() => {
    const needle = prerequisiteQuery.value.trim().toLowerCase()
    const self = view.value?.id
    return (courses.value || [])
      .filter((row) => row.id !== self)
      .map((row) => ({
        id: row.id,
        code: row.code,
        name: locale.value === 'ar' ? row.name_ar || row.name_en : row.name_en || row.name_ar,
        chosen: draft.prerequisite_course_ids.includes(row.id),
        loops:
          !draft.prerequisite_course_ids.includes(row.id) &&
          wouldCreateLoop(courses.value, self, row.id),
      }))
      .filter(
        (item) =>
          item.chosen ||
          !needle ||
          item.code.toLowerCase().includes(needle) ||
          item.name.toLowerCase().includes(needle),
      )
      .sort(
        (a, b) =>
          Number(b.chosen) - Number(a.chosen) ||
          a.code.localeCompare(b.code, undefined, { numeric: true }),
      )
  })

  /** Each section with what the generator will make of it. */
  const sectionFacts = computed(() =>
    draft.sections.map((section) => {
      const stated = Number(section.meetings_per_week) || 0
      const units = stated > 0 ? stated : unitsFor(draft, section.section_type)
      const limit =
        section.section_type === 'lab' ? roomFit.value.largestLab : roomFit.value.largestAny
      const capacity = Number(section.capacity) || 0
      const teachers = section.instructor_ids
        .map((id) => instructorIndex.value.get(id))
        .filter(Boolean)
      return {
        key: section.key,
        units,
        statedPlan: stated > 0 || Number(section.meeting_minutes) > 0,
        meetingMinutes: Number(section.meeting_minutes) || 0,
        weeklySessions: units * section.instructor_ids.length,
        roomLimit: roomFit.value.known ? limit : null,
        tooBig: roomFit.value.known && limit > 0 && capacity > limit,
        noLab:
          roomFit.value.known && section.section_type === 'lab' && roomFit.value.labCount === 0,
        noTeacher: section.instructor_ids.length === 0,
        teachersOff: teachers.length > 0 && teachers.every((person) => !person.isActive),
        overloaded: teachers.filter((person) => person.over).map((person) => person.name),
        locked: sectionLocked(section),
        usage: section.id ? savedUsage.value.get(section.id) || null : null,
      }
    }),
  )

  const weeklySessions = computed(() =>
    sectionFacts.value.reduce((sum, facts) => sum + facts.weeklySessions, 0),
  )

  /* ---- Checks -------------------------------------------------------------------- */

  function inRange(value, min, max) {
    const number = Number(value)
    return Number.isInteger(number) && number >= min && number <= max
  }

  const errors = computed(() => {
    const found = {}
    const code = String(draft.code || '').trim()
    if (!code) found.code = t(`${KEY}.errors.codeRequired`)
    else if (!CODE_PATTERN.test(code)) found.code = t(`${KEY}.errors.codeFormat`)
    else if (
      (courses.value || []).some(
        (row) =>
          row.id !== view.value?.id &&
          row.department_id === draft.department_id &&
          String(row.code).toUpperCase() === code,
      )
    ) {
      found.code = t(`${KEY}.errors.codeTaken`)
    }

    if (!String(draft.name_ar || '').trim()) found.name_ar = t(`${KEY}.errors.nameRequired`)
    if (!String(draft.name_en || '').trim()) found.name_en = t(`${KEY}.errors.nameRequired`)
    if (!draft.department_id) found.department_id = t(`${KEY}.errors.departmentRequired`)

    const hoursMessage = t(`${KEY}.errors.hoursRange`, { max: MAX_HOURS })
    if (!inRange(draft.required_hours, 1, MAX_HOURS)) found.required_hours = hoursMessage
    for (const field of ['room_consumed_hours', 'lab_consumed_hours']) {
      if (draft[field] !== '' && !inRange(draft[field], 1, MAX_HOURS)) found[field] = hoursMessage
    }

    const yearMessage = t(`${KEY}.errors.yearRange`, { max: MAX_YEAR_LEVEL })
    for (const field of ['min_student_year_level', 'max_student_year_level']) {
      if (draft[field] !== '' && !inRange(draft[field], 1, MAX_YEAR_LEVEL))
        found[field] = yearMessage
    }
    if (
      !found.min_student_year_level &&
      !found.max_student_year_level &&
      draft.min_student_year_level !== '' &&
      draft.max_student_year_level !== '' &&
      Number(draft.min_student_year_level) > Number(draft.max_student_year_level)
    ) {
      found.max_student_year_level = t(`${KEY}.errors.yearOrder`)
    }

    const names = new Map()
    draft.sections.forEach((section) => {
      const name = String(section.section_name || '').trim()
      const lower = name.toLowerCase()
      if (!name)
        found[`sections.${section.key}.section_name`] = t(`${KEY}.errors.sectionNameRequired`)
      else if (names.has(lower))
        found[`sections.${section.key}.section_name`] = t(`${KEY}.errors.sectionNameTaken`)
      names.set(lower, true)
      if (!inRange(section.capacity, 1, MAX_SECTION_CAPACITY)) {
        found[`sections.${section.key}.capacity`] = t(`${KEY}.errors.capacityRange`, {
          max: MAX_SECTION_CAPACITY,
        })
      }
      // Both are optional; a number that is there has to be one the week can hold.
      if (
        section.meetings_per_week !== '' &&
        !inRange(section.meetings_per_week, 1, MAX_MEETINGS)
      ) {
        found[`sections.${section.key}.meetings_per_week`] = t(`${KEY}.errors.meetingsRange`, {
          max: MAX_MEETINGS,
        })
      }
      if (
        section.meeting_minutes !== '' &&
        !inRange(section.meeting_minutes, MIN_MEETING_MINUTES, MAX_MEETING_MINUTES)
      ) {
        found[`sections.${section.key}.meeting_minutes`] = t(`${KEY}.errors.meetingMinutesRange`, {
          min: MIN_MEETING_MINUTES,
          max: MAX_MEETING_MINUTES,
        })
      }
    })
    return found
  })

  /** Server field errors, re-keyed from payload positions to the sections they belong to. */
  const serverErrors = computed(() => {
    const found = {}
    for (const [path, key] of Object.entries(serverFields.value)) {
      const match = path.match(/^sections\.(\d+)\.(.+)$/)
      if (match) {
        const section = draft.sections[Number(match[1])]
        if (section) found[`sections.${section.key}.${match[2]}`] = t(key)
      } else {
        found[path] = t(key)
      }
    }
    return found
  })

  const visibleErrors = computed(() => {
    const client = attempted.value ? errors.value : {}
    return { ...serverErrors.value, ...client }
  })

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  /**
   * Things worth saying that are not mistakes, drawn from the draft as typed.
   *
   * draftLecturesLost — saving removes lectures from draft timetables
   * noTeacher         — a section nobody teaches produces no lectures
   * tooBig            — a section larger than any room that could hold it
   * noLabRoom         — lab sections, but no lab in service
   * labHoursWithoutLab— lab hours set on a course with no lab section
   * sharedTeaching    — each teacher of a section gives the full hours again
   * yearOffProgramme  — the lowest year is past the end of the programme
   * noSections        — nothing to place at all
   */
  const notices = computed(() => {
    const list = []
    if (mode.value === 'edit' && draftLecturesLost.value > 0) {
      list.push({ key: 'draftLecturesLost', count: draftLecturesLost.value, tone: 'warn' })
    }
    if (!draft.sections.length) list.push({ key: 'noSections', tone: 'hard' })
    const noTeacher = sectionFacts.value.filter((facts) => facts.noTeacher).length
    if (noTeacher && draft.sections.length)
      list.push({ key: 'noTeacher', count: noTeacher, tone: 'hard' })
    const tooBig = sectionFacts.value.filter((facts) => facts.tooBig).length
    if (tooBig) list.push({ key: 'tooBig', count: tooBig, tone: 'hard' })
    if (sectionFacts.value.some((facts) => facts.noLab))
      list.push({ key: 'noLabRoom', tone: 'hard' })
    if (
      draft.lab_consumed_hours !== '' &&
      !draft.sections.some((section) => section.section_type === 'lab')
    ) {
      list.push({ key: 'labHoursWithoutLab', tone: 'info' })
    }
    const shared = draft.sections.filter((section) => section.instructor_ids.length > 1).length
    if (shared) list.push({ key: 'sharedTeaching', count: shared, tone: 'info' })
    if (
      programmeYears.value > 0 &&
      draft.min_student_year_level !== '' &&
      Number(draft.min_student_year_level) > programmeYears.value
    ) {
      list.push({ key: 'yearOffProgramme', count: programmeYears.value, tone: 'hard' })
    }
    return list
  })

  /* ---- Closing and saving -------------------------------------------------------- */

  function requestClose() {
    if (saving.value) return
    if (dirty.value && !readOnly.value) {
      confirmingDiscard.value = true
      return
    }
    open.value = false
  }

  function discard() {
    confirmingDiscard.value = false
    open.value = false
  }

  function keepEditing() {
    confirmingDiscard.value = false
  }

  async function save() {
    if (readOnly.value || saving.value) return
    attempted.value = true
    if (!valid.value) return
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    serverFields.value = {}
    try {
      const { removedDraftSessions } = await store.saveCourse(
        mode.value === 'edit' ? view.value.id : null,
        draft,
      )
      toast.success(
        t(`pages.coursesManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      if (removedDraftSessions > 0) {
        toast.info(
          t('pages.coursesManagement.toasts.draftLecturesRemoved', { count: removedDraftSessions }),
        )
      }
      // Teachers' planned hours change with their sections.
      if (instructorsStore.initialized) instructorsStore.refresh()
      open.value = false
    } catch (error) {
      const protection = protectionFrom(error)
      serverError.value = protection
        ? t(`${KEY}.errors.protected`, {
            section: protection.sectionName,
            published: protection.published,
            graded: protection.graded,
          })
        : t(courseErrorKey(error))
      serverFields.value = courseFieldErrors(error)
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    view,
    draft,
    readOnly,
    departmentOptions,
    programmeYears,
    teacherPicker,
    teacherChoices,
    prerequisiteQuery,
    prerequisiteChoices,
    sectionFacts,
    weeklySessions,
    draftLecturesLost,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    maxSections: MAX_SECTIONS,
    openCreate,
    openCourse,
    setField,
    addSection,
    removeSection,
    setSectionField,
    toggleTeacher,
    teacherLocked,
    openTeacherPicker,
    setTeacherQuery,
    setPrerequisiteQuery,
    togglePrerequisite,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}

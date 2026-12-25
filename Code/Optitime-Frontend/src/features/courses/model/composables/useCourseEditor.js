import { compareCodes } from '@/lib/formats'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  CATEGORIES,
  CODE_PATTERN,
  MAX_CREDIT_HOURS,
  MAX_DESCRIPTION,
  MAX_HOURS,
  MAX_LEVEL,
  MAX_MEETING_MINUTES,
  MAX_MEETINGS,
  MAX_SECTION_CAPACITY,
  MAX_SECTIONS,
  MAX_YEAR_LEVEL,
  MIN_MEETING_MINUTES,
  heldSections,
  meetingsFor,
  sectionTypesFor,
} from '@/features/courses/lib/courseRules'
import {
  MAX_GROUPS,
  MAX_PER_GROUP,
  ROW_FIELD,
  closesLoop,
  copyGroups,
  describeGroups,
  flatIds,
  requiredByOf,
  requirementEdges,
  sentenceOf,
} from '@/features/courses/lib/requirements'
import {
  DIRECTIONS,
  MAX_EQUIVALENCIES,
  MAX_NOTES,
  copyEquivalencies,
  describeEquivalencies,
  equivalentIds,
} from '@/features/courses/lib/equivalencies'
import { coursesService } from '@/features/courses/api/courses.service'
import { stripOf } from '@/features/exams/lib/assessmentComponents'
import {
  courseErrorKey,
  courseFieldErrors,
  loopCourses,
  protectionFrom,
} from '@/features/courses/lib/courseErrors'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'

const KEY = 'pages.coursesManagement.editor'

/** The fields that hold a number, the course's and each section's. */
const NUMBERS =
  /^(credit_hours|required_hours|room_consumed_hours|lab_consumed_hours|level|min_student_year_level|max_student_year_level)$|\.(capacity|meetings_per_week|meeting_minutes)$/

/** The letters a minimum grade may name; read once, then kept. */
let lettersCache = null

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
export function useCourseEditor({ courses, faculties, departmentIndex, teacherIndex, canUpdate }) {
  const store = useCoursesStore()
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
    credit_hours: 3,
    category: 'theoretical',
    level: '',
    description_ar: '',
    description_en: '',
    grading_mode: 'letter',
    is_repeatable: false,
    min_student_year_level: '',
    max_student_year_level: '',
    prerequisite_groups: [],
    corequisite_groups: [],
    equivalencies: [],
    sections: [],
  })
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const confirmingDiscard = ref(false)
  // The course list open under one requirement: its kind, and which group
  // ('new' starts one).
  const requirementPicker = reactive({ kind: '', group: -1, query: '' })
  // The course list open under the equivalencies.
  const equivalencyPicker = reactive({ open: false, query: '' })
  const letters = ref(lettersCache || [])
  const teacherPicker = reactive({ key: '', query: '' })
  // A cancelled section is kept for its history: not edited here, and sent
  // back as it is, since a section left out of a save is deleted.
  let cancelledSections = []

  const readOnly = computed(() => mode.value === 'view')

  /** The kinds of section the category allows. */
  const sectionTypes = computed(() => sectionTypesFor(draft.category))

  /**
   * The course's usual grade components, shown as a strip. Read when a saved
   * course is opened; a new course has the standard four until it is saved.
   */
  const template = reactive({ loading: false, failed: false, hasOwn: false, strip: [] })

  async function loadTemplate(courseId) {
    Object.assign(template, { loading: true, failed: false, hasOwn: false, strip: [] })
    try {
      const data = await coursesService.getAssessmentTemplate(courseId)
      template.hasOwn = Boolean(data?.has_template)
      template.strip = stripOf(data?.components ?? [])
    } catch {
      template.failed = true
    } finally {
      template.loading = false
    }
  }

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
    closeRequirementPicker()
    equivalencyPicker.open = false
    equivalencyPicker.query = ''
    loadLetters()
    teacherPicker.key = ''
    teacherPicker.query = ''
    open.value = true
  }

  function openCreate() {
    cancelledSections = []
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
        credit_hours: 3,
        category: 'theoretical',
        level: '',
        description_ar: '',
        description_en: '',
        grading_mode: 'letter',
        is_repeatable: false,
        min_student_year_level: '',
        max_student_year_level: '',
        prerequisite_groups: [],
        corequisite_groups: [],
        equivalencies: [],
        sections: [sectionDraft('room', 1)],
      },
      'create',
      null,
    )
  }

  function openCourse(target) {
    const row = target.row
    cancelledSections = (row.sections || []).filter((section) => section.cancelled)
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
        credit_hours: blank(row.credit_hours),
        category: row.category || 'theoretical',
        level: blank(row.level),
        description_ar: row.description_ar || '',
        description_en: row.description_en || '',
        grading_mode: row.grading_mode || 'letter',
        is_repeatable: Boolean(row.is_repeatable),
        min_student_year_level: blank(row.min_student_year_level),
        max_student_year_level: blank(row.max_student_year_level),
        prerequisite_groups: copyGroups(row.prerequisite_groups),
        corequisite_groups: copyGroups(row.corequisite_groups),
        equivalencies: copyEquivalencies(row.equivalencies),
        sections: heldSections(row).map((section) => ({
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
    loadTemplate(row.id)
  }

  /* ---- What the saved course already holds --------------------------------------- */

  /** Saved section id → its lectures, and each teacher's lectures in it. */
  const savedUsage = computed(() => {
    const index = new Map()
    for (const section of view.value ? heldSections(view.value.row) : []) {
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
        'credit_hours',
        'level',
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

  /** A kind of section the category does not take is refused, not quietly changed. */
  function addSection(type) {
    if (readOnly.value || draft.sections.length >= MAX_SECTIONS) return
    if (!sectionTypes.value.includes(type)) return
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
    if (field === 'section_type' && !sectionTypes.value.includes(value)) return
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

  /* ---- Requirements ---------------------------------------------------------------- */

  async function loadLetters() {
    if (lettersCache) return
    try {
      lettersCache = await coursesService.getRequirementLetters()
      letters.value = lettersCache
    } catch {
      // Without the letters a minimum grade just cannot be chosen.
    }
  }

  function groupsOf(kind) {
    return draft[ROW_FIELD[kind]]
  }

  function openRequirementPicker(kind, group) {
    if (readOnly.value || !ROW_FIELD[kind]) return
    if (group === 'new' && groupsOf(kind).length >= MAX_GROUPS) return
    const same = requirementPicker.kind === kind && requirementPicker.group === group
    requirementPicker.kind = same ? '' : kind
    requirementPicker.group = same ? -1 : group
    requirementPicker.query = ''
  }

  function closeRequirementPicker() {
    requirementPicker.kind = ''
    requirementPicker.group = -1
    requirementPicker.query = ''
  }

  function setRequirementQuery(value) {
    requirementPicker.query = String(value ?? '')
  }

  function touchedRequirements() {
    clearServerField('requirements')
  }

  /** A course of the open picker chosen, or taken back out of its group. */
  function toggleRequirement(courseId) {
    if (readOnly.value) return
    const { kind, group } = requirementPicker
    if (!ROW_FIELD[kind]) return
    const groups = groupsOf(kind)
    if (group !== 'new' && groups[group]) {
      const at = groups[group].findIndex((item) => item.course_id === courseId)
      if (at >= 0) {
        removeRequirement(kind, group, at)
        return
      }
    }
    const choice = requirementChoices.value.find((item) => item.id === courseId)
    if (!choice || choice.blocked) return
    const item = { course_id: courseId, min_grade: null }
    if (group === 'new' || !groups[group]) {
      if (groups.length >= MAX_GROUPS) return
      groups.push([item])
      // Further choices become the new requirement's alternatives.
      requirementPicker.group = groups.length - 1
    } else {
      if (groups[group].length >= MAX_PER_GROUP) return
      groups[group].push(item)
    }
    touchedRequirements()
  }

  function removeRequirement(kind, group, index) {
    if (readOnly.value || !ROW_FIELD[kind]) return
    const groups = groupsOf(kind)
    if (!groups[group]) return
    groups[group].splice(index, 1)
    if (!groups[group].length) removeGroup(kind, group)
    touchedRequirements()
  }

  function removeGroup(kind, group) {
    if (readOnly.value || !ROW_FIELD[kind]) return
    const groups = groupsOf(kind)
    if (!groups[group]) return
    groups.splice(group, 1)
    // The picker follows its group, or closes with it.
    if (requirementPicker.kind === kind && typeof requirementPicker.group === 'number') {
      if (requirementPicker.group === group) closeRequirementPicker()
      else if (requirementPicker.group > group) requirementPicker.group -= 1
    }
    touchedRequirements()
  }

  function setMinGrade(group, index, letter) {
    if (readOnly.value) return
    const item = draft.prerequisite_groups[group]?.[index]
    if (!item) return
    item.min_grade = letter && letters.value.includes(letter) ? letter : null
    touchedRequirements()
  }

  /* ---- Choices ------------------------------------------------------------------- */

  const departmentOptions = computed(() => {
    const list = faculties.value || []
    const within = draft.faculty_id ? list.filter((item) => item.id === draft.faculty_id) : list
    return within.flatMap((faculty) =>
      (faculty.departments || []).map((department) => ({
        id: department.id,
        entity: department,
        faculty,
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
    return [...teacherIndex.value.values()]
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

  function nameOf(row) {
    return locale.value === 'ar' ? row.name_ar || row.name_en : row.name_en || row.name_ar
  }

  /** Every course by id: its code, its name, and whether it is archived. */
  const requirementIndex = computed(
    () =>
      new Map(
        (courses.value || []).map((row) => [
          row.id,
          {
            id: row.id,
            code: row.code,
            name: nameOf(row),
            archived: row.is_active === false,
            departmentId: row.department_id || '',
          },
        ]),
      ),
  )

  /** The catalogue as it would be with this draft saved. */
  const requirementGraph = computed(() =>
    requirementEdges(courses.value, {
      id: view.value?.id,
      prerequisites: draft.prerequisite_groups,
      corequisites: draft.corequisite_groups,
    }),
  )

  /**
   * The courses the open picker offers. Those already in the group are ticked;
   * the rest are blocked when they would repeat a requirement, sit on both
   * sides, tie a loop, or are archived.
   */
  const requirementChoices = computed(() => {
    const { kind, group, query } = requirementPicker
    if (!ROW_FIELD[kind]) return []
    const needle = query.trim().toLowerCase()
    const self = view.value?.id
    const groups = groupsOf(kind)
    const inGroup = new Map()
    groups.forEach((items, g) => items.forEach((item) => inGroup.set(item.course_id, g)))
    const otherKind = new Set(
      flatIds(groupsOf(kind === 'prerequisites' ? 'corequisites' : 'prerequisites')),
    )
    const type = kind === 'prerequisites' ? 'prerequisite' : 'corequisite'
    const full = group !== 'new' && (groups[group]?.length || 0) >= MAX_PER_GROUP
    const equivalent = new Set(equivalentIds(draft.equivalencies))

    return (courses.value || [])
      .filter((row) => row.id !== self)
      .map((row) => {
        const at = inGroup.has(row.id) ? inGroup.get(row.id) : -1
        const chosen = at >= 0 && at === group
        let reason = ''
        if (!chosen) {
          if (at >= 0) reason = 'inGroup'
          else if (otherKind.has(row.id)) reason = 'otherKind'
          else if (equivalent.has(row.id)) reason = 'equivalent'
          else if (row.is_active === false) reason = 'archived'
          else if (closesLoop(requirementGraph.value, self, row.id, type)) reason = 'loop'
          else if (full) reason = 'full'
        }
        return {
          id: row.id,
          code: row.code,
          name: nameOf(row),
          chosen,
          reason,
          groupNumber: at + 1,
          blocked: reason !== '',
          // The course's own department first, as the teacher list does.
          sameDepartment: Boolean(draft.department_id) && row.department_id === draft.department_id,
        }
      })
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
          Number(a.blocked) - Number(b.blocked) ||
          Number(b.sameDepartment) - Number(a.sameDepartment) ||
          compareCodes(a.code, b.code),
      )
  })

  /** Both kinds as the builder shows them: each course with its code and name. */
  const requirementView = computed(() => ({
    prerequisites: describeGroups(draft.prerequisite_groups, requirementIndex.value),
    corequisites: describeGroups(draft.corequisite_groups, requirementIndex.value),
  }))

  /** The requirements in words: "CS101 with C or better and (CS102 or CS103)". */
  const requirementSummary = computed(() => {
    const word = (key, params) => t(`${KEY}.requirements.words.${key}`, params || {})
    return {
      before: sentenceOf(requirementView.value.prerequisites, word),
      with: sentenceOf(requirementView.value.corequisites, word),
    }
  })

  /** The courses that already require this one, and how. */
  const requiredBy = computed(() =>
    requiredByOf(courses.value, view.value?.id, requirementIndex.value),
  )

  /* ---- Equivalencies ----------------------------------------------------------------- */

  const equivalencyView = computed(() =>
    describeEquivalencies(draft.equivalencies, requirementIndex.value),
  )

  function openEquivalencyPicker() {
    if (readOnly.value || draft.equivalencies.length >= MAX_EQUIVALENCIES) return
    equivalencyPicker.open = !equivalencyPicker.open
    equivalencyPicker.query = ''
  }

  function closeEquivalencyPicker() {
    equivalencyPicker.open = false
    equivalencyPicker.query = ''
  }

  function setEquivalencyQuery(value) {
    equivalencyPicker.query = String(value ?? '')
  }

  function touchedEquivalencies() {
    clearServerField('equivalencies')
  }

  /** A course chosen as equivalent (both ways to begin with), or taken out. */
  function toggleEquivalency(courseId) {
    if (readOnly.value) return
    const at = draft.equivalencies.findIndex((item) => item.course_id === courseId)
    if (at >= 0) {
      draft.equivalencies.splice(at, 1)
    } else {
      const choice = equivalencyChoices.value.find((item) => item.id === courseId)
      if (!choice || choice.blocked || draft.equivalencies.length >= MAX_EQUIVALENCIES) return
      draft.equivalencies.push({ course_id: courseId, direction: 'both', notes: '' })
    }
    touchedEquivalencies()
  }

  function removeEquivalency(index) {
    if (readOnly.value) return
    draft.equivalencies.splice(index, 1)
    touchedEquivalencies()
  }

  function setEquivalencyDirection(index, value) {
    if (readOnly.value || !draft.equivalencies[index] || !DIRECTIONS.includes(value)) return
    draft.equivalencies[index].direction = value
    touchedEquivalencies()
  }

  function setEquivalencyNotes(index, value) {
    if (readOnly.value || !draft.equivalencies[index]) return
    draft.equivalencies[index].notes = String(value ?? '').slice(0, MAX_NOTES)
    touchedEquivalencies()
  }

  /**
   * The courses the equivalency list offers. Archived ones are welcome (an
   * old course is the usual equivalent of a new one); a course required by
   * this one, or requiring it, is not.
   */
  const equivalencyChoices = computed(() => {
    if (!equivalencyPicker.open) return []
    const needle = equivalencyPicker.query.trim().toLowerCase()
    const self = view.value?.id
    const chosen = new Set(equivalentIds(draft.equivalencies))
    const required = new Set([
      ...flatIds(draft.prerequisite_groups),
      ...flatIds(draft.corequisite_groups),
    ])
    const requiring = new Set(requiredBy.value.map((item) => item.id))
    const full = draft.equivalencies.length >= MAX_EQUIVALENCIES
    return (courses.value || [])
      .filter((row) => row.id !== self)
      .map((row) => {
        const on = chosen.has(row.id)
        let reason = ''
        if (!on) {
          if (required.has(row.id)) reason = 'required'
          else if (requiring.has(row.id)) reason = 'requiring'
          else if (full) reason = 'full'
        }
        return {
          id: row.id,
          code: row.code,
          name: nameOf(row),
          chosen: on,
          reason,
          archived: row.is_active === false,
          blocked: reason !== '',
          sameDepartment: Boolean(draft.department_id) && row.department_id === draft.department_id,
        }
      })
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
          Number(a.blocked) - Number(b.blocked) ||
          Number(b.sameDepartment) - Number(a.sameDepartment) ||
          compareCodes(a.code, b.code),
      )
  })

  /** The rooms the course's college may use: its own and the shared ones. */
  const place = computed(() => departmentIndex.value.get(draft.department_id) ?? null)

  /** Each section with what the generator will make of it. */
  const sectionFacts = computed(() =>
    draft.sections.map((section) => {
      const stated = Number(section.meetings_per_week) || 0
      const units = meetingsFor(section)
      const known = Boolean(place.value)
      const limit = known ? place.value.seats[section.section_type] : 0
      const capacity = Number(section.capacity) || 0
      const teachers = section.instructor_ids
        .map((id) => teacherIndex.value.get(id))
        .filter(Boolean)
      return {
        key: section.key,
        units,
        statedPlan: stated > 0 || Number(section.meeting_minutes) > 0,
        meetingMinutes: Number(section.meeting_minutes) || 0,
        weeklySessions: section.instructor_ids.length ? units : 0,
        roomLimit: known ? limit : null,
        tooBig: known && limit > 0 && capacity > limit,
        noLab: known && section.section_type === 'lab' && !place.value.labs,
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

    // Required: an empty box is not a course that earns nothing.
    if (draft.credit_hours === '' || !inRange(draft.credit_hours, 0, MAX_CREDIT_HOURS)) {
      found.credit_hours = t(`${KEY}.errors.creditRange`, { max: MAX_CREDIT_HOURS })
    }
    if (draft.level !== '' && !inRange(draft.level, 1, MAX_LEVEL)) {
      found.level = t(`${KEY}.errors.levelRange`, { max: MAX_LEVEL })
    }
    if (!CATEGORIES.includes(draft.category)) found.category = t(`${KEY}.errors.categoryRequired`)
    else if (draft.sections.some((section) => !sectionTypes.value.includes(section.section_type))) {
      found.category = t(`${KEY}.errors.categorySections`)
    }
    for (const field of ['description_ar', 'description_en']) {
      if (String(draft[field] || '').length > MAX_DESCRIPTION)
        found[field] = t(`${KEY}.errors.descriptionLong`)
    }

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

  /**
   * What is wrong is said once a save was tried; a number out of its range is
   * said as soon as it is typed.
   */
  const visibleErrors = computed(() => {
    const client = attempted.value
      ? errors.value
      : Object.fromEntries(Object.entries(errors.value).filter(([field]) => NUMBERS.test(field)))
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
        { ...draft, sections: [...draft.sections, ...cancelledSections] },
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
      store.refresh()
      open.value = false
    } catch (error) {
      const protection = protectionFrom(error)
      serverError.value = protection
        ? t(`${KEY}.errors.protected`, {
            section: protection.sectionName,
            published: protection.published,
            graded: protection.graded,
          })
        : t(courseErrorKey(error), {
            courses: loopCourses(error).join(locale.value === 'ar' ? '، ' : ', '),
          })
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
    sectionTypes,
    template,
    loadTemplate,
    departmentOptions,
    programmeYears,
    teacherPicker,
    teacherChoices,
    requirementPicker,
    requirementChoices,
    requirementView,
    requirementSummary,
    requiredBy,
    equivalencyPicker,
    equivalencyView,
    equivalencyChoices,
    maxEquivalencies: MAX_EQUIVALENCIES,
    maxNotes: MAX_NOTES,
    letters,
    maxGroups: MAX_GROUPS,
    maxPerGroup: MAX_PER_GROUP,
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
    openRequirementPicker,
    closeRequirementPicker,
    setRequirementQuery,
    toggleRequirement,
    removeRequirement,
    removeGroup,
    setMinGrade,
    openEquivalencyPicker,
    closeEquivalencyPicker,
    setEquivalencyQuery,
    toggleEquivalency,
    removeEquivalency,
    setEquivalencyDirection,
    setEquivalencyNotes,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}

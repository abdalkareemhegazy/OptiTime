import { computed, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { instructorsService } from '@/features/instructors/api/instructors.service'
import { teachingProfileService } from '@/features/instructors/api/teachingProfile.service'
import {
  degreeProblems,
  degreesPayload,
  FIRST_YEAR,
} from '@/features/instructors/lib/teacherDegrees'
import { accountRefusals, teacherErrorKey } from '@/features/instructors/lib/teacherErrors'
import {
  courseProblems,
  courseRows,
  coursesPayload,
  coursesSnapshot,
  newCourseRow,
  nextSlot,
  profileDraft,
  profileErrorKey,
  profilePayload,
  profileProblems,
  rankHours,
  serverProblems,
  startingParts,
} from '@/features/instructors/lib/teachingProfile'
import { useTeacherDegrees } from '@/features/instructors/model/composables/useTeacherDegrees'
import { useTeachersStore } from '@/features/instructors/model/stores/teachers.store'
import { peopleService } from '@/features/people/api/people.service'
import {
  personDraft,
  personPayload,
  personProblems,
  personRefusals,
} from '@/features/people/lib/personDetails'
import { codeText } from '@/lib/names'

const PAGE = 'pages.teachers'
const KEY = `${PAGE}.file.errors`
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/
const ACCOUNT = ['full_name', 'email', 'employee_number', 'password', 'department_id', 'is_active']
const OFFICE = ['office_location', 'office_hours', 'office_slots']
/** A new teacher's week until a rank says another. */
const USUAL = { min_hours: 0, max_hours: 20 }

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? '' : number
}

/**
 * A teacher being made or changed, as AppFilePanel reads it: their account,
 * which the administrator keeps, and their teaching (rank, specialization,
 * hours, the courses they may teach, their office hours), which academic
 * affairs, a dean or a head keeps; their degrees, for whoever the roles screen
 * gives them to. Each part is there for whoever may change it; what changed
 * of each is saved through its own address.
 *
 * @param {{ can: Record<string, import('vue').ComputedRef<boolean>>, onSaved?: (id: string) => void }} options
 */
export function useTeacherEditor({ can, onSaved }) {
  const { t } = useI18n()
  const toast = useToast()
  const store = useTeachersStore()

  const draft = reactive({})
  const rows = ref([])
  /** Their own record, and the one kept: its document is said by its last four. */
  const person = reactive(personDraft())
  const personRecord = shallowRef(null)
  const state = reactive({
    open: false,
    mode: 'create',
    /** The teacher as the register has them; none while a new one is made. */
    saved: null,
    /** Their profile is on its way. */
    reading: false,
    /** Their own record is on its way. */
    personReading: false,
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  /** What the server refused, by field. */
  const refused = shallowRef({})
  const degreeLines = useTeacherDegrees(draft, refused)
  const baseline = ref('')
  const snapshot = () => JSON.stringify({ draft, person, courses: coursesSnapshot(rows.value) })

  /** Which parts there are for this person. */
  const mayAccount = computed(() => (state.mode === 'create' ? can.create.value : can.update.value))
  const parts = computed(() =>
    [
      mayAccount.value && 'account',
      // A person's own record is kept by whoever keeps the accounts.
      can.update.value && 'person',
      can.manage.value && 'teaching',
      can.degrees.value && 'degrees',
      can.manage.value && 'courses',
      can.manage.value && 'office',
    ].filter(Boolean),
  )

  function load(values, profile, saved) {
    Object.assign(
      draft,
      values,
      profileDraft(profile ?? {}),
      profile ? {} : USUAL,
      saved ? {} : { can_proctor: true },
    )
    rows.value = courseRows(profile ?? {})
    Object.assign(person, personDraft())
    personRecord.value = null
    Object.assign(state, {
      open: true,
      mode: saved ? 'edit' : 'create',
      saved,
      tried: false,
      serverError: '',
      confirmingDiscard: false,
    })
    refused.value = {}
    degreeLines.open.value = ''
    baseline.value = snapshot()
  }

  /** A new teacher, in a department when one is given. */
  function openCreate(departmentId = '') {
    load(
      {
        full_name: '',
        email: '',
        employee_number: '',
        password: '',
        department_id: departmentId,
        is_active: true,
        specialization_id: '',
      },
      null,
      null,
    )
  }

  /** A teacher's file; their profile is read for whoever keeps it or their degrees. */
  async function openEdit(view) {
    const { row } = view
    const account = {
      full_name: row.name,
      email: row.email,
      employee_number: row.employee_number ?? '',
      password: '',
      department_id: row.department_id ?? '',
      is_active: row.is_active,
    }
    // What the register already says of their teaching, until their profile comes.
    const known = {
      academic_rank: row.academic_rank,
      highest_degree: row.highest_degree,
      specialization: row.specialization_id ? { id: row.specialization_id } : null,
      is_part_time: row.is_part_time,
      can_proctor: row.can_proctor,
      min_hours: row.min_work_hours_per_week,
      max_hours: row.max_work_hours_per_week,
      office_location: row.office_location,
    }
    load(account, known, row)
    readPerson(row)
    if (!can.manage.value && !can.degrees.value) return
    state.reading = true
    try {
      const profile = await teachingProfileService.show(row.id)
      if (state.saved?.id !== row.id) return
      Object.assign(draft, profileDraft(profile))
      rows.value = courseRows(profile)
      baseline.value = snapshot()
    } catch (error) {
      state.serverError = t(profileErrorKey(error, 'load'))
    } finally {
      state.reading = false
    }
  }

  /** Their own record, for whoever keeps the accounts. */
  async function readPerson(row) {
    if (!can.update.value) return
    state.personReading = true
    try {
      const details = await peopleService.getDetails(row.user_id)
      if (state.saved?.id !== row.id) return
      Object.assign(person, personDraft(details))
      personRecord.value = details
      baseline.value = snapshot()
    } catch (error) {
      state.serverError = t(teacherErrorKey(error, 'load'))
    } finally {
      state.personReading = false
    }
  }

  /* ---- Written ----------------------------------------------------------------------------------- */

  function setPerson(field, value) {
    state.serverError = ''
    person[field] = value
    if (refused.value[`person.${field}`])
      refused.value = { ...refused.value, [`person.${field}`]: undefined }
  }

  const WRITE = {
    employee_number: codeText,
    min_hours: whole,
    max_hours: whole,
  }

  function setField(field, value) {
    state.serverError = ''
    draft[field] = WRITE[field] ? WRITE[field](value) : value
    if (refused.value[field]) refused.value = { ...refused.value, [field]: undefined }
  }

  /** A rank, and the weekly hours it usually carries. */
  function setRank(rank) {
    setField('academic_rank', rank)
    const usual = rankHours(store.options, rank)
    if (usual) Object.assign(draft, { min_hours: usual.min, max_hours: usual.max })
  }

  /* ---- The courses they may teach, and their office hours ------------------------------------------- */

  const listed = computed(
    () => new Set(rows.value.filter((row) => !row.removed).map((row) => row.courseId)),
  )

  function addCourse(course) {
    if (listed.value.has(course.id)) return
    rows.value = [...rows.value, newCourseRow(course, startingParts(course, draft.academic_rank))]
  }
  const rowAt = (courseId, what) =>
    (rows.value = rows.value.map((row) => (row.courseId === courseId ? { ...row, ...what } : row)))
  function toggleComponent(courseId, part) {
    const row = rows.value.find((one) => one.courseId === courseId)
    const parts = row.components.includes(part)
      ? row.components.filter((one) => one !== part)
      : [...row.components, part]
    rowAt(courseId, { components: parts })
  }
  function removeCourse(courseId) {
    const row = rows.value.find((one) => one.courseId === courseId)
    // One added now goes; one listed before waits for the save, with a way back.
    if (row.isNew) rows.value = rows.value.filter((one) => one.courseId !== courseId)
    else rowAt(courseId, { removed: true })
  }

  const days = computed(() => store.options?.days ?? undefined)
  function addSlot() {
    draft.office_hours = [
      ...draft.office_hours,
      nextSlot(draft.office_hours, days.value ?? ['sat', 'sun', 'mon', 'tue', 'wed', 'thu']),
    ]
  }
  function changeSlot(index, what) {
    draft.office_hours = draft.office_hours.map((slot, at) =>
      at === index ? { ...slot, ...what } : slot,
    )
  }
  function removeSlot(index) {
    draft.office_hours = draft.office_hours.filter((_, at) => at !== index)
  }

  /* ---- Checked ------------------------------------------------------------------------------------ */

  const problems = computed(() => {
    const found = {}
    if (!state.open) return found
    if (parts.value.includes('account')) {
      if (!String(draft.full_name).trim()) found.full_name = t(`${KEY}.nameRequired`)
      const email = String(draft.email).trim()
      if (!email) found.email = t(`${KEY}.emailRequired`)
      else if (!EMAIL.test(email)) found.email = t(`${KEY}.emailFormat`)
      if (state.mode === 'create' && !draft.password) found.password = t(`${KEY}.passwordRequired`)
    }
    // A new teacher is made with a specialization and their hours, whoever makes them.
    if (state.mode === 'create' && !draft.specialization_id)
      found.specialization_id = t(`${KEY}.specializationRequired`)
    const profile = profileProblems(draft, { office: can.manage.value, hours: true })
    for (const [field, reason] of Object.entries(profile)) {
      if (field === 'office_hours') found.office_hours = t(`${KEY}.slots`)
      else
        found[field] = t(`pages.teachingProfile.errors.field.${reason}`, {
          min: field === 'max_hours' ? 1 : 0,
          max: 60,
        })
    }
    if (can.degrees.value) {
      for (const [field, reason] of Object.entries(degreeProblems(draft.degrees))) {
        found[field] = t(`pages.teachingProfile.errors.field.${reason}`, {
          min: FIRST_YEAR,
          max: new Date().getFullYear(),
        })
      }
    }
    const courses = courseProblems(rows.value)
    for (const [courseId, reason] of Object.entries(courses))
      found[`courses.${courseId}`] = t(`pages.teachingProfile.errors.course.${reason}`)
    if (parts.value.includes('person')) {
      for (const [field, reason] of Object.entries(
        personProblems(person, { onFile: personRecord.value?.id_document }),
      )) {
        found[`person.${field}`] = reason
      }
    }
    for (const [field, key] of Object.entries(refused.value))
      if (key) found[field] ??= field.startsWith('person.') ? key : t(key)
    return found
  })
  /** What is wrong of their own record, by field, as reasons the record's part says. */
  const personErrors = computed(() =>
    Object.fromEntries(
      Object.entries(errors.value)
        .filter(([field]) => field.startsWith('person.'))
        .map(([field, reason]) => [field.slice(7), reason]),
    ),
  )

  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value).filter(
        ([field]) => state.tried || refused.value[field] || field === 'max_hours',
      ),
    ),
  )
  const dirty = computed(() => state.open && snapshot() !== baseline.value)
  const changed = (before, fields) =>
    fields.some((field) => JSON.stringify(draft[field]) !== JSON.stringify(before[field]))

  /** Which part a field is in. */
  function partOf(field) {
    if (ACCOUNT.includes(field)) return 'account'
    if (field.startsWith('person.')) return 'person'
    if (field.startsWith('courses.')) return 'courses'
    if (field.startsWith('degrees.')) return 'degrees'
    if (OFFICE.includes(field)) return 'office'
    return can.manage.value ? 'teaching' : 'account'
  }

  /* ---- Saved, or let go ---------------------------------------------------------------------------- */

  function requestClose() {
    if (state.saving) return
    if (dirty.value) state.confirmingDiscard = true
    else state.open = false
  }

  function discard() {
    state.confirmingDiscard = false
    state.open = false
  }

  function accountBody({ hours }) {
    const body = {
      full_name: String(draft.full_name).trim(),
      email: String(draft.email).trim().toLowerCase(),
      department_id: draft.department_id || null,
      is_active: Boolean(draft.is_active),
    }
    // Left blank, the server issues the next number, or keeps the one it has.
    if (draft.employee_number) body.employee_number = draft.employee_number
    if (draft.password) body.password = draft.password
    if (hours) {
      Object.assign(body, {
        specialization_id: draft.specialization_id,
        min_work_hours_per_week: Number(draft.min_hours),
        max_work_hours_per_week: Number(draft.max_hours),
      })
    }
    return body
  }

  async function save() {
    if (state.saving) return
    state.tried = true
    if (Object.keys(problems.value).length) {
      degreeLines.showWrong(Object.keys(problems.value))
      return
    }
    if (state.saved && !dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    state.serverError = ''
    const before = JSON.parse(baseline.value)
    const coursesBefore = before.courses
    let id = state.saved?.id
    try {
      if (!id) {
        const made = await instructorsService.createInstructor(accountBody({ hours: true }))
        id = made.id
        // Made: whatever fails after this is changed on it, not made twice.
        state.saved = made
        state.mode = 'edit'
      } else if (
        parts.value.includes('account') &&
        changed(before.draft, [...ACCOUNT, 'specialization_id', 'min_hours', 'max_hours'])
      ) {
        await instructorsService.updateInstructor(id, accountBody({ hours: !can.manage.value }))
      }
      if (can.manage.value) {
        if (
          JSON.stringify(profilePayload(draft)) !== JSON.stringify(profilePayload(before.draft))
        ) {
          await teachingProfileService.update(id, profilePayload(draft))
        }
        if (coursesSnapshot(rows.value) !== coursesBefore)
          await teachingProfileService.courses(id, coursesPayload(rows.value))
      }
      const degrees = degreesPayload(draft.degrees)
      if (
        can.degrees.value &&
        JSON.stringify(degrees) !== JSON.stringify(degreesPayload(before.draft.degrees))
      ) {
        await teachingProfileService.degrees(id, degrees)
      }
      if (
        parts.value.includes('person') &&
        JSON.stringify(person) !== JSON.stringify(before.person)
      ) {
        personRecord.value = await peopleService.saveDetails(
          state.saved.user_id,
          personPayload(person, personRecord.value),
        )
      }
      toast.success(
        t(`${PAGE}.toasts.${before.draft.full_name ? 'saved' : 'created'}`, {
          name: String(draft.full_name).trim(),
        }),
      )
      state.open = false
      store.refresh()
      onSaved?.(id)
    } catch (error) {
      const account = accountRefusals(error)
      const profile = serverProblems(error, { courses: coursesPayload(rows.value) })
      const own = personRefusals(error)
      refused.value = {
        ...account,
        ...Object.fromEntries(
          Object.entries(own).map(([field, reason]) => [`person.${field}`, reason]),
        ),
        ...Object.fromEntries(
          Object.entries(profile.fields).map(([field, reason]) => [
            field,
            `pages.teachingProfile.errors.field.${reason}`,
          ]),
        ),
        ...Object.fromEntries(
          Object.entries(profile.courses).map(([courseId, reason]) => [
            `courses.${courseId}`,
            `pages.teachingProfile.errors.course.${reason}`,
          ]),
        ),
      }
      degreeLines.showWrong(Object.keys(refused.value))
      state.serverError = Object.keys(own).length
        ? t('pages.people.errors.saveRecord')
        : Object.keys(account).length
          ? t(teacherErrorKey(error))
          : t(profileErrorKey(error))
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...Object.fromEntries(
      [
        'open',
        'mode',
        'saved',
        'reading',
        'personReading',
        'saving',
        'serverError',
        'confirmingDiscard',
      ].map((key) => [key, computed(() => state[key])]),
    ),
    draft,
    rows,
    person,
    personErrors,
    personOnFile: computed(() => personRecord.value?.id_document ?? null),
    degreeLines,
    setPerson,
    parts,
    listed,
    days,
    errors,
    dirty,
    partOf,
    openCreate,
    openEdit,
    setField,
    setRank,
    addCourse,
    toggleComponent,
    removeCourse,
    restoreCourse: (courseId) => rowAt(courseId, { removed: false }),
    addSlot,
    changeSlot,
    removeSlot,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

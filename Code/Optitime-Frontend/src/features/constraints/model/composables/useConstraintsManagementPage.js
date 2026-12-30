import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  canonicalSoftKey,
  countEnabled,
  rulesOnDefault,
} from '@/features/constraints/lib/constraintCatalogue'
import {
  constraintsErrorKey,
  constraintsFieldErrors,
} from '@/features/constraints/lib/constraintErrors'
import {
  breakIssues,
  nextBreakKey,
  settingsIssues,
  weekCapacity,
  weekShape,
} from '@/features/constraints/lib/scheduleGrid'
import { useDayShape } from '@/features/constraints/model/composables/useDayShape'
import { useScopedRules } from '@/features/constraints/model/composables/useScopedRules'
import {
  defaultSettings,
  useConstraintsStore,
} from '@/features/constraints/model/stores/constraints.store'
import { teachingHours } from '@/features/courses/lib/courseRules'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.constraintsManagement'

function clone(value) {
  return JSON.parse(JSON.stringify(value))
}

export function useConstraintsManagementPage() {
  const store = useConstraintsStore()
  const coursesStore = useCoursesStore()
  const roomsStore = useRoomsStore()
  const organizationStore = useOrganizationStore()
  const instructorsStore = useInstructorsStore()
  const authStore = useAuthStore()
  const { t } = useI18n()
  const toast = useToast()

  const { settings, initialized, loading, loadError, saving } = storeToRefs(store)

  const can = {
    view: computed(() => authStore.hasPermission('schedule_settings.view')),
    update: computed(() => authStore.hasPermission('schedule_settings.update')),
    // The week's capacity is only worth showing when the rooms and the courses
    // can be read; without them the page says nothing rather than guessing.
    seeRooms: computed(() => authStore.hasPermission('rooms.view')),
    seeCourses: computed(() => authStore.hasPermission('courses.view')),
    seeOrganization: computed(() => authStore.hasPermission('faculties.view')),
    seeInstructors: computed(() => authStore.hasPermission('instructors.view')),
  }

  store.ensureInitialized()
  if (can.seeRooms.value) roomsStore.ensureInitialized()
  if (can.seeCourses.value) coursesStore.ensureInitialized()

  // Rules that belong to one teacher, room, course, department or college.
  // Their own list on the server, saved together with the settings so the
  // coordinator sees one "save" rather than two.
  // When each day is open, and for what. Saved with the settings, because a
  // day's shape and the day's own hours are one thought.
  const dayShape = useDayShape()
  const scoped = useScopedRules()
  if (can.view.value) {
    dayShape.load()
    scoped.load()
    // The lists a rule picks what it is about from. Each is asked for only
    // when this role may read it, so a coordinator without the users screen
    // simply cannot write a rule about one teacher.
    if (can.seeOrganization.value) organizationStore.ensureInitialized()
    if (can.seeInstructors.value) instructorsStore.ensureInitialized()
  }

  /** The copy being edited; the saved one stays untouched until it is saved. */
  const draft = ref(settings.value ? clone(settings.value) : null)
  const serverFields = ref({})
  const serverBreaks = ref({})
  const serverError = ref('')

  watch(settings, (next) => {
    if (next) draft.value = clone(next)
  })

  const settingsDirty = computed(
    () =>
      Boolean(draft.value && settings.value) &&
      JSON.stringify(draft.value) !== JSON.stringify(settings.value),
  )

  const dirty = computed(() => settingsDirty.value || scoped.dirty.value || dayShape.dirty.value)

  const issues = computed(() => (draft.value ? settingsIssues(draft.value) : { breaks: {} }))
  const breakProblems = computed(() => (draft.value ? breakIssues(draft.value) : {}))
  const valid = computed(
    () => Object.keys(issues.value).filter((field) => field !== 'breaks').length === 0,
  )

  const shape = computed(() =>
    draft.value
      ? weekShape(draft.value)
      : {
          slots: [],
          stretches: [],
          days: [],
          dayCount: 0,
          startsPerDay: 0,
          blockedStarts: 0,
          openMinutesPerDay: 0,
          teachingMinutes: 0,
          teachingHoursPerDay: 0,
          teachingHoursPerWeek: 0,
          longestLectureMinutes: 0,
          lecturesPerInstructorPerWeek: 0,
        },
  )

  const roomsInService = computed(
    () => roomsStore.rooms.filter((room) => (room.status || 'available') === 'available').length,
  )

  /** Teaching hours the courses offered this semester add up to in one week. */
  const neededHours = computed(() => {
    const offered = new Set(
      coursesStore.semesterOfferings
        .filter((item) => item.is_active && item.semester_id === coursesStore.currentSemesterId)
        .map((item) => item.course_id),
    )
    return coursesStore.courses
      .filter((course) => offered.has(course.id))
      .reduce((sum, course) => sum + teachingHours(course), 0)
  })

  const capacity = computed(() =>
    weekCapacity(shape.value, {
      rooms: roomsInService.value,
      neededHours: neededHours.value,
    }),
  )

  const capacityKnown = computed(
    () =>
      can.seeRooms.value &&
      can.seeCourses.value &&
      roomsStore.initialized &&
      coursesStore.initialized,
  )

  const counts = computed(() => ({
    hard: draft.value ? countEnabled(draft.value.hard_constraints) : 0,
    soft: draft.value ? countEnabled(draft.value.soft_constraints) : 0,
    onDefault: draft.value ? rulesOnDefault(draft.value).length : 0,
  }))

  /* ---- Editing ------------------------------------------------------------------ */

  function clearServerField(field) {
    if (serverFields.value[field]) {
      const next = { ...serverFields.value }
      delete next[field]
      serverFields.value = next
    }
    serverError.value = ''
  }

  function setField(field, value) {
    if (!draft.value || !can.update.value) return
    const numeric = [
      'step_minutes',
      'gap_minutes',
      'max_daily_lectures',
      'capacity_threshold',
      'quality_minimum',
    ]
    if (numeric.includes(field)) {
      const parsed = Number.parseInt(value, 10)
      draft.value[field] = Number.isNaN(parsed) ? '' : parsed
    } else {
      draft.value[field] = value
    }
    clearServerField(field)
  }

  function toggleHard(key) {
    if (!draft.value || !can.update.value) return
    const rule = draft.value.hard_constraints.find((item) => item.key === key)
    if (rule) rule.enabled = !rule.enabled
  }

  function toggleSoft(key) {
    if (!draft.value || !can.update.value) return
    const rule = draft.value.soft_constraints.find((item) => item.key === canonicalSoftKey(key))
    if (rule) rule.enabled = !rule.enabled
  }

  function setWeight(key, value) {
    if (!draft.value || !can.update.value) return
    const rule = draft.value.soft_constraints.find((item) => item.key === canonicalSoftKey(key))
    if (!rule) return
    const parsed = Number(value)
    rule.weight = Number.isFinite(parsed) ? Math.max(0, parsed) : rule.weight
  }

  function toggleDay(value) {
    if (!draft.value || !can.update.value) return
    const day = draft.value.study_days.find((item) => item.value === value)
    if (day) day.enabled = !day.enabled
    clearServerField('study_days')
  }

  function setBreak(key, field, value) {
    if (!draft.value || !can.update.value) return
    const item = draft.value.break_times.find((row) => row.key === key)
    if (!item) return
    item[field] = field === 'enabled' ? Boolean(value) : value
    serverBreaks.value = {}
  }

  function addBreak() {
    if (!draft.value || !can.update.value) return
    draft.value.break_times.push({
      key: nextBreakKey(draft.value),
      start: '12:00',
      end: '12:30',
      enabled: true,
    })
  }

  function removeBreak(key) {
    if (!draft.value || !can.update.value) return
    draft.value.break_times = draft.value.break_times.filter((item) => item.key !== key)
    serverBreaks.value = {}
  }

  function resetToSaved() {
    if (settings.value) draft.value = clone(settings.value)
    // The scoped rules and the day shapes are part of the same unsaved
    // change, so they go back with everything else rather than being left.
    scoped.reset()
    dayShape.reset()
    serverFields.value = {}
    serverBreaks.value = {}
    serverError.value = ''
  }

  /** Fills the draft with the built-in defaults; nothing is saved until Save. */
  function restoreDefaults() {
    if (!can.update.value) return
    draft.value = clone(defaultSettings())
  }

  async function save() {
    if (!draft.value || !can.update.value || saving.value || !dirty.value) return false
    if (
      !valid.value ||
      Object.keys(breakProblems.value).length ||
      !scoped.valid.value ||
      !dayShape.valid.value
    ) {
      toast.error(t(`${KEY}.errors.fixFirst`))
      return false
    }

    serverError.value = ''
    serverFields.value = {}
    serverBreaks.value = {}
    try {
      if (settingsDirty.value) await store.save(draft.value)
      // After the settings: a stretch has to sit inside the day's hours, and
      // those hours may have been widened a moment ago.
      if (!(await dayShape.save())) {
        serverError.value = t(`${KEY}.shape.saveFailed`)
        toast.error(serverError.value)
        return false
      }
      // Saved after the settings: a rule may lean on a day or an hour that the
      // settings have only just been given.
      if (!(await scoped.save())) {
        serverError.value = t(`${KEY}.scoped.saveFailed`)
        toast.error(serverError.value)
        return false
      }
      toast.success(t(`${KEY}.toasts.saved`))
      return true
    } catch (error) {
      const placed = constraintsFieldErrors(error)
      serverFields.value = Object.fromEntries(
        Object.entries(placed.fields).map(([field, key]) => [field, t(key)]),
      )
      serverBreaks.value = Object.fromEntries(
        Object.entries(placed.breaks).map(([index, key]) => [index, t(key)]),
      )
      serverError.value = t(constraintsErrorKey(error))
      toast.error(serverError.value)
      return false
    }
  }

  return {
    draft,
    initialized,
    loading,
    loadError,
    saving,
    refresh: store.refresh,
    dirty,
    valid,
    issues,
    breakProblems,
    serverFields,
    serverBreaks,
    scoped,
    dayShape,
    serverError,
    shape,
    capacity,
    capacityKnown,
    roomsInService,
    neededHours,
    counts,
    can,
    setField,
    toggleHard,
    toggleSoft,
    setWeight,
    toggleDay,
    setBreak,
    addBreak,
    removeBreak,
    resetToSaved,
    restoreDefaults,
    save,
  }
}

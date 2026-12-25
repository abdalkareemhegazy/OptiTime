import { storeToRefs } from 'pinia'
import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  FACET_KEYS,
  LAYOUT,
  SORTS,
  START,
  STATES,
  choicesOf,
  chosen,
  grouped,
} from '@/features/courses/lib/courseRegister'
import {
  REASONS,
  buildDepartmentIndex,
  buildTeacherIndex,
  viewOf,
} from '@/features/courses/lib/courseView'
import { coursesOnLoops } from '@/features/courses/lib/requirements'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { localName } from '@/lib/names'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('course register')

/** The register the page made, for the parts of it. */
export const useRegister = () => inject(REGISTER)

/**
 * The register: every course as it stands for the term, what is asked of it,
 * and the figures of that. Made once by the page, which hands it to its parts.
 */
export function useCourseRegister() {
  const store = useCoursesStore()
  const auth = useAuthStore()
  const { locale } = useI18n()
  const { courses, faculties, teachers, semesterOfferings, currentSemester } = storeToRefs(store)
  store.ensureInitialized()

  const can = {
    create: computed(() => auth.hasPermission('courses.create')),
    update: computed(() => auth.hasPermission('courses.update')),
    delete: computed(() => auth.hasPermission('courses.delete')),
    // A course's usual grade components.
    components: computed(() => auth.hasPermission('assessment_components.update')),
    offerings: computed(() => auth.hasPermission('offerings.view')),
    sections: computed(() => auth.hasPermission('sections.view')),
    places: computed(() => auth.hasPermission('faculties.view')),
  }

  /* ---- Every course, as the register reads it --------------------------------------------- */

  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))
  const teacherIndex = computed(() => buildTeacherIndex(teachers.value))
  const courseIndex = computed(
    () =>
      new Map(
        courses.value.map((row) => [
          row.id,
          {
            id: row.id,
            code: row.code,
            name: localName(row, locale.value),
            archived: row.is_active === false,
            departmentId: row.department_id || '',
          },
        ]),
      ),
  )
  const world = computed(() => ({
    locale: locale.value,
    departments: departmentIndex.value,
    teachers: teacherIndex.value,
    courses: courseIndex.value,
    loops: coursesOnLoops(courses.value),
  }))
  const offerings = computed(
    () => new Map(semesterOfferings.value.map((item) => [item.course_id, item])),
  )

  // A row is read again only when something it was made of is another: offering
  // one course draws one row again, not four hundred.
  let made = new Map()
  let madeIn = null
  const views = computed(() => {
    const before = madeIn === world.value ? made : new Map()
    madeIn = world.value
    made = new Map(
      courses.value.map((row) => {
        const offering = offerings.value.get(row.id)
        const kept = before.get(row.id)
        return [
          row.id,
          kept?.row === row && kept.offering === offering
            ? kept
            : { row, offering, view: viewOf(row, offering, world.value) },
        ]
      }),
    )
    return [...made.values()].map(({ view }) => view)
  })
  const viewIndex = computed(() => new Map(views.value.map((view) => [view.id, view])))

  /* ---- What is asked of it ---------------------------------------------------------------- */

  const narrowing = useNarrowing(START, LAYOUT)
  const { shown, asking, asked, narrowed, clear, toggle } = narrowing
  const sort = computed(() => (SORTS.includes(shown.sort) ? shown.sort : START.sort))
  const visible = computed(() => chosen(views.value, shown, KNOWN.value))
  const groups = computed(() => grouped(visible.value, sort.value))

  /**
   * An address may name what is not there (an old link, a college since
   * removed): those narrowings are left out rather than show nothing.
   */
  const KNOWN = computed(() =>
    [
      ['college', () => faculties.value.some((faculty) => faculty.id === shown.college)],
      ['department', () => departmentIndex.value.has(shown.department)],
      ['state', () => STATES.includes(shown.state)],
      ['reason', () => REASONS.includes(shown.reason)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(KNOWN, (unknown) => unknown.forEach((key) => (shown[key] = '')))

  function pickCollege(id) {
    shown.college = id
    shown.department = ''
  }

  function pick(key, value) {
    narrowing.pick(key, value)
    // A reason is of the courses that need something; another state has none.
    if (key === 'state' && shown.state !== 'blocked') shown.reason = ''
    if (key === 'reason' && shown.reason && shown.state !== 'blocked') shown.state = ''
  }

  /* ---- The course whose details are open -------------------------------------------------- */

  const openView = computed(() => viewIndex.value.get(shown.open) ?? null)

  /**
   * Another course's card, from a requirement: shown where it is, or alone
   * when what is asked now would hide it.
   */
  function jump(id) {
    const view = viewIndex.value.get(id)
    if (!view) return
    if (!visible.value.includes(view)) {
      clear()
      if (view.archived) shown.state = 'archived'
      shown.q = view.code
    }
    shown.open = id
  }

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const here = computed(() => chosen(views.value, shown, ['state', 'reason']))

  const states = computed(() => {
    const count = tally(here.value, (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  /** Offered this term, and left out of its timetable all the same. */
  const heldBack = computed(
    () => views.value.filter((view) => view.offered && view.state === 'blocked').length,
  )
  const offeredCount = computed(() => views.value.filter((view) => view.offered).length)
  const reasons = computed(() => {
    const count = tally(here.value, (view) => view.blockers.map((blocker) => blocker.key))
    return REASONS.map((key) => ({ key, count: count(key) })).filter(
      ({ key, count: some }) => some || shown.reason === key,
    )
  })

  const colleges = computed(() => {
    const among = chosen(views.value, shown, ['college', 'department'])
    const count = tally(among, (view) => [view.facultyId, view.departmentId])
    return {
      total: among.length,
      list: faculties.value.map((faculty) => ({
        id: faculty.id,
        name: localName(faculty, locale.value),
        color: faculty.color,
        count: count(faculty.id),
        departments: faculty.departments.map((department) => ({
          id: department.id,
          name: localName(department, locale.value),
          count: count(department.id),
        })),
      })),
    }
  })
  const college = computed(() => colleges.value.list.find((item) => item.id === shown.college))

  /** The narrowings under the filter button; one with a single choice narrows nothing. */
  const facets = computed(() =>
    FACET_KEYS.map((key) => ({ key, choices: choicesOf(key, views.value, shown) })).filter(
      ({ key, choices }) => choices.length > 1 || shown[key],
    ),
  )

  const register = {
    store,
    can,
    term: currentSemester,
    faculties,
    courses,
    departmentIndex,
    teacherIndex,
    courseIndex,
    views,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    pickCollege,
    visible,
    groups,
    openView,
    toggle,
    jump,
    states,
    heldBack,
    offeredCount,
    reasons,
    colleges,
    college,
    facets,
  }
  provide(REGISTER, register)
  return register
}

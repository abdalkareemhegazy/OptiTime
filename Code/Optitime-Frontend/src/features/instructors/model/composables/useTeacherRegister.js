import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  NONE,
  RECORDS,
  START,
  choicesOf,
  chosen,
  grouped,
} from '@/features/instructors/lib/teacherRegister'
import { LACKS, STATES, teacherOf } from '@/features/instructors/lib/teacherView'
import { useTeachersStore } from '@/features/instructors/model/stores/teachers.store'
import { localName } from '@/lib/names'
import { tally } from '@/lib/narrowing'
import { placesOf } from '@/lib/places'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const REGISTER = Symbol.for('teachers register')

/** The register the page made, for the parts of it. */
export const useTeachers = () => inject(REGISTER)

/**
 * The teachers' register: every teacher as they stand, what is asked of
 * them, and the figures of that. Made once by the page, which hands it to its
 * parts.
 */
export function useTeacherRegister() {
  const store = useTeachersStore()
  const auth = useAuthStore()
  const { t, locale } = useI18n()
  // Sections, weeks and profiles change on other pages.
  store.refresh()

  /** An account is the administrator's to make and change; a teaching profile, academic affairs', a dean's or a head's. */
  const can = {
    create: computed(() => auth.hasPermission('users.create')),
    update: computed(() => auth.hasPermission('users.update')),
    delete: computed(() => auth.hasPermission('users.delete')),
    manage: computed(() => auth.hasPermission('instructors.manage')),
    /** Their degrees: whoever the roles screen gives them to, as a teacher is added or later. */
    degrees: computed(
      () => auth.hasPermission('instructors.degrees') && auth.hasPermission('instructors.view'),
    ),
    /** A person's own record is read with the accounts. */
    people: computed(() => auth.hasPermission('users.view')),
  }

  const views = computed(() => {
    const world = {
      locale: locale.value,
      places: placesOf(store.faculties, locale.value),
      specializations: new Map(store.specializations.map((one) => [one.id, one])),
    }
    return store.teachers.map((row) => teacherOf(row, world))
  })

  const narrowing = useNarrowing(START)
  const { shown, asking, narrowed, clear, toggle } = narrowing
  const visible = computed(() => chosen(views.value, shown))
  const groups = computed(() =>
    grouped(visible.value, store.faculties, locale.value, t('pages.teachers.noDepartment')),
  )

  /** A college shows all its departments; another college, none of this one's. */
  function pickCollege(id) {
    if (id !== shown.college) Object.assign(shown, { college: id, department: '' })
  }
  /** A reason is of active teachers. */
  function pick(key, value) {
    narrowing.pick(key, value)
    if (key === 'reason' && shown.reason && shown.state === 'off') shown.state = ''
    if (key === 'state' && shown.state === 'off') shown.reason = ''
  }

  // An address may name what is not there any more: left out, rather than nothing shown.
  const unknown = computed(() =>
    [
      ['college', () => store.faculties.some((one) => one.id === shown.college)],
      ['state', () => STATES.includes(shown.state)],
      ['reason', () => LACKS.includes(shown.reason)],
      ['record', () => RECORDS.includes(shown.record)],
      ['open', () => views.value.some((view) => view.id === shown.open)],
    ]
      .filter(([key, known]) => shown[key] && store.initialized && !known())
      .map(([key]) => key),
  )
  watch(unknown, (keys) => keys.forEach((key) => (shown[key] = '')))

  const openView = computed(() => views.value.find((view) => view.id === shown.open) ?? null)

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const states = computed(() => {
    const count = tally(chosen(views.value, shown, ['state', 'reason']), (view) => view.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const count = tally(chosen(views.value, shown, ['state', 'reason']), (view) => view.lacks)
    return LACKS.map((key) => ({ key, count: count(key) })).filter(
      ({ key, count: some }) => some || shown.reason === key,
    )
  })
  const colleges = computed(() => {
    const among = chosen(views.value, shown, ['college', 'department'])
    const count = tally(among, (view) => view.facultyId)
    const inDepartment = tally(among, (view) => view.departmentId || NONE)
    return {
      total: among.length,
      list: store.faculties.map((faculty) => ({
        id: faculty.id,
        name: localName(faculty, locale.value),
        color: faculty.color,
        count: count(faculty.id),
        departments: faculty.departments.map((department) => ({
          id: department.id,
          name: localName(department, locale.value),
          count: inDepartment(department.id),
        })),
      })),
    }
  })
  const college = computed(() => colleges.value.list.find((one) => one.id === shown.college))

  /** The specializations and ranks there are, and whether a record is all in, each with how many choosing it would show. */
  const facets = computed(() => {
    const ranks = [...(store.options?.ranks ?? []).map((one) => one.key), NONE]
    return [
      {
        key: 'specialization',
        label: t('pages.teachers.facts.specialization'),
        chosen: shown.specialization,
        choices: choicesOf(
          'specialization',
          store.specializations.map((one) => one.id),
          views.value,
          shown,
        )
          .filter((one) => one.count || one.value === shown.specialization)
          .map((one) => ({
            ...one,
            label: localName(
              store.specializations.find((item) => item.id === one.value),
              locale.value,
            ),
          })),
      },
      {
        key: 'rank',
        label: t('pages.teachers.facts.rank'),
        chosen: shown.rank,
        choices: choicesOf('rank', ranks, views.value, shown)
          .filter((one) => one.count || one.value === shown.rank)
          .map((one) => ({
            ...one,
            label:
              one.value === NONE
                ? t('pages.teachers.noRank')
                : t(`pages.teachingProfile.ranks.${one.value}`),
          })),
      },
      {
        key: 'record',
        label: t('pages.teachers.record.label'),
        chosen: shown.record,
        choices: choicesOf('record', RECORDS, views.value, shown)
          .filter((one) => one.count || one.value === shown.record)
          .map((one) => ({ ...one, label: t(`pages.teachers.record.${one.value}`) })),
      },
    ].filter((facet) => facet.choices.length > 1 || facet.chosen)
  })

  const register = {
    store,
    can,
    views,
    shown,
    asking,
    /** Another one when the rows are, not when one of them opens: back to the first page. */
    asked: narrowing.asked,
    narrowed,
    clear,
    pick,
    pickCollege,
    toggle,
    visible,
    groups,
    openView,
    states,
    reasons,
    colleges,
    college,
    facets,
  }
  provide(REGISTER, register)
  return register
}

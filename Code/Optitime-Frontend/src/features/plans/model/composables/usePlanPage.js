import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useFresh } from '@/api/useFresh'
import { OF_GROUP, planMapOf } from '@/features/plans/lib/planMap'
import { usePlanReport } from '@/features/plans/model/composables/usePlanReport'
import { provideRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import { provideStages } from '@/features/requirements/model/composables/useRequirementWords'
import { answering } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

/** How it opens, for its address: as a map by terms or a table by groups, what is narrowed to, the course shown. */
const START = { view: 'terms', kind: '', lack: '', q: '', course: '' }
const LAYOUT = ['view', 'course']
const TESTS = {
  kind: (course, kind) => course.required === (kind === 'required'),
  lack: (course, code) => course.lacks.includes(code),
}

/**
 * A study plan's own page: the plan whole, its courses on the requirements
 * map in their terms, what is narrowed to, and the course whose path is
 * shown. It gives the map's parts what the requirements page gives them.
 */
export function usePlanPage() {
  const route = useRoute()
  const { locale } = useI18n()
  const auth = useAuthStore()
  const { say } = usePlanReport()
  provideStages('term')

  const id = computed(() => String(route.params.id ?? ''))
  const reading = useFresh(() => (id.value ? `/study-plans/${encodeURIComponent(id.value)}` : ''), {
    hold: true,
  })
  const narrowing = useNarrowing(START, LAYOUT)
  const { shown, narrowed } = narrowing

  const map = computed(() => reading.data.value && planMapOf(reading.data.value, locale.value))
  const own = computed(() => map.value?.own ?? [])
  /** A group's reason narrows the groups; a course's, the courses. */
  const ofGroups = computed(() => OF_GROUP.includes(shown.lack))
  const visible = computed(() => answering(own.value, shown, TESTS, ofGroups.value ? ['lack'] : []))
  const matches = computed(() =>
    narrowed.value ? new Set(visible.value.map((course) => course.id)) : null,
  )
  const groups = computed(() =>
    (map.value?.groups ?? [])
      .filter((group) => !ofGroups.value || group.rows.some((row) => row.code === shown.lack))
      .map((group) => ({
        ...group,
        shown: group.courses.filter((one) => visible.value.includes(one)),
      })),
  )
  /** What there is of each figure. */
  const kinds = computed(() =>
    ['required', 'elective'].map((key) => ({
      key,
      count: own.value.filter((course) => TESTS.kind(course, key)).length,
    })),
  )

  const chosen = computed(() => map.value?.byId.get(shown.course) ?? null)
  const choose = (courseId) => narrowing.pick('course', courseId)
  const close = () => (shown.course = '')
  watch(map, (made) => {
    if (made && shown.course && !made.byId.has(shown.course)) shown.course = ''
  })

  /** A course's first row of the report of that kind, in its sentence. */
  const sayLack = (course, code) => say(course.report.find((row) => row.code === code))

  const page = {
    ...narrowing,
    ...reading,
    id,
    plan: reading.data,
    /** Of the courses themselves: whether they may be opened at their requirements. */
    can: {
      update: computed(() => auth.hasPermission('courses.update')),
      create: computed(() => auth.hasPermission('courses.create')),
    },
    map,
    own,
    visible,
    matches,
    groups,
    kinds,
    chosen,
    choose,
    close,
    sayLack,
  }
  provideRequirements(page)
  return page
}

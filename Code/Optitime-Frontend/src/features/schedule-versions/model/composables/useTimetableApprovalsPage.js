import { computed, markRaw, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { useReading } from '@/api/useFresh'
import { scheduleBoardService } from '@/features/coordinator-schedule/api/scheduleBoard.service'
import { lecturesOf } from '@/features/coordinator-schedule/api/weekAnswers'
import { deriveWeeklyBoardGrid } from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { splitByStudyDays } from '@/features/coordinator-schedule/lib/selfWeek'
import { nameSessionsFor } from '@/features/coordinator-schedule/lib/sessionNames'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import {
  actionError,
  KEY,
  lectureLabel,
  loadErrorKey,
} from '@/features/schedule-versions/lib/versions'
import { useVersionComments } from '@/features/schedule-versions/model/composables/useVersionComments'
import { useVersionDecisions } from '@/features/schedule-versions/model/composables/useVersionDecisions'
import { useAuthStore } from '@/store/auth.store'

/**
 * Academic affairs' inbox of timetables (Phase 6, step 5): the versions
 * submitted for approval and those approved and waiting to be published,
 * then the ones decided lately; one version at a time with its lectures on
 * the week's table, its checklist, its comments (pinned to the lecture
 * chosen on the table) and its history; and the decision: return, approve,
 * publish.
 */
export function useTimetableApprovalsPage() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { data, loading, failed, error, reload, onceShown } = useReading((get) =>
    scheduleVersionsService.approvals(get),
  )
  const loadError = computed(() => (failed.value ? loadErrorKey(error.value) : ''))
  /** The days and hours the week's table is drawn on. */
  const { data: board } = useReading((get) =>
    scheduleBoardService.getCoordinatorScheduleBoardContext({}, get),
  )

  const inbox = computed(() => data.value?.versions ?? [])
  const currentUserId = computed(() => String(authStore.user?.id ?? ''))

  const groups = computed(() => {
    const of = (statuses) => inbox.value.filter((item) => statuses.includes(item.status))
    return [
      { key: 'submitted', icon: 'bi bi-inbox', versions: of(['submitted']) },
      { key: 'approved', icon: 'bi bi-patch-check', versions: of(['approved']) },
      { key: 'recent', icon: 'bi bi-clock-history', versions: of(['returned', 'published']) },
    ].filter((group) => group.versions.length)
  })

  const stats = computed(() => ({
    submitted: inbox.value.filter((item) => item.status === 'submitted').length,
    approved: inbox.value.filter((item) => item.status === 'approved').length,
    recent: inbox.value.filter((item) => ['returned', 'published'].includes(item.status)).length,
  }))

  onceShown(() => {
    const asked = String(route.query.version ?? '')
    const first = groups.value[0]?.versions[0]?.id ?? ''
    // On a wide screen the first waiting version opens by itself; on a phone the list comes first.
    if (asked) select(asked, String(route.query.lecture ?? ''))
    else if (first && window.matchMedia('(min-width: 1100px)').matches) select(first)
  })

  /* ---- The version being looked at -------------------------------------------------------- */

  const current = reactive({
    id: '',
    version: null,
    loading: false,
    error: '',
    /** Its week as the server gives it (`lecturesOf`). */
    week: null,
    lecturesLoading: false,
    history: [],
    historyLoading: false,
    tab: 'checklist',
    busy: '',
  })

  const selectedLectureId = ref('')

  // The table's marks are counted from the thread itself, so only the version's count is kept here.
  const comments = useVersionComments(() => current.id, {
    onChange(delta) {
      if (current.version) {
        current.version = {
          ...current.version,
          open_comments: Math.max(0, (current.version.open_comments || 0) + delta),
        }
      }
    },
  })

  async function select(id, lectureId = '') {
    if (!id) return
    current.id = id
    current.version = inbox.value.find((item) => item.id === id) ?? null
    current.error = ''
    current.week = null
    // Its week is loading from now: never "no lectures" while it is on its way.
    current.lecturesLoading = true
    current.history = []
    current.tab = 'checklist'
    selectedLectureId.value = lectureId
    comments.reset()
    if (route.query.version !== id || (lectureId && route.query.lecture !== lectureId)) {
      const query = { ...route.query, version: id }
      if (!lectureId) delete query.lecture
      router.replace({ query })
    }
    if (lectureId) current.tab = 'comments'
    current.loading = true
    const shownAs = (put) => (found) => {
      if (current.id === id) put(found)
    }
    const [version, week] = await Promise.allSettled([
      keptFirst(
        (get) => scheduleVersionsService.show(id, get),
        shownAs((found) => Object.assign(current, { version: found, loading: false })),
      ),
      keptFirst(
        (get) => scheduleVersionsService.lectures(id, get),
        shownAs((found) =>
          Object.assign(current, { week: markRaw(found), lecturesLoading: false }),
        ),
      ),
      comments.load(true),
    ])
    if (current.id !== id) return
    current.loading = false
    current.lecturesLoading = false
    if (version.reason) current.error = loadErrorKey(version.reason)
    else if (week.reason) toast.error(actionError(week.reason, 'lectures'))
  }

  function deselect() {
    current.id = ''
    current.version = null
    selectedLectureId.value = ''
    const query = { ...route.query }
    delete query.version
    delete query.lecture
    router.replace({ query })
  }

  async function setTab(tab) {
    current.tab = tab
    if (tab === 'history' && !current.history.length) {
      current.historyLoading = true
      try {
        current.history = await scheduleVersionsService.history(current.id)
      } catch (error) {
        toast.error(actionError(error, 'history'))
      } finally {
        current.historyLoading = false
      }
    }
  }

  async function runCheck() {
    if (!current.id || current.busy) return
    current.busy = 'check'
    try {
      const { checklist, version } = await scheduleVersionsService.check(current.id)
      current.version = version
      toast[checklist.ok ? 'success' : 'warning'](
        t(`${KEY}.toasts.${checklist.ok ? 'checkedOk' : 'checkedBad'}`),
      )
    } catch (error) {
      toast.error(actionError(error, 'check'))
    } finally {
      current.busy = ''
    }
  }

  /* ---- Its week, on the table ------------------------------------------------------------- */

  const grid = computed(() => deriveWeeklyBoardGrid(board.value))
  const days = computed(() =>
    grid.value.enabledStudyDayValues.map((value) => ({
      value,
      label: dayName(value, locale.value),
    })),
  )

  const sessions = computed(() => nameSessionsFor(lecturesOf(current.week), locale.value))

  const placement = computed(() => splitByStudyDays(sessions.value, days.value))
  const labIds = computed(
    () =>
      new Set(
        sessions.value
          .filter((session) => session.section_type === 'lab')
          .map((session) => session.id),
      ),
  )

  /** Open comments by lecture, counted from the thread so they follow it at once. */
  const noteCounts = computed(() => {
    const counts = new Map()
    for (const comment of comments.comments.value) {
      if (comment.resolved || !comment.lecture?.id) continue
      counts.set(comment.lecture.id, (counts.get(comment.lecture.id) ?? 0) + 1)
    }
    return counts
  })

  const selectedLecture = computed(() => {
    const session = sessions.value.find((item) => item.id === selectedLectureId.value)
    if (!session) return null
    return {
      id: session.id,
      label: lectureLabel(
        {
          course_code: session.course_code,
          section_name: session.section_name,
          day: session.day,
          start: session.start,
          end: session.end,
        },
        locale.value,
      ),
    }
  })

  function selectLecture(session) {
    selectedLectureId.value = selectedLectureId.value === session.id ? '' : session.id
    if (selectedLectureId.value) current.tab = 'comments'
  }

  /* ---- Comparing it with the version in force ---------------------------------------------- */

  const comparison = reactive({ open: false, loading: false, error: '', result: null })

  const replaced = computed(() => (current.version?.replaces ?? [])[0] ?? null)

  async function compareWithInForce() {
    if (!replaced.value || !current.id) return
    comparison.open = true
    comparison.loading = true
    comparison.error = ''
    try {
      comparison.result = await scheduleVersionsService.compare(replaced.value.id, current.id)
    } catch (error) {
      comparison.result = null
      comparison.error = actionError(error, 'compare')
    } finally {
      comparison.loading = false
    }
  }

  async function swapCompare() {
    const result = comparison.result
    if (!result?.a || !result?.b) return
    comparison.loading = true
    try {
      comparison.result = await scheduleVersionsService.compare(result.b.id, result.a.id)
    } catch (error) {
      comparison.error = actionError(error, 'compare')
    } finally {
      comparison.loading = false
    }
  }

  /* ---- The decision ------------------------------------------------------------------------------- */

  const decisions = useVersionDecisions({
    async onDone() {
      const id = current.id
      await reload()
      if (id) await select(id)
    },
  })

  function decide(kind) {
    if (current.version) decisions.ask(kind, current.version)
  }

  return {
    KEY,
    loading,
    loadError,
    data,
    inbox,
    groups,
    stats,
    currentUserId,
    reload,
    current,
    select,
    deselect,
    setTab,
    runCheck,
    comments,
    grid,
    days,
    placement,
    labIds,
    noteCounts,
    selectedLectureId,
    selectedLecture,
    selectLecture,
    replaced,
    comparison,
    compareWithInForce,
    swapCompare,
    decisions,
    decide,
  }
}

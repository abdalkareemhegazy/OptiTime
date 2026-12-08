import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { examsService } from '@/features/exams/api/exams.service'
import {
  GRADE_COMPONENT_KEYS,
  computeLetterGrade,
  computeTotal,
  examErrorKey,
  isDirty,
  normalizeScore,
  normalizeSession,
  sortSessions,
  toDraft,
} from '@/features/exams/lib/examSessions'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.examsSessionGrades'

/**
 * One sitting's mark sheet.
 *
 * Marks used to be saved through a store that wrote to browser storage unless
 * a permission and a semester happened to line up, and closing a sitting shut
 * every sitting of its section for good. This talks to the exam endpoints, one
 * sitting at a time, and closing can be undone.
 */
export function useExamGradesPage() {
  const { t, locale } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const toast = useToast()
  const authStore = useAuthStore()

  const loading = ref(true)
  const loadError = ref(false)
  const busy = ref(false)
  const savingId = ref('')
  const exporting = ref(false)

  const context = ref(null)
  const rows = ref([])
  const drafts = ref({})

  /**
   * The sittings to choose from when none was named.
   *
   * This page is in the navigation, so it is opened with no sitting in the URL
   * as often as it is opened from the queue. It used to answer that with a
   * signpost to another page; it offers the sittings instead.
   */
  const pickerLoading = ref(false)
  const pickerState = ref('')
  const pickerRows = ref([])

  const can = {
    view: computed(() => authStore.hasPermission('exam_grades.view')),
    grade: computed(() => authStore.hasPermission('exam_grades.update')),
    close: computed(() => authStore.hasPermission('exam_sessions.update')),
    export: computed(() => authStore.hasPermission('exam_grades.export')),
  }

  const sessionId = computed(() => `${route.query.session || ''}`.trim())

  const session = computed(() =>
    context.value ? normalizeSession(context.value, locale.value === 'ar') : null,
  )

  const isClosed = computed(() => Boolean(session.value?.isDone))
  const editable = computed(() => can.grade.value && !isClosed.value)

  /** Each student with the marks being edited beside the marks on record. */
  const sheet = computed(() =>
    rows.value.map((row) => {
      const draft = drafts.value[row.student_id] ?? toDraft(row)
      return { ...row, draft, dirty: isDirty(draft, row) }
    }),
  )

  const dirtyRows = computed(() => sheet.value.filter((row) => row.dirty))

  const summary = computed(() => {
    const marked = rows.value.filter((row) => row.graded)
    const total = marked.reduce((sum, row) => sum + Number(row.total || 0), 0)
    return {
      students: rows.value.length,
      graded: marked.length,
      remaining: Math.max(0, rows.value.length - marked.length),
      // An average over students nobody has marked would be a fiction.
      average: marked.length ? Math.round((total / marked.length) * 10) / 10 : null,
      passed: marked.filter((row) => Number(row.total) >= 60).length,
      unsaved: dirtyRows.value.length,
    }
  })

  /** What the page should be showing, decided once rather than at each branch. */
  const picker = computed(() => sortSessions(pickerRows.value))

  const view = computed(() => {
    if (!can.view.value) return 'forbidden'
    if (!sessionId.value) return pickerLoading.value ? 'loading' : 'picker'
    if (loading.value) return 'loading'
    if (loadError.value) return 'error'
    if (!rows.value.length) return 'empty'
    return 'sheet'
  })

  async function load() {
    if (!sessionId.value) {
      loading.value = false
      return false
    }
    loading.value = true
    loadError.value = false
    try {
      const result = await examsService.getSessionGrades(sessionId.value)
      context.value = result.session
      rows.value = result.students
      drafts.value = {}
      return true
    } catch {
      // A sheet that could not be fetched is not a sitting with nobody on it.
      loadError.value = true
      context.value = null
      rows.value = []
      return false
    } finally {
      loading.value = false
    }
  }

  /** The sittings of the term that is running, for the chooser. */
  async function loadPicker() {
    pickerLoading.value = true
    try {
      const terms = await examsService.getSemesters()
      const active = terms.find((row) => row.is_active) ?? terms[0] ?? null
      if (!active?.id) {
        pickerState.value = 'no_semester'
        pickerRows.value = []
        return
      }
      const result = await examsService.getSessions(`${active.id}`)
      pickerState.value = result.state
      pickerRows.value = result.sessions.map((row) => normalizeSession(row, locale.value === 'ar'))
    } catch {
      pickerState.value = 'error'
      pickerRows.value = []
    } finally {
      pickerLoading.value = false
    }
  }

  /** Opening one from the chooser is the same as arriving with it named. */
  function choose(id) {
    const next = `${id || ''}`.trim()
    if (!next) return
    router.push({ name: 'exams-session-grades', query: { session: next } })
  }

  onMounted(() => {
    if (!can.view.value) {
      loading.value = false
      return
    }
    if (sessionId.value) load()
    else loadPicker()
  })

  // Opening another sitting from the same page reloads rather than keeping the
  // marks of the one before it on screen.
  watch(sessionId, () => {
    if (!can.view.value) return
    if (sessionId.value) load()
    else loadPicker()
  })

  /* ---- Editing ------------------------------------------------------------- */

  function updateDraft(studentId, key, value) {
    if (!editable.value || !GRADE_COMPONENT_KEYS.includes(key)) return
    const row = rows.value.find((item) => item.student_id === studentId)
    if (!row) return

    const base = drafts.value[studentId] ?? toDraft(row)
    const next = { ...base, [key]: normalizeScore(value) }
    const total = computeTotal(next)
    drafts.value = {
      ...drafts.value,
      [studentId]: { ...next, total, letter_grade: computeLetterGrade(total) },
    }
  }

  function resetDraft(studentId) {
    const next = { ...drafts.value }
    delete next[studentId]
    drafts.value = next
  }

  function refusalText(error, action) {
    const { key, values } = examErrorKey(error, action)
    return t(key, values)
  }

  /** Puts one student's marks on record. */
  async function saveRow(studentId) {
    if (!editable.value || savingId.value) return false
    const row = sheet.value.find((item) => item.student_id === studentId)
    if (!row || !row.dirty) return false

    savingId.value = studentId
    try {
      const saved = await examsService.saveGrade({
        schedule_session_id: sessionId.value,
        student_id: studentId,
        oral: row.draft.oral,
        lab: row.draft.lab,
        midterm: row.draft.midterm,
        final: row.draft.final,
      })
      if (!saved) return false
      rows.value = rows.value.map((item) => (item.student_id === studentId ? saved : item))
      resetDraft(studentId)
      return true
    } catch (error) {
      toast.error(refusalText(error, 'save'))
      // Somebody closed the sitting while it was open here; the sheet is read
      // back so it stops offering an edit that can only be refused.
      if (error?.data?.code === 'closed') await load()
      return false
    } finally {
      savingId.value = ''
    }
  }

  /** Puts every changed row on record, and says how many landed. */
  async function saveAll() {
    if (!editable.value || busy.value) return false
    const pending = dirtyRows.value.map((row) => row.student_id)
    if (!pending.length) return false

    busy.value = true
    let saved = 0
    try {
      for (const studentId of pending) {
        // Sequential on purpose: one refusal should stop the rest rather than
        // firing a burst the server will reject one by one.
        const ok = await saveRow(studentId)
        if (!ok) break
        saved += 1
      }
    } finally {
      busy.value = false
    }

    if (saved === pending.length) toast.success(t(`${KEY}.toasts.savedAll`, { count: saved }))
    else if (saved > 0) toast.warning(t(`${KEY}.toasts.savedSome`, { count: saved }))
    return saved === pending.length
  }

  /* ---- Closing, and the way back ------------------------------------------- */

  async function close() {
    if (!can.close.value || busy.value || isClosed.value) return false
    if (dirtyRows.value.length) {
      toast.error(t(`${KEY}.errors.unsaved`, { count: dirtyRows.value.length }))
      return false
    }

    busy.value = true
    try {
      await examsService.closeSession(sessionId.value)
      toast.success(t(`${KEY}.toasts.closed`))
      await load()
      return true
    } catch (error) {
      toast.error(refusalText(error, 'close'))
      return false
    } finally {
      busy.value = false
    }
  }

  async function reopen() {
    if (!can.close.value || busy.value || !isClosed.value) return false
    busy.value = true
    try {
      await examsService.reopenSession(sessionId.value)
      toast.success(t(`${KEY}.toasts.reopened`))
      await load()
      return true
    } catch (error) {
      toast.error(refusalText(error, 'close'))
      return false
    } finally {
      busy.value = false
    }
  }

  async function exportPdf() {
    if (!can.export.value || exporting.value || !rows.value.length) return false
    exporting.value = true
    try {
      const blob = await examsService.downloadSessionPdf(sessionId.value)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `session-grades-${sessionId.value.slice(0, 8)}.pdf`
      // The anchor has to be in the document for Firefox to act on the click,
      // and the object URL has to outlive the click or the download is dropped.
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()
      setTimeout(() => URL.revokeObjectURL(url), 30000)
      return true
    } catch {
      toast.error(t(`${KEY}.errors.pdfFailed`))
      return false
    } finally {
      exporting.value = false
    }
  }

  function backToQueue() {
    router.push({ name: 'exams-dashboard' })
  }

  function dayLabel(day) {
    const value = `${day || ''}`.trim().toLowerCase()
    return value ? t(`common.days.${value}`) : ''
  }

  return {
    loading,
    loadError,
    busy,
    savingId,
    exporting,
    view,
    picker,
    pickerState,
    choose,
    session,
    sheet,
    summary,
    dirtyRows,
    isClosed,
    editable,
    can,
    updateDraft,
    resetDraft,
    saveRow,
    saveAll,
    close,
    reopen,
    exportPdf,
    backToQueue,
    dayLabel,
    retry: load,
  }
}

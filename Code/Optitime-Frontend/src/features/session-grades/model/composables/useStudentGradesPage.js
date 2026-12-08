import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { studentGradesService } from '@/features/session-grades/api/studentGrades.service'
import { buildMarks } from '@/features/session-grades/lib/studentMarks'
import { useAuthStore } from '@/store/auth.store'

/**
 * A student's own marks.
 *
 * The page this replaces read them from a seeded table in browser storage and
 * kept every row whose student was blank, so a student was shown demo marks
 * that were nobody's. Nothing ever asked the server. These come from the
 * server, for a term the reader chooses.
 */
export function useStudentGradesPage() {
  const { t, locale } = useI18n()
  const authStore = useAuthStore()

  const loading = ref(true)
  const loadError = ref(false)
  const exporting = ref(false)

  const semesters = ref([])
  const semesterId = ref('')
  const rows = ref([])

  const can = {
    view: computed(() => authStore.hasPermission('student.grades.view')),
    export: computed(() => authStore.hasPermission('student.grades.export')),
  }

  const semester = computed(
    () => semesters.value.find((row) => row.id === semesterId.value) ?? null,
  )

  const marks = computed(() => buildMarks(rows.value))

  /** What the page should be showing, decided once rather than at each branch. */
  const view = computed(() => {
    if (!can.view.value) return 'forbidden'
    if (loading.value) return 'loading'
    if (loadError.value) return 'error'
    if (!semesters.value.length) return 'no-terms'
    if (!marks.value.courses) return 'empty'
    return 'list'
  })

  async function loadGrades() {
    rows.value = await studentGradesService.getGrades(semesterId.value)
  }

  async function load() {
    loading.value = true
    loadError.value = false
    try {
      const terms = await studentGradesService.getSemesters()
      semesters.value = terms.map((row) => ({ ...row, id: `${row.id}` }))

      // The term that is running, else the most recent one the student has
      // marks in — never a blank picker over a page with rows in it.
      if (!semesterId.value || !semesters.value.some((row) => row.id === semesterId.value)) {
        semesterId.value =
          semesters.value.find((row) => row.is_active)?.id ?? semesters.value[0]?.id ?? ''
      }

      rows.value = semesterId.value ? await studentGradesService.getGrades(semesterId.value) : []
      return true
    } catch {
      // Marks that could not be fetched are not an empty transcript, and the
      // page must not invite anyone to conclude they have no marks.
      loadError.value = true
      semesters.value = []
      rows.value = []
      return false
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    if (can.view.value) load()
    else loading.value = false
  })

  /** Changing the term reloads only the marks; the term list does not move. */
  async function selectSemester(id) {
    const next = `${id || ''}`.trim()
    if (!next || next === semesterId.value) return
    semesterId.value = next
    loading.value = true
    loadError.value = false
    try {
      await loadGrades()
    } catch {
      loadError.value = true
      rows.value = []
    } finally {
      loading.value = false
    }
  }

  async function exportPdf() {
    if (!can.export.value || exporting.value || !marks.value.courses) return false
    exporting.value = true
    try {
      const blob = await studentGradesService.downloadGradesPdf(semesterId.value)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `grades-${semesterId.value || 'current'}.pdf`
      // The anchor has to be in the document for Firefox to act on the click,
      // and the object URL has to outlive the click or the download is dropped.
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()
      setTimeout(() => URL.revokeObjectURL(url), 30000)
      return true
    } catch {
      return false
    } finally {
      exporting.value = false
    }
  }

  function dayLabel(day) {
    const value = `${day || ''}`.trim().toLowerCase()
    return value ? t(`common.days.${value}`) : ''
  }

  function dateLabel(value) {
    if (!value) return ''
    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleDateString(locale.value === 'ar' ? 'ar-SY' : 'en-GB', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    })
  }

  return {
    loading,
    loadError,
    exporting,
    view,
    semesters,
    semesterId,
    semester,
    marks,
    can,
    selectSemester,
    exportPdf,
    dayLabel,
    dateLabel,
    retry: load,
  }
}

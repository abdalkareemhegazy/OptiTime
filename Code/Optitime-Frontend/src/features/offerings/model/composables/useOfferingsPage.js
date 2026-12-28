import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useTermPage } from '@/lib/useTermPage'
import { offeringsService } from '@/features/offerings/api/offerings.service'
import {
  actionError,
  countsByFilter,
  decorate,
  departmentsOf,
  filterRows,
  KEY,
  LIMITS,
  loadErrorKey,
  WRITES,
} from '@/features/offerings/lib/offerings'
import { countKey } from '@/lib/countKey'
import { useAuthStore } from '@/store/auth.store'

/**
 * A term's offerings (Phase 6, step 3), for whoever prepares them, confirms
 * them or follows them: the list with what each course is expected to draw,
 * the estimate previewed and applied, a course offered by hand, one
 * offering's figures explained and adjusted, and confirming.
 */
export function useOfferingsPage() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { data, loading, turning, failed, error, reload, onceShown, asked, switchTerm } =
    useTermPage((semesterId, get) => offeringsService.overview(semesterId, get))
  const loadError = computed(() => (failed.value ? loadErrorKey(error.value) : ''))

  const status = ref('all')
  const department = ref('')
  const query = ref('')
  const sort = ref('code')

  const can = computed(() => ({
    manage: Boolean(data.value?.can?.manage) && authStore.hasPermission('offerings.manage'),
    confirm: Boolean(data.value?.can?.confirm) && authStore.hasPermission('offerings.confirm'),
  }))

  const term = computed(() => data.value?.term ?? null)
  const terms = computed(() => data.value?.terms ?? [])
  const counts = computed(() => data.value?.counts ?? {})
  const totals = computed(() => data.value?.totals ?? {})
  const defaults = computed(() => data.value?.defaults ?? null)
  const closed = computed(() => term.value?.status === 'closed')
  const rows = computed(() =>
    (data.value?.offerings ?? []).map((row) => decorate(row, locale.value)),
  )
  const chipCounts = computed(() => countsByFilter(rows.value))
  const departments = computed(() => departmentsOf(rows.value))
  const visible = computed(() =>
    filterRows(rows.value, {
      status: status.value,
      department: department.value,
      query: query.value,
      sort: sort.value,
    }),
  )
  const drafts = computed(() => rows.value.filter((row) => row.status === 'draft'))

  // A link may point at one offering.
  onceShown(() => {
    const row = rows.value.find((item) => item.id === route.query.offering)
    if (row) openOffering(row)
  })

  watch(asked, () => {
    status.value = 'all'
    department.value = ''
  })

  function clearFilters() {
    status.value = 'all'
    department.value = ''
    query.value = ''
  }

  /* ---- The estimate ------------------------------------------------------------------ */

  const forecast = ref({
    open: false,
    loading: false,
    applying: false,
    error: '',
    result: null,
    options: { repeat_percent: 70, theory_capacity: '', lab_capacity: '' },
    skip: [],
  })

  function forecastOptions() {
    const options = forecast.value.options
    const out = {
      repeat_percent: Math.min(100, Math.max(0, Math.trunc(Number(options.repeat_percent) || 0))),
    }
    for (const key of ['theory_capacity', 'lab_capacity']) {
      const value = Math.trunc(Number(options[key]) || 0)
      if (value > 0) out[key] = Math.min(LIMITS.capacity, value)
    }
    return out
  }

  function openForecast() {
    if (!can.value.manage || !term.value) return
    forecast.value = {
      open: true,
      loading: false,
      applying: false,
      error: '',
      result: null,
      options: {
        repeat_percent: defaults.value?.repeat_percent ?? 70,
        theory_capacity: '',
        lab_capacity: '',
      },
      skip: [],
    }
    previewForecast()
  }

  function closeForecast() {
    forecast.value = { ...forecast.value, open: false }
  }

  async function previewForecast() {
    if (!term.value) return
    forecast.value = { ...forecast.value, loading: true, error: '' }
    try {
      const result = await offeringsService.forecast(term.value.id, forecastOptions())
      // A course left out stays left out when the figures are worked out again.
      const writable = new Set(
        result.proposals
          .filter((item) => WRITES.includes(item.action))
          .map((item) => item.course.id),
      )
      const skip = forecast.value.skip.filter((id) => writable.has(id))
      forecast.value = { ...forecast.value, loading: false, result, skip }
    } catch (error) {
      forecast.value = { ...forecast.value, loading: false, error: actionError(error, 'forecast') }
    }
  }

  function setForecastOption(key, value) {
    forecast.value = { ...forecast.value, options: { ...forecast.value.options, [key]: value } }
  }

  function toggleSkip(courseId) {
    const skip = forecast.value.skip
    forecast.value = {
      ...forecast.value,
      skip: skip.includes(courseId) ? skip.filter((id) => id !== courseId) : [...skip, courseId],
    }
  }

  /** How many courses applying would write. */
  const toWrite = computed(() => {
    const proposals = forecast.value.result?.proposals ?? []
    return proposals.filter(
      (item) => WRITES.includes(item.action) && !forecast.value.skip.includes(item.course.id),
    ).length
  })

  async function applyForecast() {
    if (!term.value || forecast.value.applying || !toWrite.value) return
    forecast.value = { ...forecast.value, applying: true, error: '' }
    try {
      const result = await offeringsService.forecast(term.value.id, forecastOptions(), {
        apply: true,
        skip: forecast.value.skip,
      })
      const added = Number(result.written?.added) || 0
      const updated = Number(result.written?.updated) || 0
      toast.success(writtenMessage(added, updated))
      forecast.value = { ...forecast.value, applying: false, open: false }
      await reload()
    } catch (error) {
      forecast.value = { ...forecast.value, applying: false, error: actionError(error, 'apply') }
    }
  }

  function writtenMessage(added, updated) {
    const parts = []
    if (added) parts.push(t(countKey(`${KEY}.toasts.added`, added), { count: added }))
    if (updated) parts.push(t(countKey(`${KEY}.toasts.updated`, updated), { count: updated }))
    return parts.length ? parts.join(t(`${KEY}.toasts.and`)) : t(`${KEY}.toasts.nothing`)
  }

  /* ---- A course offered by hand ---------------------------------------------------------- */

  const adder = ref({ open: false, query: '', loading: false, error: '', results: [], adding: '' })
  let searchTimer = 0
  let searchRun = 0

  function openAdd() {
    if (!can.value.manage || !term.value) return
    adder.value = { open: true, query: '', loading: false, error: '', results: [], adding: '' }
    search('')
  }

  function closeAdd() {
    adder.value = { ...adder.value, open: false }
  }

  async function search(text) {
    if (!term.value) return
    const run = ++searchRun
    adder.value = { ...adder.value, loading: true, error: '' }
    try {
      const results = await offeringsService.courses(term.value.id, text.trim())
      if (run === searchRun) adder.value = { ...adder.value, loading: false, results }
    } catch (error) {
      if (run === searchRun) {
        adder.value = { ...adder.value, loading: false, error: actionError(error, 'search') }
      }
    }
  }

  function setAddQuery(text) {
    adder.value = { ...adder.value, query: text }
    window.clearTimeout(searchTimer)
    searchTimer = window.setTimeout(() => search(text), 250)
  }

  onBeforeUnmount(() => window.clearTimeout(searchTimer))

  async function addCourse(course) {
    if (!term.value || adder.value.adding) return
    adder.value = { ...adder.value, adding: course.id, error: '' }
    try {
      const offering = await offeringsService.add(term.value.id, course.id)
      toast.success(t(`${KEY}.toasts.offered`, { course: course.code }))
      adder.value = { ...adder.value, adding: '', open: false }
      await reload()
      const row = rows.value.find((item) => item.id === offering.id)
      if (row) openOffering(row)
    } catch (error) {
      adder.value = { ...adder.value, adding: '', error: actionError(error, 'add') }
    }
  }

  /* ---- One offering ---------------------------------------------------------------------- */

  const panel = ref({ open: false, loading: false, error: '', offering: null, row: null, busy: '' })
  const form = ref({
    expected_students: 0,
    planned_theory_sections: 0,
    planned_lab_sections: 0,
    notes: '',
  })
  const formError = ref('')

  const panelOffering = computed(() =>
    panel.value.offering ? decorate(panel.value.offering, locale.value) : null,
  )

  function fillForm(offering) {
    form.value = {
      expected_students: Number(offering?.expected_students) || 0,
      planned_theory_sections: Number(offering?.planned?.theory) || 0,
      planned_lab_sections: Number(offering?.planned?.lab) || 0,
      notes: offering?.notes ?? '',
    }
    formError.value = ''
  }

  async function openOffering(row) {
    panel.value = { open: true, loading: true, error: '', offering: null, row, busy: '' }
    try {
      const offering = await offeringsService.show(row.id)
      if (panel.value.row?.id === row.id) {
        panel.value = { ...panel.value, loading: false, offering }
        fillForm(offering)
      }
    } catch (error) {
      if (panel.value.row?.id === row.id) {
        panel.value = { ...panel.value, loading: false, error: loadErrorKey(error) }
      }
    }
  }

  function closeOffering() {
    panel.value = { ...panel.value, open: false }
    if (route.query.offering) {
      const next = { ...route.query }
      delete next.offering
      router.replace({ query: next })
    }
  }

  function setField(field, value) {
    form.value = { ...form.value, [field]: value }
    formError.value = ''
  }

  /** The figures as typed, or the reason they cannot be saved. */
  function checkedForm() {
    const value = form.value
    const students = Number(value.expected_students)
    const theory = Number(value.planned_theory_sections)
    const lab = Number(value.planned_lab_sections)
    const whole = (n, max) => Number.isInteger(n) && n >= 0 && n <= max
    if (!whole(students, LIMITS.students)) return { error: 'students' }
    if (!whole(theory, LIMITS.sections) || !whole(lab, LIMITS.sections))
      return { error: 'sections' }
    if (String(value.notes ?? '').length > LIMITS.notes) return { error: 'notes' }
    return {
      figures: {
        expected_students: students,
        planned_theory_sections: theory,
        planned_lab_sections: lab,
        notes: String(value.notes ?? '').trim() || null,
      },
    }
  }

  const formDirty = computed(() => {
    const offering = panel.value.offering
    if (!offering) return false
    const value = form.value
    return (
      Number(value.expected_students) !== Number(offering.expected_students) ||
      Number(value.planned_theory_sections) !== Number(offering.planned?.theory) ||
      Number(value.planned_lab_sections) !== Number(offering.planned?.lab) ||
      String(value.notes ?? '').trim() !== String(offering.notes ?? '').trim()
    )
  })

  async function afterChange(offering, message) {
    toast.success(message)
    panel.value = { ...panel.value, busy: '', offering }
    fillForm(offering)
    await reload()
  }

  async function saveFigures() {
    const offering = panel.value.offering
    if (!offering || panel.value.busy) return
    const checked = checkedForm()
    if (checked.error) {
      formError.value = t(`${KEY}.panel.invalid.${checked.error}`)
      return
    }
    formError.value = ''
    panel.value = { ...panel.value, busy: 'save' }
    try {
      const saved = await offeringsService.adjust(offering.id, checked.figures)
      await afterChange(saved, t(`${KEY}.toasts.saved`, { course: saved.course?.code ?? '' }))
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      formError.value = actionError(error, 'save')
    }
  }

  /** The estimate's own figures back, so the offering is no longer marked as adjusted. */
  function backToEstimate() {
    const estimate = panel.value.offering?.estimate
    if (!estimate) return
    form.value = {
      ...form.value,
      expected_students: Number(estimate.expected) || 0,
      planned_theory_sections: Number(estimate.sections?.theory) || 0,
      planned_lab_sections: Number(estimate.sections?.lab) || 0,
    }
    saveFigures()
  }

  /** `cancel`, `restore` or `reopen`. */
  async function step(verb) {
    const offering = panel.value.offering
    if (!offering || panel.value.busy) return
    panel.value = { ...panel.value, busy: verb }
    try {
      const saved = await offeringsService.step(offering.id, verb)
      await afterChange(saved, t(`${KEY}.toasts.${verb}`, { course: saved.course?.code ?? '' }))
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, verb))
    }
  }

  async function confirmOne() {
    const offering = panel.value.offering
    if (!offering || panel.value.busy || !term.value) return
    panel.value = { ...panel.value, busy: 'confirm' }
    try {
      await offeringsService.confirm(term.value.id, [offering.id])
      const saved = await offeringsService.show(offering.id)
      await afterChange(
        saved,
        t(`${KEY}.toasts.confirmedCourse`, { course: saved.course?.code ?? '' }),
      )
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, 'confirm'))
    }
  }

  /* ---- Confirming every draft ------------------------------------------------------------- */

  const askConfirmAll = ref(false)
  const confirmingAll = ref(false)

  async function confirmAll() {
    askConfirmAll.value = false
    if (!term.value || confirmingAll.value) return
    confirmingAll.value = true
    try {
      const count = await offeringsService.confirm(term.value.id)
      toast.success(
        count
          ? t(countKey(`${KEY}.toasts.confirmed`, count), { count })
          : t(`${KEY}.toasts.noneToConfirm`),
      )
      await reload()
    } catch (error) {
      toast.error(actionError(error, 'confirm'))
    } finally {
      confirmingAll.value = false
    }
  }

  return {
    loading,
    turning,
    loadError,
    data,
    term,
    terms,
    counts,
    totals,
    defaults,
    closed,
    rows,
    visible,
    chipCounts,
    departments,
    drafts,
    can,
    status,
    department,
    query,
    sort,
    reload,
    switchTerm,
    clearFilters,
    forecast,
    toWrite,
    openForecast,
    closeForecast,
    previewForecast,
    setForecastOption,
    toggleSkip,
    applyForecast,
    adder,
    openAdd,
    closeAdd,
    setAddQuery,
    addCourse,
    panel,
    panelOffering,
    form,
    formError,
    formDirty,
    openOffering,
    closeOffering,
    setField,
    saveFigures,
    backToEstimate,
    step,
    confirmOne,
    askConfirmAll,
    confirmingAll,
    confirmAll,
  }
}

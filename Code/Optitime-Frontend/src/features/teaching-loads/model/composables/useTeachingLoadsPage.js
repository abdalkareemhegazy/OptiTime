import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { describeApiError } from '@/lib/apiErrors'
import { usePagination } from '@/lib/usePagination'
import { buildXlsx, saveBytes, XLSX_TYPE } from '@/lib/xlsx'
import { teachingLoadsService } from '@/features/teaching-loads/api/teachingLoads.service'
import { collatorFor } from '@/lib/formats'
import { localName } from '@/lib/names'
import { hoursOf } from '@/lib/clock'

export const KEY = 'pages.teachingLoads'

/** Over first: what a head acts on, then what falls short, then the rest. */
export const STATUS_ORDER = ['over', 'under', 'within', 'unset']

/**
 * The teaching loads page (Phase 6, step 10): a unit's teachers in a term,
 * each with the hours a week their sections take against the least and most
 * their profile sets, and the hours the published timetable places for them;
 * searched, filtered by status, sorted, paged; one teacher's sections in a
 * side panel; the list to Excel. `?term=` and `?unit=` (`f:` or `d:` and an
 * id) keep the choice in the address.
 */
export function useTeachingLoadsPage() {
  const { t, locale } = useI18n()
  const toast = useToast()
  const route = useRoute()
  const router = useRouter()

  /** What was asked for; empty is what the server opens on. */
  const asked = reactive({
    term: `${route.query.term || ''}`,
    unit: `${route.query.unit || ''}`,
  })
  const search = ref('')
  const status = ref('all')
  const sort = reactive({ key: 'status', dir: 'asc' })

  const {
    data,
    loading,
    turning,
    failed,
    error: failure,
    reload,
  } = useReading(
    (get) =>
      teachingLoadsService.report(
        {
          semesterId: asked.term,
          facultyId: asked.unit.startsWith('f:') ? asked.unit.slice(2) : '',
          departmentId: asked.unit.startsWith('d:') ? asked.unit.slice(2) : '',
        },
        get,
      ),
    { of: () => `${asked.term} ${asked.unit}`, hold: true },
  )
  const error = computed(() => (failed.value ? describeApiError(failure.value) : ''))
  /** What the pickers show: what was asked for, or what the server opened on. */
  const choice = computed(() => ({
    term: asked.term || data.value?.term?.id || '',
    unit: asked.unit || unitKey(data.value?.unit),
  }))

  function unitKey(unit) {
    if (!unit) return ''
    if (unit.type === 'faculty') return `f:${unit.id}`
    if (unit.type === 'department') return `d:${unit.id}`
    return unit.type === 'all' ? 'all' : ''
  }

  function pick(next) {
    Object.assign(asked, next)
    router
      .replace({
        query: { ...route.query, term: asked.term || undefined, unit: asked.unit || undefined },
      })
      .catch(() => {})
  }

  /* ---- The rows ------------------------------------------------------------------------------- */

  const terms = computed(() => data.value?.terms ?? [])
  const termTitle = computed(() => localName(data.value?.term))
  const published = computed(() => Boolean(data.value?.published))

  const rows = computed(() =>
    (data.value?.teachers ?? []).map((row) => {
      const max = Number(row.limits?.max) || 0
      const min = Number(row.limits?.min) || 0
      const load = Number(row.assigned_minutes) || 0
      return {
        ...row,
        load,
        // How full the week is against the most allowed (or the least, with no most).
        ratio: max ? load / (max * 60) : min ? load / (min * 60) : 0,
        // Hours over the most or short of the least; 0 within.
        gap:
          max && load > max * 60 ? load - max * 60 : min && load < min * 60 ? load - min * 60 : 0,
        unplaced:
          row.scheduled_minutes === null || row.scheduled_minutes === undefined
            ? 0
            : Math.max(0, load - row.scheduled_minutes),
      }
    }),
  )

  const statusCounts = computed(() => {
    const out = { all: rows.value.length, over: 0, under: 0, within: 0, unset: 0 }
    for (const row of rows.value) out[row.status] = (out[row.status] || 0) + 1
    return out
  })

  const filtered = computed(() => {
    const term = search.value.trim().toLowerCase()
    return rows.value.filter((row) => {
      if (status.value !== 'all' && row.status !== status.value) return false
      if (!term) return true
      return [row.name, row.name_en, row.department?.code, localName(row.department)].some(
        (value) => `${value || ''}`.toLowerCase().includes(term),
      )
    })
  })

  const sorted = computed(() => {
    const dir = sort.dir === 'desc' ? -1 : 1
    const collator = collatorFor(locale.value)
    const value = (row) => {
      if (sort.key === 'load') return row.load
      if (sort.key === 'ratio') return row.ratio
      if (sort.key === 'sections') return row.sections
      return 0
    }
    return [...filtered.value].sort((a, b) => {
      if (sort.key === 'name') return dir * collator.compare(localName(a), localName(b))
      if (sort.key === 'status') {
        return (
          dir * (STATUS_ORDER.indexOf(a.status) - STATUS_ORDER.indexOf(b.status)) ||
          // Within a status, the furthest out first.
          Math.abs(b.gap) - Math.abs(a.gap) ||
          collator.compare(localName(a), localName(b))
        )
      }
      return dir * (value(a) - value(b)) || collator.compare(localName(a), localName(b))
    })
  })

  function sortBy(key) {
    if (sort.key === key) sort.dir = sort.dir === 'asc' ? 'desc' : 'asc'
    else Object.assign(sort, { key, dir: key === 'name' || key === 'status' ? 'asc' : 'desc' })
  }

  const pager = usePagination(sorted, {
    pageSize: 25,
    storageKey: 'optitime.teachingLoads.pageSize',
  })
  watch([search, status, () => sort.key, () => sort.dir], () => pager.reset())

  /** The longest bar's scale: the most anyone carries or may carry, so every bar reads against the same hours. */
  const scaleMinutes = computed(() => {
    let most = 0
    for (const row of rows.value) {
      most = Math.max(
        most,
        row.load,
        (Number(row.limits?.max) || 0) * 60,
        row.scheduled_minutes || 0,
      )
    }
    return Math.max(most, 60)
  })

  /* ---- One teacher ------------------------------------------------------------------------------ */

  const panel = reactive({ open: false, id: '', loading: false, error: '', data: null })

  async function openTeacher(id) {
    Object.assign(panel, { open: true, id, loading: true, error: '', data: null })
    try {
      const answer = await teachingLoadsService.teacher(id, { semesterId: choice.value.term })
      if (panel.id !== id) return
      panel.data = answer
    } catch (failure) {
      if (panel.id !== id) return
      panel.error = describeApiError(failure)
    } finally {
      if (panel.id === id) panel.loading = false
    }
  }

  const panelRow = computed(() => rows.value.find((row) => row.id === panel.id) ?? null)

  /* ---- To Excel ---------------------------------------------------------------------------------- */

  const exporting = ref(false)

  async function exportExcel() {
    if (exporting.value || !sorted.value.length) return
    exporting.value = true
    try {
      const head = [
        'teacher',
        'department',
        'rank',
        'partTime',
        'min',
        'max',
        'load',
        'scheduled',
        'sections',
        'status',
      ].map((column) => t(`${KEY}.excel.${column}`))
      const lines = sorted.value.map((row) => [
        localName(row),
        row.department ? `${row.department.code} — ${localName(row.department)}` : '',
        row.rank ? t(`pages.teachingProfile.ranks.${row.rank}`) : '',
        row.part_time ? t(`${KEY}.excel.yes`) : '',
        row.limits?.min ?? '',
        row.limits?.max ?? '',
        hoursOf(row.load),
        row.scheduled_minutes === null || row.scheduled_minutes === undefined
          ? ''
          : hoursOf(row.scheduled_minutes),
        row.sections,
        t(`${KEY}.statuses.${row.status}`),
      ])
      const bytes = await buildXlsx([
        {
          name: t(`${KEY}.excel.sheet`),
          header: head,
          rows: lines,
          widths: [28, 30, 18, 10, 8, 8, 10, 12, 10, 14],
          rtl: locale.value === 'ar',
        },
      ])
      const unit = unitLabel.value
      saveBytes(
        bytes,
        `OptiTime - ${t(`${KEY}.title`)} - ${[unit, termTitle.value].filter(Boolean).join(' - ')}.xlsx`,
        XLSX_TYPE,
      )
      toast.success(t(`${KEY}.excel.done`))
    } catch {
      toast.error(t(`${KEY}.excel.failed`))
    } finally {
      exporting.value = false
    }
  }

  /** The unit shown, in words. */
  const unitLabel = computed(() => {
    const unit = data.value?.unit
    if (!unit || unit.type === 'all') return t(`${KEY}.units.all`)
    for (const faculty of data.value?.units ?? []) {
      if (unit.type === 'faculty' && faculty.id === unit.id) return localName(faculty)
      const department = faculty.departments.find((item) => item.id === unit.id)
      if (department) return localName(department)
    }
    return ''
  })

  return {
    KEY,
    locale,
    data,
    loading,
    turning,
    error,
    choice,
    pick,
    unitKey,
    terms,
    termTitle,
    unitLabel,
    published,
    rows,
    statusCounts,
    search,
    status,
    sort,
    sortBy,
    filtered,
    sorted,
    pager,
    scaleMinutes,
    panel,
    panelRow,
    openTeacher,
    exporting,
    exportExcel,
    reload,
  }
}

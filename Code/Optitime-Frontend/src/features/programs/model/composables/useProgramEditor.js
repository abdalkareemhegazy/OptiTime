import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { programErrorKey } from '@/features/programs/lib/programErrors'
import {
  CODE_MAX,
  CODE_PATTERN,
  MAX_HOURS,
  MAX_SEMESTERS,
  MAX_YEARS,
  evenThresholds,
  suggestCode,
  suggestLongest,
  suggestNames,
  thresholdsProblem,
} from '@/features/programs/lib/programRules'
import { codeText } from '@/lib/names'

const PAGE = 'pages.programs'
const KEY = `${PAGE}.file.errors`
/** A college that says nothing of itself: four years of 132 hours. */
const HOURS = 132
const YEARS = 4
/** Said as they are typed; what is missing waits for the first save. */
const LIVE = [
  'code',
  'total_credit_hours',
  'duration_semesters',
  'max_duration_semesters',
  'level_thresholds',
]

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? '' : number
}

/**
 * A programme being made or changed, as AppFilePanel reads it.
 *
 * Until they are written by hand, a new programme's names and code follow its
 * degree and department, the longest stay follows the length, and the years
 * spread evenly over the hours: it needs a department, a degree and its
 * hours, and the rest is filled in the usual way.
 */
export function useProgramEditor({ store, faculties, programs }) {
  const { t } = useI18n()
  const toast = useToast()

  const draft = reactive({})
  const state = reactive({
    open: false,
    mode: 'create',
    /** The programme as it is saved; none while a new one is made. */
    saved: null,
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  /** What is written by hand, and so no longer follows. */
  const own = reactive({ code: false, names: false, longest: false, years: false })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(draft)

  const department = computed(() =>
    faculties.value
      .flatMap((faculty) => faculty.departments)
      .find((one) => one.id === draft.department_id),
  )
  const students = computed(() => state.saved?.students_count ?? 0)

  function load(values, saved) {
    Object.assign(draft, values)
    const written = Boolean(saved)
    Object.assign(own, { code: written, names: written, longest: written, years: written })
    Object.assign(state, {
      open: true,
      mode: saved ? 'edit' : 'create',
      saved,
      tried: false,
      serverError: '',
      confirmingDiscard: false,
    })
    baseline.value = snapshot()
  }

  /** A new programme, under a department when one is given, as long as its college's studies are. */
  function openCreate(departmentId = '') {
    const faculty = faculties.value.find((one) =>
      one.departments.some((item) => item.id === departmentId),
    )
    const hours = Number(faculty?.graduation_hours) || HOURS
    const years = Number(faculty?.studying_level) || YEARS
    load(
      {
        department_id: departmentId,
        code: '',
        name_ar: '',
        name_en: '',
        degree_level: 'bachelor',
        total_credit_hours: hours,
        duration_semesters: years * 2,
        max_duration_semesters: suggestLongest(years * 2),
        level_thresholds: evenThresholds(hours, years),
        // None: the default one.
        grading_scheme_id: '',
        is_active: true,
      },
      null,
    )
    follow()
    baseline.value = snapshot()
  }

  function openProgram({ row }) {
    load(
      {
        department_id: row.department_id,
        code: row.code,
        name_ar: row.name_ar,
        name_en: row.name_en,
        degree_level: row.degree_level,
        total_credit_hours: row.total_credit_hours,
        duration_semesters: row.duration_semesters,
        max_duration_semesters: row.max_duration_semesters,
        level_thresholds: [...row.level_thresholds],
        grading_scheme_id: row.grading_scheme_id ?? '',
        is_active: row.is_active,
      },
      row,
    )
  }

  /* ---- Written, and what follows ------------------------------------------------------------ */

  function follow() {
    if (!own.names) Object.assign(draft, suggestNames(draft.degree_level, department.value))
    if (!own.code && department.value) {
      draft.code = suggestCode(draft.degree_level, department.value, programs.value)
    }
    if (!own.longest) draft.max_duration_semesters = suggestLongest(draft.duration_semesters)
    if (!own.years) {
      const years = Math.ceil(Number(draft.duration_semesters) / 2)
      draft.level_thresholds = evenThresholds(draft.total_credit_hours, years)
    }
  }

  const WRITE = {
    code: (value) => {
      own.code = true
      return codeText(value).slice(0, CODE_MAX)
    },
    name_ar: (value) => ((own.names = true), value),
    name_en: (value) => ((own.names = true), value),
    total_credit_hours: whole,
    duration_semesters: whole,
    max_duration_semesters: (value) => ((own.longest = true), whole(value)),
  }

  function setField(field, value) {
    state.serverError = ''
    draft[field] = WRITE[field] ? WRITE[field](value) : value
    follow()
  }

  function useSuggestedLongest() {
    own.longest = false
    follow()
  }

  function setThreshold(index, value) {
    own.years = true
    draft.level_thresholds[index] = whole(value)
    state.serverError = ''
  }

  /** So many years, spread evenly over the hours again. */
  function setYears(count) {
    own.years = true
    draft.level_thresholds = evenThresholds(draft.total_credit_hours, count)
    state.serverError = ''
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const inRange = (value, most) => Number.isInteger(value) && value >= 1 && value <= most

  const problems = computed(() => {
    const found = {}
    if (!state.open) return found
    if (!draft.department_id) found.department_id = t(`${KEY}.departmentRequired`)
    if (!draft.name_ar.trim()) found.name_ar = t(`${KEY}.nameRequired`)
    if (!draft.name_en.trim()) found.name_en = t(`${KEY}.nameRequired`)

    if (!draft.code) found.code = t(`${KEY}.codeRequired`)
    else if (draft.code.length < 2 || !CODE_PATTERN.test(draft.code)) {
      found.code = t(`${KEY}.codeFormat`, { max: CODE_MAX })
    } else if (
      programs.value.some((row) => row.id !== state.saved?.id && row.code === draft.code)
    ) {
      found.code = t(`${KEY}.codeTaken`)
    }

    const { total_credit_hours: hours, duration_semesters: length } = draft
    const longest = draft.max_duration_semesters
    const range = (most) => t(`${KEY}.range`, { max: most })
    if (!inRange(hours, MAX_HOURS)) found.total_credit_hours = range(MAX_HOURS)
    if (!inRange(length, MAX_SEMESTERS)) found.duration_semesters = range(MAX_SEMESTERS)
    if (!inRange(longest, MAX_SEMESTERS)) found.max_duration_semesters = range(MAX_SEMESTERS)
    else if (inRange(length, MAX_SEMESTERS) && longest < length) {
      found.max_duration_semesters = t(`${KEY}.longestShort`)
    }
    const wrong = !found.total_credit_hours && thresholdsProblem(draft.level_thresholds, hours)
    if (wrong) {
      found.level_thresholds = t(`${KEY}.thresholds.${wrong}`, { hours, max: MAX_YEARS })
    }
    return found
  })

  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value).filter(
        ([field]) => state.tried || (LIVE.includes(field) && `${draft[field]}` !== ''),
      ),
    ),
  )
  const dirty = computed(() => state.open && snapshot() !== baseline.value)

  /* ---- Saved, or let go ------------------------------------------------------------------------ */

  function requestClose() {
    if (state.saving) return
    if (dirty.value) state.confirmingDiscard = true
    else state.open = false
  }

  function discard() {
    state.confirmingDiscard = false
    state.open = false
  }

  async function save() {
    if (state.saving) return
    state.tried = true
    if (Object.keys(problems.value).length) return
    const { saved } = state
    if (saved && !dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    state.serverError = ''
    try {
      const body = {
        ...draft,
        name_ar: draft.name_ar.trim(),
        name_en: draft.name_en.trim(),
        grading_scheme_id: draft.grading_scheme_id || null,
      }
      // Its students are of its department: it is sent only when it moves.
      if (saved?.department_id === body.department_id) delete body.department_id
      await store.saveProgram(saved?.id, body)
      toast.success(t(`${PAGE}.toasts.${saved ? 'saved' : 'created'}`))
      state.open = false
    } catch (error) {
      state.serverError = t(programErrorKey(error))
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...Object.fromEntries(
      ['open', 'mode', 'saved', 'saving', 'serverError', 'confirmingDiscard'].map((key) => [
        key,
        computed(() => state[key]),
      ]),
    ),
    draft,
    students,
    /** Students belong to the department their programme is under. */
    canMove: computed(() => !students.value),
    errors,
    dirty,
    openCreate,
    openProgram,
    setField,
    useSuggestedLongest,
    setThreshold,
    setYears,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

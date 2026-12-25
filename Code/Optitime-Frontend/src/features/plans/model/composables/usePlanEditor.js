import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { plansService } from '@/features/plans/api/plans.service'
import { planErrorKey } from '@/features/plans/lib/planErrors'
import {
  CODE_MAX,
  CODE_PATTERN,
  MAX_HOURS,
  NAME_MAX,
  NOTES_MAX,
  YEARS,
  nextYear,
  plansOf,
  sourceOf,
  suggestCode,
  suggestNames,
} from '@/features/plans/lib/planRules'
import { usePlansStore } from '@/features/plans/model/stores/plans.store'
import { codeText } from '@/lib/names'

const PAGE = 'pages.plans'
const KEY = `${PAGE}.file.errors`
/** What an approved plan keeps changing: anything else is a new version's. */
const LOOSE = ['name_ar', 'name_en', 'notes']
const HEADER = ['code', 'name_ar', 'name_en', 'effective_from_year', 'total_credit_hours', 'notes']

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? '' : number
}

/**
 * A plan being made or its details changed, as AppFilePanel reads it.
 *
 * A new one is of a programme and starts from a copy of one of its plans (the
 * newest approved, unless another is chosen) or from the usual groups; until
 * written by hand, its code and names follow the programme and the year, and
 * its hours the plan copied or the programme. Made, it opens on its own page.
 *
 * @param {{ onSaved?: (answer: any) => void }} [options] what the plan's page does with its new answer
 */
export function usePlanEditor({ onSaved } = {}) {
  const { t } = useI18n()
  const toast = useToast()
  const router = useRouter()
  const store = usePlansStore()
  store.ensureInitialized()

  const draft = reactive({})
  const state = reactive({
    open: false,
    mode: 'create',
    /** The plan as it is saved; none while a new one is made. */
    saved: null,
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  const own = reactive({ code: false, names: false, hours: false })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(draft)

  const program = computed(() => store.programs.find((one) => one.id === draft.program_id))
  const theirs = computed(() => plansOf(store.plans, draft.program_id))
  const source = computed(() => theirs.value.find((plan) => plan.id === draft.from))
  /** Only its names and notes change once it is approved. */
  const locked = computed(() => state.mode === 'edit' && state.saved?.status !== 'draft')

  function load(values, saved) {
    Object.assign(draft, values)
    const written = Boolean(saved)
    Object.assign(own, { code: written, names: written, hours: written })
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

  /** A new plan of a programme, a copy of the one given or of its newest approved. */
  async function openCreate(programId = '', fromId = '') {
    await store.ensureInitialized()
    const plans = plansOf(store.plans, programId)
    const from = plans.find((plan) => plan.id === fromId) ?? sourceOf(plans)
    load(
      {
        program_id: programId,
        start: from ? 'copy' : 'standard',
        from: from?.id ?? '',
        effective_from_year:
          fromId && from
            ? Math.max(new Date().getFullYear(), from.effective_from_year)
            : nextYear(plans),
        code: '',
        name_ar: '',
        name_en: '',
        total_credit_hours: '',
        notes: '',
      },
      null,
    )
    follow()
    baseline.value = snapshot()
  }

  /** The details of a plan, as its page holds it. */
  function openEdit(plan) {
    load(
      {
        program_id: plan.program_id,
        ...Object.fromEntries(HEADER.map((field) => [field, plan[field] ?? ''])),
      },
      plan,
    )
  }

  /* ---- Written, and what follows ------------------------------------------------------------ */

  function follow() {
    if (state.mode !== 'create' || !program.value) return
    const year = whole(draft.effective_from_year)
    if (!own.code && year) draft.code = suggestCode(program.value, year, store.plans)
    if (!own.names && year) Object.assign(draft, suggestNames(program.value, year))
    if (!own.hours) {
      const copied = draft.start === 'copy' && source.value
      draft.total_credit_hours = copied
        ? source.value.total_credit_hours
        : program.value.total_credit_hours
    }
  }

  const WRITE = {
    program_id: (value) => {
      const from = sourceOf(plansOf(store.plans, value))
      Object.assign(draft, { from: from?.id ?? '', start: from ? draft.start : 'standard' })
      draft.effective_from_year = nextYear(plansOf(store.plans, value))
      return value
    },
    code: (value) => ((own.code = true), codeText(value).slice(0, CODE_MAX)),
    name_ar: (value) => ((own.names = true), value),
    name_en: (value) => ((own.names = true), value),
    effective_from_year: whole,
    total_credit_hours: (value) => ((own.hours = true), whole(value)),
  }

  function setField(field, value) {
    state.serverError = ''
    draft[field] = WRITE[field] ? WRITE[field](value) : value
    follow()
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const between = (value, least, most) => Number.isInteger(value) && value >= least && value <= most

  const problems = computed(() => {
    const found = {}
    if (!state.open) return found
    if (!draft.program_id) found.program_id = t(`${KEY}.programRequired`)
    if (state.mode === 'create' && draft.start === 'copy' && !source.value)
      found.from = t(`${KEY}.fromRequired`)
    for (const field of ['name_ar', 'name_en']) {
      if (!String(draft[field]).trim()) found[field] = t(`${KEY}.nameRequired`)
    }
    if (!draft.code) found.code = t(`${KEY}.codeRequired`)
    else if (!CODE_PATTERN.test(draft.code)) found.code = t(`${KEY}.codeFormat`, { max: CODE_MAX })
    else if (store.plans.some((plan) => plan.id !== state.saved?.id && plan.code === draft.code)) {
      found.code = t(`${KEY}.codeTaken`)
    }
    if (!between(draft.effective_from_year, YEARS.least, YEARS.most))
      found.effective_from_year = t(`${KEY}.year`, YEARS)
    if (!between(draft.total_credit_hours, 1, MAX_HOURS))
      found.total_credit_hours = t(`${KEY}.hours`, { max: MAX_HOURS })
    return found
  })

  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value).filter(
        ([field]) => state.tried || (field === 'code' && draft.code),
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

  const header = () => ({
    code: draft.code,
    name_ar: draft.name_ar.trim(),
    name_en: draft.name_en.trim(),
    effective_from_year: draft.effective_from_year,
    total_credit_hours: draft.total_credit_hours,
    notes: draft.notes.trim() || null,
  })

  /** Only what changed is sent; an approved plan's names and notes alone. */
  function changes() {
    const sent = header()
    return Object.fromEntries(
      Object.entries(sent).filter(
        ([field, value]) =>
          (!locked.value || LOOSE.includes(field)) && value !== (state.saved[field] ?? null),
      ),
    )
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
      if (saved) {
        const answer = await plansService.update(saved.id, changes())
        toast.success(t(`${PAGE}.toasts.saved`))
        onSaved?.(answer)
      } else {
        const answer =
          draft.start === 'copy'
            ? await plansService.clone(draft.from, header())
            : await plansService.create({ ...header(), program_id: draft.program_id })
        toast.success(t(`${PAGE}.toasts.created`, { code: answer.code }))
        router.push({ name: 'study-plan', params: { id: answer.id } })
      }
      state.open = false
      store.refresh()
    } catch (error) {
      state.serverError = t(planErrorKey(error))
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
    program,
    theirs,
    source,
    locked,
    errors,
    dirty,
    limits: { CODE_MAX, NAME_MAX, NOTES_MAX },
    openCreate,
    openEdit,
    setField,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

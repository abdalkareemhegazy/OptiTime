import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  DRAFTS,
  bodyOf,
  problemsOf,
  shapeCode,
  suggestedCode,
} from '@/features/organization/lib/structureDrafts'
import { structureErrorKey } from '@/features/organization/lib/structureErrors'

const PAGE = 'pages.organization'
const KEY = `${PAGE}.file.errors`
/** Said as they are typed; what is missing waits for the first save. */
const LIVE = ['code', 'email', 'phone', 'parent_id', 'graduation_hours', 'studying_level']
const NUMBERS = ['graduation_hours', 'studying_level']

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isNaN(number) ? '' : number
}

/**
 * A faculty, department or office being made or changed, as AppFilePanel
 * reads it. Until it is typed by hand, a new one's code follows its English
 * name; one that is saved keeps its own.
 */
export function useStructureEditor({ store, faculties, units }) {
  const { t } = useI18n()
  const toast = useToast()

  const draft = reactive({})
  const state = reactive({
    open: false,
    kind: 'faculty',
    mode: 'create',
    /** The row as it is saved; none while a new one is made. */
    saved: null,
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  const own = reactive({ code: false })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(draft)
  const rows = () => ({ faculties: faculties.value, units: units.value })

  function load(kind, values, saved) {
    for (const field of Object.keys(draft)) delete draft[field]
    Object.assign(draft, values)
    own.code = Boolean(saved)
    Object.assign(state, {
      open: true,
      kind,
      mode: saved ? 'edit' : 'create',
      saved,
      tried: false,
      serverError: '',
      confirmingDiscard: false,
    })
    baseline.value = snapshot()
  }

  /** A new one, already under the faculty or office given. */
  const openCreate = (kind, preset = {}) => load(kind, { ...DRAFTS[kind](), ...preset }, null)
  const openRow = (view) => load(view.kind, DRAFTS[view.kind](view.row), view.row)

  function setField(field, value) {
    state.serverError = ''
    if (field === 'code') {
      own.code = true
      draft.code = shapeCode(state.kind, value)
      return
    }
    draft[field] = NUMBERS.includes(field) ? whole(value) : value
    if (field === 'name_en' && !own.code) {
      draft.code = suggestedCode(state.kind, value, rows(), state.saved?.id)
    }
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const problems = computed(() =>
    state.open ? problemsOf(state.kind, draft, rows(), state.saved?.id) : {},
  )
  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value)
        .filter(([field]) => state.tried || (LIVE.includes(field) && `${draft[field]}` !== ''))
        .map(([field, [key, values]]) => [field, t(`${KEY}.${key}`, values ?? {})]),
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
    const { kind, saved } = state
    if (saved && !dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    state.serverError = ''
    try {
      await store.save(kind, saved?.id, bodyOf(kind, draft))
      toast.success(t(`${PAGE}.toasts.${saved ? 'saved' : 'created'}.${kind}`))
      state.open = false
    } catch (error) {
      state.serverError = t(structureErrorKey(error))
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...Object.fromEntries(
      ['open', 'kind', 'mode', 'saved', 'saving', 'serverError', 'confirmingDiscard'].map((key) => [
        key,
        computed(() => state[key]),
      ]),
    ),
    draft,
    errors,
    dirty,
    /** A department moved to another faculty takes its courses and people with it. */
    moving: computed(
      () =>
        state.kind === 'department' &&
        Boolean(state.saved) &&
        draft.faculty_id !== state.saved.faculty_id,
    ),
    openCreate,
    openRow,
    setField,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

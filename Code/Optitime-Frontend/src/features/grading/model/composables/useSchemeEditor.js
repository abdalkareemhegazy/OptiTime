import { computed, reactive, ref, toRefs } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { schemesService } from '@/features/grading/api/schemes.service'
import { reasonKey, refusedFields, schemeErrorKey } from '@/features/grading/lib/schemeErrors'
import {
  MAX_CODES,
  MAX_LETTERS,
  bodyOf,
  codeRow,
  draftOf,
  letterRow,
  problemsOf,
  scaleOf,
} from '@/features/grading/lib/schemeRules'
import { localName } from '@/lib/names'

const KEY = 'pages.gradingSchemes'
const MOST = { letters: MAX_LETTERS, codes: MAX_CODES }
const NEW = { letters: letterRow, codes: codeRow }
const startOf = (row) => (row.min_mark === '' ? -1 : Number(row.min_mark))
/** What a line keeps shut, in which something may be wrong. */
const SHUT = { letters: /\.description_/, codes: /\.(description_|grade_points)/ }

/**
 * A grading scheme being made or changed, as AppFilePanel reads it: whole,
 * since its letters only make sense together. The scale its letters make is
 * shown as they are written. A new one starts from the letters of another.
 *
 * @param {{ onSaved: (scheme: any) => unknown }} options
 */
export function useSchemeEditor({ onSaved }) {
  const { t } = useI18n()
  const toast = useToast()

  const state = reactive({
    open: false,
    mode: 'create',
    /** The part it opens at. */
    part: '',
    /** The scheme as it is saved; none while a new one is made. */
    saved: null,
    draft: { name_ar: '', name_en: '', max_points: 4, pass_mark: 60, letters: [], codes: [] },
    /** The line whose rest is shown, of each list. */
    line: { letters: '', codes: '' },
    /** The letter the hand is on. */
    at: '',
    tried: false,
    refused: {},
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(state.draft)

  function load(scheme, saved, part = '') {
    Object.assign(state, {
      open: true,
      mode: saved ? 'edit' : 'create',
      part,
      saved,
      draft: { ...draftOf(scheme), ...(saved ? {} : { name_ar: '', name_en: '' }) },
      line: { letters: '', codes: '' },
      at: '',
      tried: false,
      refused: {},
      serverError: '',
      confirmingDiscard: false,
    })
    baseline.value = snapshot()
  }

  /* ---- Written ------------------------------------------------------------------------------- */

  function touched() {
    state.refused = {}
    state.serverError = ''
  }

  function setField(field, value) {
    state.draft[field] = value
    touched()
  }

  function setRow(list, key, field, value) {
    const row = state.draft[list].find((one) => one.key === key)
    if (!row) return
    const passesHere =
      list === 'letters' &&
      field === 'min_mark' &&
      row.min_mark !== '' &&
      Number(row.min_mark) === Number(state.draft.pass_mark)
    row[field] = value
    // Passing starts where a letter does: that letter moved, it moves with it.
    if (passesHere && value !== '') state.draft.pass_mark = Number(value)
    touched()
  }

  function addRow(list) {
    if (state.draft[list].length >= MOST[list]) return
    const row = NEW[list]()
    state.draft[list].push(row)
    state.line[list] = row.key
    touched()
  }

  function removeRow(list, key) {
    state.draft[list] = state.draft[list].filter((one) => one.key !== key)
    touched()
  }

  /** Left, a letter goes to its place: the highest first, one that starts nowhere yet last. */
  function leave() {
    state.at = ''
    state.draft.letters.sort((a, b) => startOf(b) - startOf(a))
  }

  function toggle(list, key) {
    state.line[list] = state.line[list] === key ? '' : key
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const scale = computed(() => scaleOf(state.draft.letters, state.draft.pass_mark))
  const problems = computed(() => problemsOf(state.draft))
  const errors = computed(() =>
    Object.fromEntries(
      Object.entries({ ...(state.tried ? problems.value : {}), ...state.refused }).map(
        ([field, reason]) => [field, t(reasonKey(reason))],
      ),
    ),
  )

  /** Opens the first line with something wrong in what it keeps shut. */
  function reveal() {
    for (const list of ['letters', 'codes']) {
      const field = Object.keys(errors.value).find(
        (name) => name.startsWith(`${list}.`) && SHUT[list].test(name),
      )
      if (field) state.line[list] = state.draft[list][Number(field.split('.')[1])]?.key ?? ''
    }
  }

  /* ---- Saved, or let go ------------------------------------------------------------------------ */

  const dirty = computed(() => state.open && snapshot() !== baseline.value)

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
    if (Object.keys(problems.value).length) {
      reveal()
      return
    }
    if (state.saved && !dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    touched()
    try {
      const row = await schemesService.save(state.saved?.id, bodyOf(state.draft))
      toast.success(t(`${KEY}.toasts.${state.mode}`, { name: localName(row) }))
      state.open = false
      await onSaved(row)
    } catch (error) {
      state.refused = refusedFields(error, state.draft)
      state.serverError = t(schemeErrorKey(error))
      reveal()
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...toRefs(state),
    scale,
    errors,
    dirty,
    /** How many programmes it changes for. */
    programs: computed(() => state.saved?.programs.length ?? 0),
    full: computed(() => ({
      letters: state.draft.letters.length >= MAX_LETTERS,
      codes: state.draft.codes.length >= MAX_CODES,
    })),
    create: (from) => load(from, null),
    edit: (scheme, part) => load(scheme, scheme, part),
    /** Opened on a new letter or code; left empty, it is no change. */
    add(scheme, list) {
      load(scheme, scheme, list)
      addRow(list)
      baseline.value = snapshot()
    },
    setField,
    setRow,
    addRow,
    removeRow,
    toggle,
    reach: (key) => (state.at = key),
    leave,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

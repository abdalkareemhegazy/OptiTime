import { computed, reactive, toRefs } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  MAX_COMPONENTS,
  stripOf,
  typeOf,
  weightsTotal,
} from '@/features/exams/lib/assessmentComponents'
import {
  newEditorRow,
  problemsOf,
  reasonKey,
  rowsOfSet,
  toEditorRow,
  toPayload,
} from '@/features/exams/lib/gradeParts'

const NAMES = ['name_ar', 'name_en']

/**
 * A grade's parts being edited, whole: a subject's, a course's, or those of a
 * ready set. One part shows its fields at a time; what is wrong is said once
 * a save was tried, and the first part it is in opens.
 */
export function useGradeParts() {
  const { t } = useI18n()

  const state = reactive({
    rows: [],
    /** The one part whose fields are shown. */
    opened: '',
    tried: false,
    /** What the server refused, by field. */
    refused: {},
    original: '',
  })

  const total = computed(() => weightsTotal(state.rows))
  const snapshot = () => JSON.stringify(toPayload(state.rows))

  const errors = computed(() => {
    const found = { ...(state.tried ? problemsOf(state.rows) : {}), ...state.refused }
    return Object.fromEntries(
      Object.entries(found).map(([field, why]) => [field, t(reasonKey(why))]),
    )
  })

  function start(components) {
    Object.assign(state, {
      rows: components.map(toEditorRow),
      opened: '',
      tried: false,
      refused: {},
    })
    state.original = snapshot()
  }

  /** A ready set in place of what there was: a part of the same name keeps its marks. */
  function replace(items) {
    Object.assign(state, {
      rows: rowsOfSet(items, state.rows),
      opened: '',
      tried: false,
      refused: {},
    })
  }

  function set(key, field, value) {
    const row = state.rows.find((item) => item.key === key)
    if (!row) return
    state.refused = {}
    if (field === 'weight') {
      row.weight = value
      // "Entered out of" follows the weight until it is set on its own.
      if (row.linked) row.max_mark = value
    } else if (field === 'max_mark') {
      row.max_mark = value
      row.linked = `${value}` === `${row.weight}`
    } else if (field === 'is_final_exam') {
      // One final exam at most.
      state.rows.forEach((item) => (item.is_final_exam = value && item.key === key))
    } else if (field === 'type') {
      retype(row, value)
    } else {
      row[field] = value
    }
  }

  /** Its names follow its kind until they are its own. */
  function retype(row, value) {
    const was = typeOf(row.type)
    const now = typeOf(value)
    const unnamed = NAMES.every((name) => !row[name] || row[name] === was[name])
    if (unnamed && value !== 'other') NAMES.forEach((name) => (row[name] = now[name]))
    row.type = value
    if (value === 'final' && !state.rows.some((item) => item.is_final_exam)) {
      row.is_final_exam = true
    }
  }

  /** A part of what is left of the 100, open for its name. */
  function add() {
    if (state.rows.length >= MAX_COMPONENTS) return
    state.refused = {}
    const left = Math.round((100 - total.value) * 100) / 100
    const row = newEditorRow(left > 0 ? left : 10)
    state.rows.push(row)
    state.opened = row.key
  }

  function remove(key) {
    state.refused = {}
    state.rows = state.rows.filter((row) => row.key !== key)
  }

  function move(key, step) {
    const index = state.rows.findIndex((row) => row.key === key)
    const target = index + step
    if (index < 0 || target < 0 || target >= state.rows.length) return
    const next = [...state.rows]
    ;[next[index], next[target]] = [next[target], next[index]]
    state.rows = next
  }

  function toggle(key) {
    state.opened = state.opened === key ? '' : key
  }

  /** Opens the first part with something wrong among the fields it keeps shut. */
  function reveal() {
    const field = Object.keys(errors.value).find((name) => /^items\.\d+\.(?!weight)/.test(name))
    if (field) state.opened = state.rows[Number(field.split('.')[1])]?.key ?? ''
  }

  /** @returns {boolean} whether the set can be saved as it stands */
  function check() {
    state.tried = true
    reveal()
    return !Object.keys(problemsOf(state.rows)).length
  }

  function refuse(fields) {
    state.refused = fields
    reveal()
  }

  return reactive({
    ...toRefs(state),
    total,
    strip: computed(() => stripOf(state.rows)),
    dirty: computed(() => snapshot() !== state.original),
    full: computed(() => state.rows.length >= MAX_COMPONENTS),
    errors,
    start,
    replace,
    set,
    add,
    remove,
    move,
    toggle,
    check,
    refuse,
  })
}

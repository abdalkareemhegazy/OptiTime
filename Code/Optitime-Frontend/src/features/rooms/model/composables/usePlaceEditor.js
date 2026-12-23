import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { DRAFTS, bodyOf, problemsOf, shapeCode } from '@/features/rooms/lib/placeDrafts'
import { placeErrorKey } from '@/features/rooms/lib/placeErrors'
import { roomLike } from '@/features/rooms/lib/roomDrafts'
import { roomOn } from '@/features/rooms/lib/roomNumbers'
import { FRESH, KEPT, STANDS, useFollowing } from '@/features/rooms/model/composables/useFollowing'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.file.errors`
/** Said as they are typed; what is missing waits for the first save. */
const LIVE = [
  'code',
  'floors_count',
  'latitude',
  'longitude',
  'capacity',
  'exam_capacity',
  'floor',
  'seat_rows',
  'features',
]
/** One of two that go together, its other still to be written: no mistake until it is saved so. */
const HALVES = ['linesBoth', 'pointBoth']
/** The figures in what is wrong, in the reader's digits. */
const said = (values = {}) =>
  Object.fromEntries(Object.entries(values).map(([name, value]) => [name, number(value)]))
/** Typed as whole numbers. */
const WHOLE = ['floors_count', 'capacity', 'exam_capacity', 'floor', 'seat_rows', 'seat_columns']

/** A whole number as it is typed; a minus alone waits for its digits. */
const whole = (value) => {
  const typed = String(value ?? '').trim()
  if (typed === '-') return typed
  const number = Number.parseInt(typed, 10)
  return Number.isNaN(number) ? '' : number
}

/**
 * A campus, building or room being made or changed: in its file beside the
 * page (as AppFilePanel reads it), or in place on the drawing, with what it
 * takes to be one; either way the same draft, so what is begun on the drawing
 * may be finished in the file.
 */
export function usePlaceEditor({ store, campuses, buildings, faculties }) {
  const { t } = useI18n()
  const toast = useToast()

  const draft = reactive({})
  const state = reactive({
    /** Where it is written: 'file', 'plan' (in place on the drawing), or nowhere. */
    at: '',
    kind: 'room',
    mode: 'create',
    /** The row as it is saved; none while a new one is made. */
    saved: null,
    /** The part the file opens at. */
    part: '',
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
    /** The last one kept, as `{ kind, id }`. */
    kept: null,
  })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(draft)

  const ROWS = {
    campus: () => campuses.value,
    building: () => buildings.value,
    room: () => store.rooms,
  }
  const rowsOf = (kind) => ROWS[kind]()
  const { taken, begin, after, neighbours } = useFollowing({ draft, state, rowsOf, faculties })

  function load(kind, values, { saved = null, set = FRESH, among, part = '', at = 'file' } = {}) {
    for (const field of Object.keys(draft)) delete draft[field]
    Object.assign(draft, values)
    Object.assign(state, {
      at,
      kind,
      mode: saved ? 'edit' : 'create',
      saved,
      part,
      tried: false,
      serverError: '',
      confirmingDiscard: false,
    })
    begin(set, among)
    baseline.value = snapshot()
  }

  /** A new one, already in the campus or the building given. */
  const openCreate = (kind, preset = {}, at) => load(kind, { ...DRAFTS[kind](), ...preset }, { at })
  const openRow = (view, { part, at } = {}) =>
    load(view.kind, DRAFTS[view.kind](view.row), { saved: view.row, set: KEPT, part, at })

  /** A new room on a floor of the drawing: numbered and named after its neighbours, of their kind. */
  async function drawRoom(building, floor) {
    const among = await neighbours(building, floor)
    load('room', { ...DRAFTS.room(), ...roomOn(among) }, { set: STANDS, among, at: 'plan' })
  }

  /** A new room like one there is: its kind, seats, place and features, the next number on its floor. */
  async function openLike(view, at) {
    const stands = Boolean(view.building) && view.floor !== null
    const next = stands
      ? roomOn(await neighbours(view.building, view.floor), { like: view.row })
      : {}
    load('room', { ...roomLike(view.row), ...next }, { set: { ...KEPT, code: stands }, at })
  }

  function setField(field, value) {
    state.serverError = ''
    if (field === 'code') draft.code = shapeCode(state.kind, value)
    else draft[field] = WHOLE.includes(field) ? whole(value) : value
    after(field, value)
  }

  /** A feature the room offers, or no longer; one it offers starts as one of it. */
  function toggleFeature(id) {
    draft.features = draft.features.some((held) => held.feature_id === id)
      ? draft.features.filter((held) => held.feature_id !== id)
      : [...draft.features, { feature_id: id, quantity: 1 }]
  }
  function setQuantity(id, value) {
    draft.features = draft.features.map((held) =>
      held.feature_id === id ? { ...held, quantity: whole(value) } : held,
    )
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const problems = computed(() =>
    state.at
      ? problemsOf(state.kind, draft, {
          rows: rowsOf(state.kind),
          ownId: state.saved?.id,
          taken: taken.value,
        })
      : {},
  )
  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value)
        .filter(
          ([field, [key]]) =>
            state.tried ||
            (LIVE.includes(field) && !HALVES.includes(key) && `${draft[field]}` !== ''),
        )
        .map(([field, [key, values]]) => [field, t(`${KEY}.${key}`, said(values))]),
    ),
  )
  const dirty = computed(() => Boolean(state.at) && snapshot() !== baseline.value)

  /* ---- Saved, or let go ------------------------------------------------------------------------ */

  function requestClose() {
    if (state.saving) return
    if (dirty.value) state.confirmingDiscard = true
    else state.at = ''
  }

  function discard() {
    state.confirmingDiscard = false
    state.at = ''
  }

  /** @returns {Promise<any>} the row as it is now kept; nothing when it was not */
  async function save() {
    if (state.saving) return null
    state.tried = true
    if (Object.keys(problems.value).length) return null
    const { kind, saved } = state
    if (saved && !dirty.value) {
      state.at = ''
      return saved
    }
    state.saving = true
    state.serverError = ''
    try {
      const kept = await store.save(kind, saved?.id, bodyOf(kind, draft))
      toast.success(
        t(`${PAGE}.toasts.${saved ? 'saved' : 'created'}.${kind}`, { name: localName(draft) }),
      )
      state.at = ''
      state.kept = { kind, id: kept.id }
      return kept
    } catch (error) {
      state.serverError = t(placeErrorKey(error))
      return null
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...Object.fromEntries(
      ['kind', 'mode', 'saved', 'part', 'saving', 'serverError', 'confirmingDiscard', 'kept'].map(
        (key) => [key, computed(() => state[key])],
      ),
    ),
    /** Its file is open beside the page; it is written in place on the drawing. */
    open: computed(() => state.at === 'file'),
    onPlan: computed(() => state.at === 'plan'),
    draft,
    errors,
    dirty,
    openCreate,
    openRow,
    openLike,
    drawRoom,
    /** What was begun on the drawing goes on in its file. */
    toFile: () => (state.at = 'file'),
    setField,
    toggleFeature,
    setQuantity,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

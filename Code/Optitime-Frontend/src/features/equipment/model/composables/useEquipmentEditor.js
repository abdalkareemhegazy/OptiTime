import { computed, reactive, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  DRAFTS,
  changesOf,
  problemsOf,
  purchaseLike,
  sameKind,
  unitsBody,
} from '@/features/equipment/lib/equipmentDrafts'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useRefusal } from '@/features/equipment/model/composables/useRefusal'
import { localName } from '@/lib/names'

const KEY = 'pages.equipment.file'
/** Said as they are typed; what is missing waits for the first save. */
const LIVE = ['asset_tag', 'count', 'warranty_until', 'life_years']

/**
 * Units, a kind or one unit being written in the file beside the page (as
 * AppFilePanel reads it): new units of a kind there is or of a new one, a
 * kind's names and owner, which are all its units', or what one unit is.
 *
 * @param {any} register as useEquipmentRegister makes it
 * @param {{ onAdded: (units: any[]) => void }} told of units just put on record
 */
export function useEquipmentEditor({ store, units, kinds, unitsOf, shown }, { onAdded }) {
  const { t, counted } = useEquipmentWords()
  const toast = useToast()
  const sayRefusal = useRefusal()

  const draft = reactive({})
  const state = reactive({
    open: false,
    /** 'units', 'kind' or 'unit'. */
    what: 'units',
    /** What is changed, as the page shows it; none while units are added. */
    saved: null,
    /** The part the file opens at. */
    part: '',
    tried: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(draft)
  /** What was written by hand, which nothing chosen later writes over. */
  let own = new Set()

  function load(what, values, { saved = null, part = '' } = {}) {
    for (const field of Object.keys(draft)) delete draft[field]
    Object.assign(draft, values)
    Object.assign(state, {
      open: true,
      what,
      saved,
      part,
      tried: false,
      serverError: '',
      confirmingDiscard: false,
    })
    own = new Set()
    baseline.value = snapshot()
  }

  /** New units: of a new kind in the category given, or of one there is, where there is any. */
  function openCreate({ part = '', ...preset } = {}) {
    load(
      'units',
      { ...DRAFTS.units(), fresh: Boolean(preset.category) || !kinds.value.length, ...preset },
      { part },
    )
    if (preset.kind_id) likeTheLast(preset.kind_id)
    baseline.value = snapshot()
  }
  /** More of a kind, where given: only how many, and what was paid. */
  const openMore = (kind, preset = {}) => openCreate({ kind_id: kind.id, part: 'units', ...preset })
  const openEdit = (view) => load(view.what, DRAFTS[view.what](view.row, view), { saved: view })

  /** What a kind's last units were bought as, and whether they are carried about, most likely holds for more of it. */
  function likeTheLast(kindId) {
    const last = unitsOf(kindId)
      .filter((unit) => unit.lot.device || unit.lot.bought)
      .sort((a, b) => b.lot.bought.localeCompare(a.lot.bought))[0]
    if (!last) return
    for (const [field, value] of Object.entries({
      ...purchaseLike(last.lot.row),
      is_portable: last.portable,
    })) {
      if (!own.has(field)) draft[field] = value
    }
  }

  function setField(field, value) {
    state.serverError = ''
    draft[field] = value
    own.add(field)
    if (field === 'kind_id' && state.what === 'units') likeTheLast(value)
  }

  /* ---- Checked ------------------------------------------------------------------------------- */

  const taken = computed(
    () =>
      new Set(units.value.filter((unit) => unit.id !== state.saved?.id).map((unit) => unit.tag)),
  )
  const problems = computed(() =>
    state.open ? problemsOf(state.what, draft, { taken: taken.value }) : {},
  )
  const errors = computed(() =>
    Object.fromEntries(
      Object.entries(problems.value)
        .filter(([field]) => state.tried || (LIVE.includes(field) && `${draft[field]}` !== ''))
        .map(([field, [key, values = {}]]) => [field, t(`${KEY}.errors.${key}`, values)]),
    ),
  )
  const dirty = computed(() => state.open && snapshot() !== baseline.value)

  /** The kind chosen, or the one there is already with the names written: units are added to it. */
  const kind = computed(() => {
    if (!state.open) return null
    return state.what === 'units' && draft.fresh
      ? sameKind(kinds.value, draft)
      : (kinds.value.find((one) => one.id === draft.kind_id) ?? null)
  })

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

  const SAVES = {
    async units() {
      const added = await store.add(unitsBody(draft, kind.value))
      toast.success(
        counted(
          `${KEY}.added`,
          added.length,
          {},
          {
            first: added[0].asset_tag,
            last: added.at(-1).asset_tag,
          },
        ),
      )
      return () => onAdded(added)
    },
    async kind(changes) {
      const { id } = state.saved
      await store.changeMany(
        unitsOf(id).map((unit) => unit.id),
        changes,
      )
      toast.success(t(`${KEY}.savedKind`, { name: localName(draft) }))
      // A kind is its names, so written otherwise it is another: what spoke of it follows it.
      return () => {
        const { id: now } = sameKind(kinds.value, draft)
        if (shown.open === `kind:${id}`) shown.open = `kind:${now}`
        if (shown.kind === id) shown.kind = now
      }
    },
    async unit(changes) {
      await store.change(state.saved.id, changes)
      toast.success(t(`${KEY}.savedUnit`, { tag: draft.asset_tag }))
    },
  }

  async function save() {
    if (state.saving) return
    state.tried = true
    if (Object.keys(problems.value).length) return
    const { what, saved } = state
    const changes = saved && changesOf(what, draft, saved, kinds.value)
    if (saved && !Object.keys(changes).length) {
      state.open = false
      return
    }
    state.saving = true
    state.serverError = ''
    try {
      const then = await SAVES[what](changes)
      state.open = false
      then?.()
    } catch (error) {
      state.serverError = sayRefusal(error)
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...Object.fromEntries(
      ['open', 'what', 'saved', 'part', 'saving', 'serverError', 'confirmingDiscard'].map((key) => [
        key,
        computed(() => state[key]),
      ]),
    ),
    mode: computed(() => (state.saved ? 'edit' : 'create')),
    draft,
    errors,
    dirty,
    kind,
    openCreate,
    openMore,
    openEdit,
    setField,
    requestClose,
    discard,
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

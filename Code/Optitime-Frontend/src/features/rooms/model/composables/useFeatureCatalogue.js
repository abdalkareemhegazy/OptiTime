import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { placeErrorKey } from '@/features/rooms/lib/placeErrors'
import { localName } from '@/lib/names'

const KEY = 'pages.roomsManagement.catalogue'

/** The server's rules for a feature (FeatureController). */
export const FEATURE_NAME_MAX = 100
export const FEATURE_KEY_MAX = 40
const KEY_RULE = /^[a-z][a-z0-9_]{1,39}$/
/** What a feature without an icon of its own is drawn with. */
export const FEATURE_ICON = 'bi bi-stars'
const NAMES = ['name_ar', 'name_en']
const WRITTEN = [...NAMES, 'icon']

/** "LCD Screen" → lcd_screen, as the server makes it when none is sent. */
const keyFrom = (name) =>
  String(name ?? '')
    .toLowerCase()
    .replace(/[^a-z0-9 ]+/g, ' ')
    .trim()
    .replace(/\s+/g, '_')
    .slice(0, FEATURE_KEY_MAX)

/** A key typed by hand, kept to what the server takes: small letters, digits, underscores for spaces. */
const shapeKey = (typed) =>
  String(typed ?? '')
    .toLowerCase()
    .replace(/\s+/g, '_')
    .replace(/[^a-z0-9_]/g, '')
    .slice(0, FEATURE_KEY_MAX)

const blank = () => ({ id: '', key: '', name_ar: '', name_en: '', icon: FEATURE_ICON })

/**
 * The features a room may offer, kept in their side sheet. One opened is
 * written on its line and saved on its own; its switch, on the line, takes
 * it out of the choices or back at once. A new one is added at the foot,
 * its key made from its English name. One asked about goes, unless rooms
 * hold it: then it may be switched off instead, which keeps it on them.
 */
export function useFeatureCatalogue({ store, can, features }) {
  const { t, locale } = useI18n()
  const toast = useToast()

  const may = { create: can.room.create, update: can.room.update, delete: can.room.delete }

  /** '' when none is written, 'new' for a new one, or the id of the one opened. */
  const editing = ref('')
  const draft = reactive(blank())
  /** What the opened one was, to tell whether anything was changed. */
  const before = ref(blank())
  const keyByHand = ref(false)
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  /** The one a switch is being sent for. */
  const switching = ref('')

  const isNew = computed(() => editing.value === 'new')

  function open(values, id) {
    Object.assign(draft, blank(), values, { icon: values.icon || FEATURE_ICON })
    before.value = { ...draft }
    keyByHand.value = false
    attempted.value = false
    serverError.value = ''
    editing.value = id
  }

  const startNew = () => may.create.value && open({}, 'new')

  /** A line pressed opens it to be written, or closes it, letting go of what was typed. */
  function toggle(feature) {
    if (saving.value) return
    if (editing.value === feature.id) editing.value = ''
    else if (may.update.value || may.delete.value) open(feature, feature.id)
  }

  function cancel() {
    if (saving.value) return
    editing.value = ''
    serverError.value = ''
  }

  function setField(field, value) {
    serverError.value = ''
    if (field === 'key') {
      draft.key = shapeKey(value)
      // Emptied, it follows the English name again from its next letter.
      keyByHand.value = Boolean(draft.key)
      return
    }
    draft[field] = value
    if (field === 'name_en' && isNew.value && !keyByHand.value) draft.key = keyFrom(value)
  }

  /** The same name twice could not be told apart in a room's file. */
  const sameAs = (field, value) =>
    features.value.some(
      (one) =>
        one.id !== draft.id &&
        String(one[field] ?? '')
          .trim()
          .toLowerCase() === value.toLowerCase(),
    )

  const problems = computed(() => {
    const found = {}
    for (const field of NAMES) {
      const value = String(draft[field] ?? '').trim()
      if (!value) found[field] = t(`${KEY}.errors.nameRequired`)
      else if (sameAs(field, value)) found[field] = t(`${KEY}.errors.nameTaken`)
    }
    if (isNew.value) {
      if (!draft.key) found.key = t(`${KEY}.errors.keyRequired`)
      else if (!KEY_RULE.test(draft.key)) found.key = t(`${KEY}.errors.keyRule`)
      else if (features.value.some((one) => one.key === draft.key)) {
        found.key = t(`${KEY}.errors.keyTaken`)
      }
    }
    return found
  })

  /** Before a save is tried only the key is judged as it is typed: it is the one made for them. */
  const errors = computed(() => {
    if (attempted.value) return problems.value
    return draft.key && problems.value.key ? { key: problems.value.key } : {}
  })

  const changed = computed(
    () => isNew.value || WRITTEN.some((field) => draft[field] !== before.value[field]),
  )

  async function save() {
    attempted.value = true
    const id = isNew.value ? '' : editing.value
    const allowed = id ? may.update.value : may.create.value
    if (saving.value || !allowed || Object.keys(problems.value).length) return
    saving.value = true
    serverError.value = ''
    const body = {
      ...(id ? {} : { key: draft.key }),
      name_ar: draft.name_ar.trim(),
      name_en: draft.name_en.trim(),
      icon: draft.icon || null,
    }
    try {
      const saved = await store.save('feature', id || null, body)
      const name = localName(saved ?? body, locale.value)
      toast.success(t(`${KEY}.toasts.${id ? 'saved' : 'created'}`, { name }))
      editing.value = ''
    } catch (error) {
      serverError.value = t(placeErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  /** Off, it leaves the choices of every room's file and stays on the rooms that hold it. */
  async function setActive(feature, on) {
    if (switching.value || !may.update.value) return false
    switching.value = feature.id
    try {
      await store.save('feature', feature.id, { is_active: on })
      const name = localName(feature, locale.value)
      toast.success(t(`${KEY}.toasts.${on ? 'on' : 'off'}`, { name }))
      return true
    } catch (error) {
      toast.error(t(placeErrorKey(error)))
      return false
    } finally {
      switching.value = ''
    }
  }

  /* ---- Deleted, once asked ----------------------------------------------------------------- */

  const asked = ref(null)
  const refusal = ref('')
  const removing = ref(false)
  /** The server found rooms holding it that the sheet did not know of. */
  const refused = ref(false)

  /** The one asked about as it now stands, its rooms counted again after a refusal. */
  const askedNow = computed(
    () => features.value.find((one) => one.id === asked.value?.id) ?? asked.value,
  )

  function ask(feature) {
    if (!may.delete.value) return
    refusal.value = ''
    refused.value = false
    asked.value = feature
  }

  function cancelAsk() {
    if (!removing.value && !switching.value) asked.value = null
  }

  async function remove() {
    const feature = asked.value
    if (!feature || removing.value) return
    removing.value = true
    refusal.value = ''
    try {
      await store.remove('feature', feature.id)
      toast.success(t(`${KEY}.toasts.deleted`, { name: localName(feature, locale.value) }))
      if (editing.value === feature.id) editing.value = ''
      asked.value = null
    } catch (error) {
      refused.value = error?.code === 'RES_FEATURE_IN_USE'
      if (refused.value) store.refresh()
      else refusal.value = t(placeErrorKey(error, 'delete'))
    } finally {
      removing.value = false
    }
  }

  /** Held by rooms, it is switched off instead of deleted. */
  async function switchOffInstead() {
    const feature = askedNow.value
    if (feature && (await setActive(feature, false))) {
      if (editing.value === feature.id) editing.value = ''
      asked.value = null
    }
  }

  return reactive({
    may,
    editing,
    isNew,
    draft,
    errors,
    changed,
    saving,
    serverError,
    switching,
    asked: askedNow,
    refused,
    refusal,
    removing,
    startNew,
    toggle,
    cancel,
    setField,
    save,
    setActive,
    ask,
    cancelAsk,
    remove,
    switchOffInstead,
  })
}

import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { kindErrorKey } from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { localName } from '@/lib/names'

const KEY = 'pages.semestersManagement.windows.kinds'

/** Whom a kind can concern, in the order its form lists them. */
export const AUDIENCES = ['students', 'teachers', 'coordinators', 'exams_office']

function emptyDraft() {
  return {
    id: '',
    name_ar: '',
    name_en: '',
    about_ar: '',
    about_en: '',
    audiences: [],
    announces: true,
    is_active: true,
  }
}

/**
 * The kinds of window, written in place among a term's windows: a kind of
 * academic affairs' own added, or a kind changed (its names, what is done in
 * it, whom it concerns, whether they are told, whether it is still offered),
 * and one of its own deleted once asked in the sheet from below. `onAdded`
 * hears of a kind just added.
 */
export function useWindowKinds({ can, onAdded = () => {} }) {
  const store = useSemestersStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  /** '' when no kind is being written, 'new' for a new one, or the id of the one changed. */
  const editing = ref('')
  const draft = reactive(emptyDraft())
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  /** The kind asked about before it goes, and why it did not. */
  const asked = ref(null)
  const refusal = ref('')
  const removing = ref(false)

  const editable = computed(() => can.editWindows.value)

  function open(values, id) {
    Object.assign(draft, emptyDraft(), values, { audiences: [...(values.audiences ?? [])] })
    attempted.value = false
    serverError.value = ''
    editing.value = id
  }

  const startNew = () => editable.value && open({}, 'new')
  const edit = (kind) => editable.value && open(kind, kind.id)

  function cancel() {
    if (saving.value) return
    editing.value = ''
    serverError.value = ''
  }

  function setField(field, value) {
    draft[field] = value
    serverError.value = ''
  }

  function setAudience(audience, on) {
    const rest = draft.audiences.filter((item) => item !== audience)
    draft.audiences = on ? [...rest, audience] : rest
    serverError.value = ''
  }

  /** The same name twice could not be told apart on a calendar. */
  const takenBy = (field, value) =>
    store.windowKinds.some((kind) => kind.id !== draft.id && kind[field].trim() === value)

  const errors = computed(() => {
    const found = {}
    for (const field of ['name_ar', 'name_en']) {
      const value = String(draft[field] ?? '').trim()
      if (!value) found[field] = t(`${KEY}.errors.nameRequired`)
      else if (value.length > 120) found[field] = t(`${KEY}.errors.nameLong`)
      else if (takenBy(field, value)) found[field] = t(`${KEY}.errors.taken`)
    }
    for (const field of ['about_ar', 'about_en']) {
      if (String(draft[field] ?? '').length > 300) found[field] = t(`${KEY}.errors.aboutLong`)
    }
    if (draft.announces && !draft.audiences.length) {
      found.audiences = t(`${KEY}.errors.nobodyToTell`)
    }
    return found
  })

  /** @returns {Promise<object|undefined>} the kind saved, so its line can open */
  async function save() {
    attempted.value = true
    if (!editable.value || saving.value || Object.keys(errors.value).length) return undefined
    saving.value = true
    serverError.value = ''
    const id = editing.value === 'new' ? '' : editing.value
    try {
      const saved = await store.saveWindowKind(id, draft)
      toast.success(
        t(`${KEY}.toasts.${id ? 'saved' : 'created'}`, { name: localName(saved, locale.value) }),
      )
      editing.value = ''
      attempted.value = false
      if (!id) onAdded(saved)
      return saved
    } catch (error) {
      serverError.value = t(kindErrorKey(error))
      return undefined
    } finally {
      saving.value = false
    }
  }

  function ask(kind) {
    if (!editable.value) return
    refusal.value = ''
    asked.value = kind
  }

  function cancelAsk() {
    if (!removing.value) asked.value = null
  }

  async function remove() {
    const kind = asked.value
    if (!kind || removing.value) return
    removing.value = true
    refusal.value = ''
    try {
      await store.deleteWindowKind(kind.id)
      toast.success(t(`${KEY}.toasts.deleted`, { name: localName(kind, locale.value) }))
      if (editing.value === kind.id) editing.value = ''
      asked.value = null
    } catch (error) {
      refusal.value = t(kindErrorKey(error, kind))
    } finally {
      removing.value = false
    }
  }

  return reactive({
    editing,
    draft,
    errors: computed(() => (attempted.value ? errors.value : {})),
    saving,
    serverError,
    asked,
    refusal,
    removing,
    editable,
    startNew,
    edit,
    cancel,
    setField,
    setAudience,
    save,
    ask,
    cancelAsk,
    remove,
  })
}

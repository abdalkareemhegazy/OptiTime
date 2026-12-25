import { computed, reactive, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useShelf } from '@/api/useShelf'
import { examsService } from '@/features/exams/api/exams.service'
import {
  componentsErrorKey,
  reasonKey,
  serverProblems,
  toPayload,
} from '@/features/exams/lib/gradeParts'
import { useGradeParts } from '@/features/exams/model/composables/useGradeParts'
import { localName } from '@/lib/names'

const KEY = 'pages.examsSessionGrades.components'
const NAMES = ['name_ar', 'name_en']

/**
 * The ready-made sets of components: every course starts from them, and
 * whoever keeps grade components for the whole university adds to them. A
 * set is made of a name and its parts, starting from what the panel shows.
 *
 * @param {import('vue').Ref<Array>|{ rows: Array }} current the parts the panel is on
 */
export function useReadySets(current) {
  const { t } = useI18n()
  const toast = useToast()

  const list = shallowRef([])
  const manage = ref(false)
  const room = ref(0)
  const shelf = useShelf(
    (get) => examsService.getAssessmentSets(get),
    (answer) => {
      list.value = answer.sets
      manage.value = answer.can_manage
      room.value = answer.room
    },
    { sets: [], can_manage: false, room: 0 },
  )

  const parts = useGradeParts()
  const form = reactive({
    open: false,
    /** The set being changed; none while a new one is made. */
    id: '',
    title: '',
    name_ar: '',
    name_en: '',
    original: '',
    tried: false,
    refused: {},
    saving: false,
    error: '',
  })
  const names = () => JSON.stringify(NAMES.map((name) => form[name].trim()))
  const dirty = computed(() => form.open && (parts.dirty || names() !== form.original))

  /** What is wrong with its names; its parts say their own. */
  const wrong = computed(() => {
    const why = (name) => form.refused[name] ?? (form.tried && !form[name].trim() && 'required')
    return Object.fromEntries(NAMES.map((name) => [name, why(name) ? t(reasonKey(why(name))) : '']))
  })

  function show(set, items) {
    Object.assign(form, {
      open: true,
      id: set?.id ?? '',
      title: set ? localName(set) : '',
      name_ar: set?.name_ar ?? '',
      name_en: set?.name_en ?? '',
      tried: false,
      refused: {},
      error: '',
    })
    form.original = names()
    parts.start(items.map((item) => ({ ...item, id: null, marks: 0, highest: null })))
  }

  function setName(name, value) {
    form[name] = value
    form.refused = {}
  }

  function leave() {
    form.open = false
    form.error = ''
  }

  async function save() {
    if (form.saving) return
    form.tried = true
    if (!parts.check() || NAMES.some((name) => wrong.value[name])) return
    form.saving = true
    form.error = ''
    try {
      await examsService.saveAssessmentSet(form.id, {
        name_ar: form.name_ar.trim(),
        name_en: form.name_en.trim(),
        items: toPayload(parts.rows),
      })
      toast.success(t(`${KEY}.sets.saved`))
      form.open = false
      await shelf.refresh()
    } catch (error) {
      const found = serverProblems(error)
      form.refused = found
      parts.refuse(found)
      form.error = t(componentsErrorKey(error))
    } finally {
      form.saving = false
    }
  }

  /** The set about to go, waiting for a yes. */
  const leaving = shallowRef(null)
  const removing = ref(false)

  async function remove() {
    if (!leaving.value || removing.value) return
    removing.value = true
    try {
      await examsService.deleteAssessmentSet(leaving.value.id)
      toast.success(t(`${KEY}.sets.deleted`))
      leaving.value = null
      await shelf.refresh()
    } catch (error) {
      leaving.value = null
      toast.error(t(componentsErrorKey(error)))
    } finally {
      removing.value = false
    }
  }

  return reactive({
    list,
    manage,
    room,
    loading: shelf.loading,
    ready: shelf.initialized,
    failed: shelf.loadError,
    load: shelf.refresh,
    standard: computed(() => list.value.find((set) => set.is_standard) ?? null),
    form,
    parts,
    dirty,
    wrong,
    startNew: () => show(null, current.rows),
    startEdit: (set) => show(set, set.items),
    setName,
    leave,
    save,
    leaving,
    removing,
    askRemove: (set) => (leaving.value = set),
    keep: () => (leaving.value = null),
    remove,
  })
}

import { computed, reactive, ref, toRefs } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  specialityErrorKey,
  specialityFieldErrors,
} from '@/features/specialities/lib/specialityErrors'
import {
  MAX_CODE,
  MAX_NAME,
  draftOf,
  problemsOf,
} from '@/features/specialities/lib/specialityRules'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.specialities'

/**
 * A speciality being made or changed, as AppFilePanel reads it. Switching one
 * off while teachers stand under it is the quiet change worth saying: nobody
 * new can be filed under it after, so the file says how many are already there.
 *
 * @param {{ views: import('vue').Ref<any[]>, onSaved: (id: string) => unknown }} options
 */
export function useSpecialityEditor({ views, onSaved }) {
  const store = useSpecialitiesStore()
  const { t } = useI18n()
  const toast = useToast()
  const counted = useCounted()

  const state = reactive({
    open: false,
    mode: 'create',
    /** The speciality as the register shows it; none while a new one is made. */
    view: null,
    draft: draftOf(null),
    tried: false,
    /** What the server refused, by field. */
    refused: {},
    saving: false,
    serverError: '',
    confirmingDiscard: false,
  })
  const baseline = ref('')
  const snapshot = () => JSON.stringify(state.draft)

  function load(view) {
    Object.assign(state, {
      open: true,
      mode: view ? 'edit' : 'create',
      view,
      draft: draftOf(view?.row),
      tried: false,
      refused: {},
      serverError: '',
      confirmingDiscard: false,
    })
    baseline.value = snapshot()
  }

  function setField(field, value) {
    state.draft[field] = value
    state.refused = Object.fromEntries(
      Object.entries(state.refused).filter(([key]) => key !== field),
    )
    state.serverError = ''
  }

  const problems = computed(() => problemsOf(state.draft, views.value, state.view?.id))
  /** Each field's mistake in words: what the server refused, and once saving was tried, what it would. */
  const said = (found) =>
    Object.fromEntries(
      Object.entries(found).map(([field, key]) => [
        field,
        t(key, { max: field === 'code' ? MAX_CODE : MAX_NAME }),
      ]),
    )
  const errors = computed(() => ({
    ...said(state.refused),
    ...(state.tried
      ? said(
          Object.fromEntries(
            Object.entries(problems.value).map(([field, key]) => [field, `${KEY}.errors.${key}`]),
          ),
        )
      : {}),
  }))
  const dirty = computed(() => state.open && snapshot() !== baseline.value)

  /** Said while it is being switched off with teachers under it. */
  const stranding = computed(() => {
    const { view } = state
    return state.mode === 'edit' && view.isActive && !state.draft.is_active && view.teachers
      ? t(`${KEY}.file.switchingOff`, { teachers: counted(`${KEY}.teachers`, view.teachers) })
      : ''
  })

  function requestClose() {
    if (state.saving) return
    if (dirty.value) state.confirmingDiscard = true
    else state.open = false
  }

  async function save() {
    if (state.saving) return
    state.tried = true
    if (Object.keys(problems.value).length) return
    if (state.mode === 'edit' && !dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    state.serverError = ''
    try {
      const saved = await store.saveSpeciality(state.view?.id ?? null, state.draft)
      toast.success(
        t(`${KEY}.toasts.${state.mode === 'edit' ? 'saved' : 'created'}`, {
          name: localName(saved),
        }),
      )
      state.open = false
      onSaved(saved.id)
    } catch (error) {
      state.serverError = t(specialityErrorKey(error))
      state.refused = specialityFieldErrors(error)
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...toRefs(state),
    errors,
    dirty,
    stranding,
    openCreate: () => load(null),
    openEdit: load,
    setField,
    requestClose,
    discard: () => Object.assign(state, { confirmingDiscard: false, open: false }),
    keepEditing: () => (state.confirmingDiscard = false),
    save,
  })
}

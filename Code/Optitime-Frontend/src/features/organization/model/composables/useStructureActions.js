import { inject, provide, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { structureErrorKey } from '@/features/organization/lib/structureErrors'
import { keyOf } from '@/features/organization/lib/structureRegister'

const KEY = 'pages.organization'
const DESK = Symbol.for('structure desk')

/** What a row's details may do, as the page gives it: these actions, and its file. */
export const useStructureDesk = () => inject(DESK)
export const provideStructureDesk = (desk) => provide(DESK, desk)

/** Closing a faculty, department or office and opening it again, and deleting one, each saying how it went. */
export function useStructureActions({ store, shown }) {
  const { t } = useI18n()
  const toast = useToast()

  /** The row something is being done to, as `kind:id`. */
  const busy = ref('')

  async function setOpen(view, isOpen) {
    if (busy.value) return false
    busy.value = keyOf(view)
    try {
      await store.save(view.kind, view.id, { is_active: isOpen })
      toast.success(t(`${KEY}.toasts.${isOpen ? 'opened' : 'closed'}`, { name: view.name }))
      return true
    } catch (error) {
      toast.error(t(structureErrorKey(error)))
      return false
    } finally {
      busy.value = ''
    }
  }

  /* ---- Deleted, once asked ----------------------------------------------------------------- */

  const pending = shallowRef(null)
  const deleteError = ref('')

  function askDelete(view) {
    pending.value = view
    deleteError.value = ''
  }

  async function confirmDelete() {
    const view = pending.value
    if (!view || busy.value) return
    busy.value = keyOf(view)
    deleteError.value = ''
    try {
      await store.remove(view.kind, view.id)
      toast.success(t(`${KEY}.toasts.deleted`, { name: view.name }))
      pending.value = null
      if (shown.open === keyOf(view)) shown.open = ''
    } catch (error) {
      deleteError.value = t(structureErrorKey(error, 'delete'))
      // People or courses came to it since the page was read.
      store.refresh()
    } finally {
      busy.value = ''
    }
  }

  /** What cannot be deleted is closed instead. */
  async function closeInstead() {
    if (await setOpen(pending.value, false)) pending.value = null
  }

  return {
    busy,
    setOpen,
    pending,
    deleteError,
    askDelete,
    cancelDelete: () => (pending.value = null),
    confirmDelete,
    closeInstead,
  }
}

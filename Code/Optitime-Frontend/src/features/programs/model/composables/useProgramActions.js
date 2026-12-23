import { inject, provide, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { programErrorKey } from '@/features/programs/lib/programErrors'

const KEY = 'pages.programs'
const DESK = Symbol.for('programme desk')

/** What a programme's row and details may do, as the page gives it: these actions, and its editor. */
export const useProgramDesk = () => inject(DESK)
export const provideProgramDesk = (desk) => provide(DESK, desk)

/** Closing a programme to new students and opening it again, and deleting one, each saying how it went. */
export function useProgramActions({ store, shown }) {
  const { t } = useI18n()
  const toast = useToast()

  const busy = ref('')

  async function setOpen(view, isOpen) {
    if (busy.value) return false
    busy.value = view.id
    try {
      await store.setOpen(view.id, isOpen)
      toast.success(t(`${KEY}.toasts.${isOpen ? 'opened' : 'closed'}`, { name: view.name }))
      return true
    } catch (error) {
      toast.error(t(programErrorKey(error)))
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
    busy.value = view.id
    deleteError.value = ''
    try {
      await store.removeProgram(view.id)
      toast.success(t(`${KEY}.toasts.deleted`, { name: view.name }))
      pending.value = null
      if (shown.open === view.id) shown.open = ''
    } catch (error) {
      deleteError.value = t(programErrorKey(error, 'delete'))
      // Students or a plan came to it since the page was read.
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

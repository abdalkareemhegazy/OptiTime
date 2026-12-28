import { inject, provide, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { instructorsService } from '@/features/instructors/api/instructors.service'
import { stillTeaching, teacherErrorKey } from '@/features/instructors/lib/teacherErrors'

const KEY = 'pages.teachers'
const DESK = Symbol.for('teacher desk')

/** What a teacher's row and details may do, as the page gives it: these actions, and their file. */
export const useTeacherDesk = () => inject(DESK)
export const provideTeacherDesk = (desk) => provide(DESK, desk)

/** Switching a teacher's account off and on again, and deleting one, each saying how it went. */
export function useTeacherActions({ store, shown }) {
  const { t } = useI18n()
  const toast = useToast()

  const busy = ref('')

  async function setActive(view, active) {
    if (busy.value) return false
    busy.value = view.id
    try {
      await instructorsService.updateInstructor(view.id, { is_active: active })
      toast.success(t(`${KEY}.toasts.${active ? 'opened' : 'closed'}`, { name: view.name }))
      await store.refresh()
      return true
    } catch (error) {
      toast.error(t(teacherErrorKey(error)))
      return false
    } finally {
      busy.value = ''
    }
  }

  /* ---- Deleted, once asked ----------------------------------------------------------------- */

  const pending = shallowRef(null)
  const deleteError = ref('')
  /** What still stands on a teacher who could not be deleted. */
  const teaching = shallowRef(null)

  function askDelete(view) {
    pending.value = view
    deleteError.value = ''
    teaching.value = null
  }

  async function confirmDelete() {
    const view = pending.value
    if (!view || busy.value) return
    busy.value = view.id
    deleteError.value = ''
    try {
      await instructorsService.deleteInstructor(view.id)
      toast.success(t(`${KEY}.toasts.deleted`, { name: view.name }))
      pending.value = null
      if (shown.open === view.id) shown.open = ''
      store.refresh()
    } catch (error) {
      teaching.value = stillTeaching(error)
      deleteError.value = teaching.value ? '' : t(teacherErrorKey(error, 'delete'))
    } finally {
      busy.value = ''
    }
  }

  /** One who still teaches is switched off instead. */
  async function closeInstead() {
    if (await setActive(pending.value, false)) pending.value = null
  }

  return {
    busy,
    setActive,
    pending,
    deleteError,
    teaching,
    askDelete,
    cancelDelete: () => (pending.value = null),
    confirmDelete,
    closeInstead,
  }
}

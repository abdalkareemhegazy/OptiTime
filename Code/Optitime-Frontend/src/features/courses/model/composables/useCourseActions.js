import { inject, provide, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { courseErrorKey, dependentsFrom } from '@/features/courses/lib/courseErrors'

const KEY = 'pages.coursesManagement'
const DESK = Symbol.for('course desk')

/**
 * What the register's rows and cards may do, as the page gives it: these
 * actions, with the panels it opens (the course, its syllabus, its grade
 * components).
 */
export const useDesk = () => inject(DESK)
export const provideDesk = (desk) => provide(DESK, desk)

/**
 * What the register does to a course with one press: offer it this term or
 * withdraw it, put it out of use and back, delete it. Each says how it went.
 */
export function useCourseActions(register) {
  const { store, can } = register
  const { t } = useI18n()
  const toast = useToast()

  /* ---- Offered this term, or not ----------------------------------------------------------- */

  async function offer(view, isActive) {
    if (!can.update.value) return
    try {
      await store.setOffered(view.id, isActive)
      toast.success(t(`${KEY}.toasts.${isActive ? 'offered' : 'withdrawn'}`, { course: view.code }))
    } catch (error) {
      toast.error(t(courseErrorKey(error, 'offering')))
    }
  }

  const offering = (id) => store.togglingCourseIds.includes(id)

  /* ---- Out of use, and back ---------------------------------------------------------------- */

  const archivingId = ref('')

  /** Refused while a running term offers it: it is withdrawn there first. */
  async function setArchived(view, archived) {
    if (!can.update.value || archivingId.value) return false
    archivingId.value = view.id
    try {
      await store.setArchived(view.id, archived)
      toast.success(t(`${KEY}.toasts.${archived ? 'archived' : 'restored'}`, { course: view.code }))
      return true
    } catch (error) {
      toast.error(t(courseErrorKey(error, archived ? 'archive' : 'restore')))
      return false
    } finally {
      archivingId.value = ''
    }
  }

  /* ---- Deleted, once asked ----------------------------------------------------------------- */

  const pendingDelete = ref(null)
  const deleting = ref(false)
  const deleteError = ref('')
  const deleteRefusal = ref(null)

  function askDelete(view) {
    // The dialog counts what deleting it would destroy.
    pendingDelete.value = {
      ...view,
      sessions: view.row.sessions_count,
      published: view.row.published_sessions_count,
      graded: view.row.graded_count,
    }
    deleteError.value = ''
    deleteRefusal.value = null
  }

  /** A course whose history stops it being deleted is archived instead. */
  async function archiveInstead() {
    if (!pendingDelete.value) return
    if (await setArchived(pendingDelete.value, true)) pendingDelete.value = null
  }

  async function confirmDelete() {
    if (!pendingDelete.value || deleting.value) return
    deleting.value = true
    deleteError.value = ''
    try {
      const gone = pendingDelete.value
      const removed = await store.removeCourse(gone.id)
      toast.success(t(`${KEY}.toasts.deleted`))
      if (removed > 0) toast.info(t(`${KEY}.toasts.draftLecturesRemoved`, { count: removed }))
      pendingDelete.value = null
      if (register.shown.open === gone.id) register.shown.open = ''
      // Other courses listed it among their requirements; their counts change.
      store.refresh()
    } catch (error) {
      // The server refuses while lectures, marks or dependent courses remain.
      deleteRefusal.value = dependentsFrom(error)
      deleteError.value = t(courseErrorKey(error, 'delete'))
    } finally {
      deleting.value = false
    }
  }

  return {
    offer,
    offering,
    setArchived,
    archivingId,
    pendingDelete,
    deleting,
    deleteError,
    deleteRefusal,
    askDelete,
    archiveInstead,
    confirmDelete,
  }
}

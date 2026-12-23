import { ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { detailsFrom, semesterErrorKey } from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { isolateCode } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.semestersManagement'

/**
 * What is done to a term or a year with a press: making it the current one,
 * and deleting it once asked. A term holding offerings, timetables or
 * lectures is not deleted, nor the current one; a year, while it has terms or
 * is the current year. The dialog says why before anything is sent.
 */
export function useTermActions() {
  const store = useSemestersStore()
  const { t } = useI18n()
  const toast = useToast()
  const counted = useCounted()

  /** The term or year being made current. */
  const switching = ref('')

  async function makeCurrent(view) {
    if (switching.value) return
    switching.value = view.id
    try {
      const switchedOff = await store.makeCurrent(view.id)
      toast.success(t(`${KEY}.toasts.madeCurrent`, { code: isolateCode(view.code) }))
      if (switchedOff) toast.info(counted(`${KEY}.toasts.switchedOffOthers`, switchedOff))
    } catch (error) {
      toast.error(t(semesterErrorKey(error, 'makeCurrent')))
    } finally {
      switching.value = ''
    }
  }

  async function makeYearCurrent(year) {
    if (switching.value) return
    switching.value = year.id
    try {
      await store.makeYearCurrent(year.id)
      toast.success(t(`${KEY}.yearEditor.toasts.madeCurrent`, { code: year.code }))
    } catch (error) {
      toast.error(
        t(semesterErrorKey(error, 'makeCurrent'), {
          code: isolateCode(detailsFrom(error).semester_code ?? ''),
        }),
      )
    } finally {
      switching.value = ''
    }
  }

  /* ---- Deleting, once asked ------------------------------------------------------------------ */

  /** `{ kind: 'term' | 'year', target }` while asked. */
  const asked = shallowRef(null)
  const removing = ref(false)
  const refusal = ref('')

  function ask(kind, target) {
    asked.value = { kind, target }
    refusal.value = ''
  }

  function cancel() {
    if (!removing.value) asked.value = null
  }

  async function confirm() {
    const { kind, target } = asked.value ?? {}
    if (!target || removing.value) return
    removing.value = true
    refusal.value = ''
    try {
      if (kind === 'term') {
        await store.deleteSemester(target.id)
        toast.success(t(`${KEY}.toasts.deleted`))
      } else {
        await store.deleteYear(target.id)
        toast.success(t(`${KEY}.yearEditor.toasts.deleted`, { code: target.code }))
      }
      asked.value = null
    } catch (error) {
      refusal.value = t(semesterErrorKey(error, 'delete'))
    } finally {
      removing.value = false
    }
  }

  return {
    switching,
    makeCurrent,
    makeYearCurrent,
    asked,
    removing,
    refusal,
    ask,
    cancel,
    confirm,
  }
}

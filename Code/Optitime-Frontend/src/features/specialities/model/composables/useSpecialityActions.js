import { computed, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { specialityErrorKey } from '@/features/specialities/lib/specialityErrors'
import { draftOf } from '@/features/specialities/lib/specialityRules'
import { movesTo } from '@/features/specialities/lib/specialityView'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.specialities'

/**
 * What is done to a speciality with a press: switching it off or on, and
 * deleting it once asked, its teachers moved to another one first when it has
 * any, since the database would otherwise take them, their sections and their
 * lectures with it.
 *
 * @param {import('vue').Ref<any[]>} views the register's specialities
 */
export function useSpecialityActions(views) {
  const store = useSpecialitiesStore()
  const instructors = useInstructorsStore()
  const { t } = useI18n()
  const toast = useToast()
  const counted = useCounted()

  /** The teachers' lists elsewhere name their specialities from here. */
  const followed = () => instructors.initialized && instructors.refresh()

  /** The one being switched. */
  const switching = ref('')

  async function setActive(view, on) {
    if (switching.value) return
    switching.value = view.id
    try {
      await store.saveSpeciality(view.id, { ...draftOf(view.row), is_active: on })
      toast.success(t(`${KEY}.toasts.${on ? 'switchedOn' : 'switchedOff'}`, { name: view.name }))
      followed()
    } catch (error) {
      toast.error(t(specialityErrorKey(error)))
    } finally {
      switching.value = ''
    }
  }

  /* ---- Deleting, once asked ------------------------------------------------------------------ */

  const asked = shallowRef(null)
  const moveTo = ref('')
  const removing = ref(false)
  const refusal = ref('')
  const targets = computed(() => (asked.value ? movesTo(views.value, asked.value.id) : []))

  function ask(view) {
    asked.value = view
    moveTo.value = ''
    refusal.value = ''
  }

  /** Where its teachers go. */
  function choose(id) {
    moveTo.value = id
    refusal.value = ''
  }

  function cancel() {
    if (!removing.value) asked.value = null
  }

  async function confirm() {
    const view = asked.value
    if (!view || removing.value) return
    const target = targets.value.find((one) => one.id === moveTo.value)
    if (view.teachers && !target) {
      refusal.value = t(`${KEY}.ask.chooseTarget`)
      return
    }
    removing.value = true
    refusal.value = ''
    try {
      const moved = await store.deleteSpeciality(view.id, target?.id ?? '')
      const teachers = counted(`${KEY}.teachers`, moved)
      toast.success(
        moved
          ? t(`${KEY}.toasts.moved`, { name: view.name, teachers, to: target.name })
          : t(`${KEY}.toasts.deleted`, { name: view.name }),
      )
      asked.value = null
      followed()
    } catch (error) {
      refusal.value = t(specialityErrorKey(error, 'delete'))
      // Someone was filed under it since it was read: asked again, with somewhere to move them.
      if (error?.data?.code === 'has_dependents') {
        await store.refresh()
        asked.value = views.value.find((one) => one.id === view.id) ?? null
      }
    } finally {
      removing.value = false
    }
  }

  return {
    followed,
    switching,
    setActive,
    asked,
    moveTo,
    removing,
    refusal,
    targets,
    ask,
    choose,
    cancel,
    confirm,
  }
}

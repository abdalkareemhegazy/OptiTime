import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { organizationService as api } from '@/features/organization/api/organization.service'
import { structureErrorKey } from '@/features/organization/lib/structureErrors'
import { usePeopleFinder } from '@/features/organization/model/composables/usePeopleFinder'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { localName } from '@/lib/names'

const KEY = 'pages.organization.details.staff'
/** A name is looked for once this much of it is typed. */
const LEAST = 2

/**
 * Who works in an office, read with it, and placed there or taken out one at
 * a time: placing someone moves them from the office they were in.
 *
 * @param {() => any} view the office's row in the register
 */
export function useUnitStaff(view) {
  const { t } = useI18n()
  const toast = useToast()
  const { store } = useStructure()

  const members = ref([])
  const loading = ref(false)
  const failed = ref(false)
  /** The person being placed or taken out. */
  const busy = ref('')

  async function load() {
    const id = view().id
    loading.value = true
    failed.value = false
    try {
      const unit = await api.unit(id)
      if (view().id === id) members.value = unit.members ?? []
    } catch {
      failed.value = true
    } finally {
      loading.value = false
    }
  }
  watch(() => view().id, load, { immediate: true })

  const finder = usePeopleFinder((words) => (words.length < LEAST ? [] : api.findStaff(words)))
  const here = computed(() => new Set(members.value.map((person) => person.id)))
  /** Found, and not here already. */
  const choices = computed(() => finder.found.rows.filter((person) => !here.value.has(person.id)))

  async function setTo(ids, person, said) {
    if (busy.value) return
    busy.value = person.id
    try {
      const unit = await store.setMembers(view().id, ids)
      members.value = unit.members ?? []
      toast.success(t(`${KEY}.${said}`, { name: localName(person), unit: view().name }))
      if (said === 'placed') finder.reset()
    } catch (error) {
      toast.error(t(structureErrorKey(error)))
    } finally {
      busy.value = ''
    }
  }

  return {
    members,
    loading,
    failed,
    busy,
    load,
    finder,
    choices,
    place: (person) => setTo([...here.value, person.id], person, 'placed'),
    takeOut: (person) =>
      setTo(
        [...here.value].filter((id) => id !== person.id),
        person,
        'takenOut',
      ),
  }
}

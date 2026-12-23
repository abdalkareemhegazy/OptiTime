import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { organizationService as api } from '@/features/organization/api/organization.service'
import { structureErrorKey } from '@/features/organization/lib/structureErrors'
import { keyOf } from '@/features/organization/lib/structureRegister'
import { usePeopleFinder } from '@/features/organization/model/composables/usePeopleFinder'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { localName } from '@/lib/names'

const KEY = 'pages.organization.details.leader'

/**
 * Naming who leads a faculty, department or office, in place: the staff who
 * could, its own people first; a dean or a head standing, or acting until a
 * date; taking the post away once asked; and the post's appointments.
 *
 * @param {() => any} view the row in the register
 */
export function useLeaderDesk(view) {
  const { t } = useI18n()
  const toast = useToast()
  const { store, can } = useStructure()

  const may = computed(() => can[view().kind].appoint.value)
  /** A dean or a head may act until a date; a manager is given no role, so no term. */
  const timed = computed(() => view().kind !== 'unit')

  const state = reactive({ picking: false, removing: false, busy: false, error: '', until: '' })
  const finder = usePeopleFinder((words) => api.candidates(view().kind, view().id, words))

  /* ---- Its appointments ---------------------------------------------------------------------- */

  const history = ref([])
  const reading = reactive({ loading: false, failed: false })

  async function readHistory() {
    const { kind, id } = view()
    reading.loading = true
    reading.failed = false
    try {
      const rows = await api.appointments(kind, id)
      if (view().id === id) history.value = rows
    } catch {
      reading.failed = true
    } finally {
      reading.loading = false
    }
  }

  watch(
    () => keyOf(view()),
    () => {
      Object.assign(state, { picking: false, removing: false, error: '' })
      finder.reset()
      history.value = []
      readHistory()
    },
    { immediate: true },
  )

  /* ---- Naming ---------------------------------------------------------------------------------- */

  function startPicking() {
    Object.assign(state, {
      picking: true,
      removing: false,
      error: '',
      until: view().leader?.endsAt ?? '',
    })
    finder.run()
  }

  async function appoint(person) {
    if (state.busy) return
    const { kind, id, name } = view()
    state.busy = true
    state.error = ''
    try {
      await store.appoint(kind, id, person?.id ?? null, timed.value ? state.until : '')
      toast.success(
        person
          ? t(`${KEY}.named.${kind}`, { name: localName(person), unit: name })
          : t(`${KEY}.removed.${kind}`, { unit: name }),
      )
      Object.assign(state, { picking: false, removing: false })
      readHistory()
    } catch (error) {
      state.error = t(structureErrorKey(error))
    } finally {
      state.busy = false
    }
  }

  return {
    may,
    timed,
    state,
    finder,
    history,
    reading,
    readHistory,
    startPicking,
    stopPicking: () => Object.assign(state, { picking: false, error: '' }),
    askRemove: () => Object.assign(state, { removing: true, picking: false, error: '' }),
    keep: () => (state.removing = false),
    /** The date an acting term ends; none is a standing appointment. */
    setUntil: (ymd) => (state.until = ymd),
    appoint,
  }
}

import { computed, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useShelf } from '@/api/useShelf'
import { schemesService } from '@/features/grading/api/schemes.service'
import { schemeErrorKey } from '@/features/grading/lib/schemeErrors'
import { localName } from '@/lib/names'
import { useAddress } from '@/lib/useAddress'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.gradingSchemes'
/** What the page opens on: the scheme and the part of it shown, in its address. */
const START = { scheme: '', part: 'letters' }
export const PARTS = ['letters', 'codes', 'programs']

/**
 * The grading schemes' page: the schemes, the one open, and what is done to
 * one with a press once it is asked about (made the default, deleted). Every
 * programme may follow any of them, so they are changed by whoever may change
 * them for the whole university.
 */
export function useSchemes() {
  const { t } = useI18n()
  const toast = useToast()
  const auth = useAuthStore()

  const can = {
    create: computed(() => auth.holdsEverywhere('grading_schemes.create')),
    update: computed(() => auth.holdsEverywhere('grading_schemes.update')),
    delete: computed(() => auth.holdsEverywhere('grading_schemes.delete')),
    // Whoever sees the programmes of one college would be led to some they may not open.
    programs: computed(() => auth.holdsEverywhere('programs.view')),
  }

  const schemes = shallowRef([])
  const { initialized, loading, loadError, refresh } = useShelf(
    schemesService.list,
    (rows) => (schemes.value = rows),
  )
  refresh()

  const shown = useAddress(START)
  const open = computed(
    () => schemes.value.find((one) => one.id === shown.scheme) ?? schemes.value[0] ?? null,
  )
  const part = computed({
    get: () => (PARTS.includes(shown.part) ? shown.part : START.part),
    set: (value) => (shown.part = value),
  })
  /** The default is what the page opens on, and needs no saying. */
  function pick(id) {
    shown.scheme = schemes.value[0]?.id === id ? '' : id
  }

  async function saved(row) {
    await refresh()
    pick(row.id)
  }

  /* ---- Asked about, then done -------------------------------------------------------------- */

  /** What is asked: `{ what: 'default'|'delete', scheme }`. */
  const asked = shallowRef(null)
  const busy = ref(false)
  const refusal = ref('')

  function ask(what, scheme) {
    asked.value = { what, scheme }
    refusal.value = ''
  }

  async function confirm() {
    const { what, scheme } = asked.value
    if (busy.value) return
    busy.value = true
    refusal.value = ''
    try {
      await schemesService[what === 'delete' ? 'remove' : 'makeDefault'](scheme.id)
      toast.success(t(`${KEY}.toasts.${what}`, { name: localName(scheme) }))
      asked.value = null
      await refresh()
      pick(what === 'delete' ? schemes.value[0]?.id : scheme.id)
    } catch (error) {
      refusal.value = t(schemeErrorKey(error))
    } finally {
      busy.value = false
    }
  }

  return {
    can,
    schemes,
    initialized,
    loading,
    loadError,
    refresh,
    open,
    part,
    pick,
    saved,
    asked,
    busy,
    refusal,
    ask,
    confirm,
    cancel: () => (asked.value = null),
  }
}

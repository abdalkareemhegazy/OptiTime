import { inject, provide, ref, shallowRef } from 'vue'
import { useToast } from 'vue-toastification'
import { useCustodyPapers } from '@/features/equipment/model/composables/useCustodyPapers'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useRefusal } from '@/features/equipment/model/composables/useRefusal'

const DESK = Symbol.for('equipment desk')

/** What has a window of its own, as the page gives it: the file, deleting, the labels, a receipt, a stock-take begun. */
export const useEquipmentDesk = () => inject(DESK)

/**
 * The windows of the page: the file a kind or a unit is written in, units
 * deleted once asked, the labels of some units and the receipt of what is
 * lent, for printing, and a stock-take being begun.
 */
export function provideEquipmentDesk({ register, editor }) {
  const { counted } = useEquipmentWords()
  const toast = useToast()
  const sayRefusal = useRefusal()
  const { store, shown, openView, turnTo } = register

  /* ---- Deleted, once asked ------------------------------------------------------------------ */

  const pending = shallowRef(null)
  const busy = ref(false)
  const refusal = ref('')

  function askDelete(units) {
    pending.value = units
    refusal.value = ''
  }

  async function confirmDelete() {
    const units = pending.value
    if (!units || busy.value) return
    busy.value = true
    refusal.value = ''
    try {
      await store.remove(units.map((unit) => unit.id))
      toast.success(counted('pages.equipment.delete.done', units.length, {}, { tag: units[0].tag }))
      pending.value = null
      // What was open beside the page went with them: the unit, or the last of its kind.
      if (!openView.value) shown.open = ''
    } catch (error) {
      refusal.value = sayRefusal(error, 'delete')
    } finally {
      busy.value = false
    }
  }

  /* ---- Their labels ------------------------------------------------------------------------- */

  const labelled = shallowRef(null)

  /* ---- A stock-take begun, from the head, a building or where they are listed ---------------- */

  /** What it is begun with, as its form reads it; none while none is. */
  const counting = shallowRef(null)
  function startCount(preset = {}) {
    turnTo('counts')
    shown.at = ''
    counting.value = preset
  }

  const desk = {
    editor,
    pending,
    busy,
    refusal,
    askDelete,
    confirmDelete,
    cancelDelete: () => (pending.value = null),
    labelled,
    printLabels: (units) => (labelled.value = units),
    closeLabels: () => (labelled.value = null),
    papers: useCustodyPapers(),
    counting,
    startCount,
  }
  provide(DESK, desk)
  return desk
}

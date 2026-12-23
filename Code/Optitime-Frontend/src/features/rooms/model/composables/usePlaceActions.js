import { inject, provide, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { placeErrorKey } from '@/features/rooms/lib/placeErrors'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.roomsManagement'
const DESK = Symbol.for('places desk')
/** What the server says when something still stands on what is deleted. */
const HOLDING = ['has_dependents', 'ORG_HAS_DEPENDENTS']

/** What a row's details may do, as the page gives it: these actions, and its file. */
export const usePlacesDesk = () => inject(DESK)
export const providePlacesDesk = (desk) => provide(DESK, desk)

/** What opening or closing one sends: a room's own status, a place's being open. */
const OPENING = {
  room: (isOpen) => ({ status: isOpen ? 'available' : 'unavailable' }),
  campus: (isOpen) => ({ is_active: isOpen }),
  building: (isOpen) => ({ is_active: isOpen }),
}

/**
 * Taking a room out of service or a place out of use and back, moving a room
 * or a building to where it stands, a floor more or less, and deleting one,
 * each saying how it went.
 */
export function usePlaceActions({ store, shown }) {
  const { t } = useI18n()
  const counted = useCounted()
  const toast = useToast()

  /** The row something is being done to, as `kind:id`. */
  const busy = ref('')

  async function act(view, body, said) {
    if (busy.value) return false
    busy.value = keyOf(view)
    try {
      await store.save(view.kind, view.id, body)
      toast.success(said)
      return true
    } catch (error) {
      toast.error(t(placeErrorKey(error)))
      return false
    } finally {
      busy.value = ''
    }
  }

  const setOpen = (view, isOpen) =>
    act(
      view,
      OPENING[view.kind](isOpen),
      t(`${KEY}.toasts.${isOpen ? 'opened' : 'closed'}.${view.kind}`, { name: view.name }),
    )

  /** A room put in a building or on another of its floors, or a building on another campus; `place` is said, empty when a room is in none. */
  const move = (view, body, place) =>
    act(
      view,
      body,
      t(`${KEY}.toasts.${place ? `moved.${view.kind}` : 'unplaced'}`, { name: view.name, place }),
    )

  const setFloors = (building, count) =>
    act(
      building,
      { floors_count: count },
      t(`${KEY}.toasts.floors`, { name: building.name, floors: counted(`${KEY}.floors`, count) }),
    )

  /* ---- Deleted, once asked ----------------------------------------------------------------- */

  const pending = shallowRef(null)
  const deleteError = ref('')
  /** The server found it holds what the page did not know of: lectures of another timetable. */
  const refused = ref(false)

  function askDelete(view) {
    pending.value = view
    deleteError.value = ''
    refused.value = false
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
      deleteError.value = t(placeErrorKey(error, 'delete'))
      refused.value = HOLDING.includes(error?.code)
      // Something came to it since the page was read.
      store.refresh()
    } finally {
      busy.value = ''
    }
  }

  /** What cannot be deleted is closed, or taken out of service, instead. */
  async function closeInstead() {
    if (await setOpen(pending.value, false)) pending.value = null
  }

  return {
    busy,
    setOpen,
    move,
    setFloors,
    pending,
    deleteError,
    refused,
    askDelete,
    cancelDelete: () => (pending.value = null),
    confirmDelete,
    closeInstead,
  }
}

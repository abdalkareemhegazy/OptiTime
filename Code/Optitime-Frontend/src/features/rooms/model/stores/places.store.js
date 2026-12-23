import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { placesService as api } from '@/features/rooms/api/places.service'

const NOTHING = { campuses: [], buildings: [], faculties: [], rooms: [], features: [], week: {} }

/**
 * The rooms page as it reads it: the campuses, the buildings on them and
 * what they house, every room with how much of the week it carries, the
 * faculties a room may be for, the features a room may offer, and the
 * teaching week. Whatever is changed here is read again, so the counts and
 * the states stay true.
 */
export const usePlacesStore = defineStore('places', () => {
  const held = Object.fromEntries(
    Object.keys(NOTHING).map((key) => [key, shallowRef(NOTHING[key])]),
  )

  const shelf = useShelf(
    api.getRegister,
    (answer) =>
      Object.keys(NOTHING).forEach((key) => (held[key].value = answer[key] ?? NOTHING[key])),
    NOTHING,
  )

  /** Each of these throws what the API refused, for the caller to say. */
  async function then(asking) {
    const made = await asking
    await shelf.refresh()
    return made
  }

  return {
    ...held,
    ...shelf,
    save: (kind, id, body) => then(api.save(kind, id, body)),
    remove: (kind, id) => then(api.remove(kind, id)),
  }
})

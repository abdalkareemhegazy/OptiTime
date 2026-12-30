import { computed } from 'vue'
import { roomKey, siteOf, storesOf } from '@/features/equipment/lib/equipmentSite'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'

/**
 * The ground the equipment stands on, for whatever is drawn on it: the
 * buildings with their rooms, a store for each owner, and what a place is
 * called by its key.
 */
export function useEquipmentSite() {
  const { rooms, kinds, buildings, campuses, faculties } = useEquipment()
  const { locale, store, placeIn } = useEquipmentWords()

  const site = computed(() =>
    siteOf({
      rooms: rooms.value,
      buildings: buildings.value,
      campuses: campuses.value,
      faculties: faculties.value,
      locale: locale.value,
    }),
  )
  const stores = computed(() =>
    storesOf({ kinds: kinds.value, faculties: faculties.value }).map((one) => ({
      ...one,
      name: store(one.faculty),
    })),
  )

  /** The building of an id, with its campus. */
  function houseOf(id) {
    for (const { campus, houses } of site.value.plots) {
      const found = houses.find(({ place }) => place.id === id)
      if (found) return { ...found, campus }
    }
    return null
  }

  const roomsByKey = computed(() => new Map(rooms.value.map((room) => [roomKey(room.id), room])))
  /** A room or a store by its key; nothing when it is not there any more. */
  function placeOf(key) {
    const room = roomsByKey.value.get(key)
    if (room) {
      const { code, name } = room
      return {
        key,
        room,
        icon: 'bi bi-door-open',
        name: name || code,
        code,
        under: placeIn({ room }),
      }
    }
    const one = stores.value.find((some) => some.key === key)
    return one ? { ...one, room: null, icon: 'bi bi-archive', code: '', under: '' } : null
  }

  return { site, stores, houseOf, placeOf }
}

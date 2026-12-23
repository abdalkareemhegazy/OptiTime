import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { organizationService as api } from '@/features/organization/api/organization.service'

const NOTHING = { faculties: [], units: [], buildings: [], duties: {} }

/**
 * The organisational structure as its page reads it: the faculties with their
 * departments, the administrative units, who leads each, the buildings they
 * may be housed in, and what a dean and a head may do. Whatever is changed
 * here is read again, so the counts and the leaders stay true.
 */
export const useStructureStore = defineStore('structure', () => {
  const faculties = shallowRef([])
  const units = shallowRef([])
  const buildings = shallowRef([])
  const duties = shallowRef({})

  const shelf = useShelf(
    api.getRegister,
    (answer) => {
      faculties.value = answer.faculties
      units.value = answer.units
      buildings.value = answer.buildings
      duties.value = answer.duties
    },
    NOTHING,
  )

  /** Each of these throws what the API refused, for the caller to say. */
  async function then(asking) {
    const made = await asking
    await shelf.refresh()
    return made
  }

  return {
    faculties,
    units,
    buildings,
    duties,
    ...shelf,
    save: (kind, id, body) => then(api.save(kind, id, body)),
    remove: (kind, id) => then(api.remove(kind, id)),
    appoint: (kind, id, userId, endsAt) => then(api.appoint(kind, id, userId, endsAt)),
    setMembers: (id, userIds) => then(api.setMembers(id, userIds)),
  }
})

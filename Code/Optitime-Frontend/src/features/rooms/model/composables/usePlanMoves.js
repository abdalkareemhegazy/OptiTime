import { nextTick, ref, shallowRef } from 'vue'
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import { lessMotion } from '@/lib/motion/lessMotion'
import { usePlanCarry } from '@/lib/plan/usePlanCarry'

/** A room or a building flying from where it was to where it is put. */
const FLIGHT = { duration: 520, easing: 'cubic-bezier(0.32, 0.72, 0, 1)' }

/** A campus, as the place a building is put on; a floor, which takes rooms, has a key of its own (floorKey). */
export const campusKey = (campus) => `campus:${campus.id}`

/**
 * Rooms and buildings moved on the drawing: carried by the hand to another
 * floor or campus, or picked up with one press and put down with another,
 * which is how a finger and the keyboard do it. A room is where it was put at
 * once, and goes back if the server refuses it.
 *
 * @param {{ root: any, spots: any, marked: any, desk: any, placeOf: (id: string) => any, mayMove: (view: any) => boolean }} on
 *   `root` is the drawing, `spots` where each room just moved is until the register says so
 */
export function usePlanMoves({ root, spots, marked, desk, placeOf, mayMove }) {
  const { spot } = useRoomWords()

  /** Picked up with a press, and waiting for the press that puts it down. */
  const moving = shallowRef(null)
  const { carried, point, over, carry, letGoOf } = usePlanCarry({
    root,
    landing,
    may: (view) => !view.drawn && mayMove(view),
    put: (view, to, from) => put(view, to, from),
  })
  /** The last room moved and where it stood before, for it to be put back. */
  const before = shallowRef(null)

  /* ---- What a place takes -------------------------------------------------------------------------- */

  /** Where a place puts a thing; nothing when it does not take it, and nothing new goes into what is closed. */
  function landing(view, key) {
    const [kind, id, level] = key.split(':')
    const place = placeOf(id)
    if (!place) return null
    if (view.kind === 'building') {
      return kind === 'campus' && place.isOpen && id !== view.above?.id ? { campus: place } : null
    }
    const to = { house: place, floor: Number(level) }
    if (kind !== 'floor' || !Number.isInteger(to.floor)) return null
    return (id === view.branch ? to.floor !== view.floor : place.isOpen) ? to : null
  }
  const takes = (key) => {
    const view = carried.value?.view ?? moving.value
    return Boolean(view && landing(view, key))
  }

  /* ---- Where a thing is seen, and its way to another place ------------------------------------------- */

  /** The room on its way, so it is not seen at both ends of it. */
  const travels = ref('')
  const seenAs = ({ kind, id }) =>
    root.value?.querySelector(`[data-${kind === 'room' ? 'room' : 'front'}="${id}"]`) ?? null
  const boxOf = (view) => seenAs(view)?.getBoundingClientRect() ?? null

  async function fly(view, from) {
    await nextTick()
    const to = boxOf(view)
    if (!from || !to || lessMotion()) return
    const away = `translate(${from.left - to.left}px, ${from.top - to.top}px)`
    await seenAs(view)
      .animate([{ transform: away }, { transform: 'none' }], FLIGHT)
      .finished.catch(() => {})
  }

  /** A room stands at a spot until the register says so too; without one, where the register has it. */
  async function stand(room, spot, from) {
    const next = new Map(spots.value)
    if (spot) next.set(room.id, spot)
    else next.delete(room.id)
    travels.value = room.id
    spots.value = next
    await fly(room, from)
    if (travels.value === room.id) travels.value = ''
  }

  /* ---- Put down ------------------------------------------------------------------------------------- */

  async function moveRoom(room, { house, floor }, from) {
    const branch = house?.id ?? NO_BUILDING
    if (desk.busy.value || (branch === room.branch && floor === room.floor)) return
    const was = { house: placeOf(room.branch), floor: room.floor }
    stand(room, { branch, floor }, from)
    const done = await desk.move(
      room,
      { building_id: house?.id ?? null, floor },
      house ? spot(house, floor, room.branch) : '',
    )
    const now = boxOf(room)
    stand(room, null, done ? null : now)
    if (!done) return
    before.value = { id: room.id, ...was }
    // Put into a building seen from outside, it is out of sight.
    marked.value = now ? room.id : ''
  }

  async function moveHouse(house, { campus }, from) {
    if (await desk.move(house, { campus_id: campus.id }, campus.name)) fly(house, from)
  }

  /** @param {DOMRect} [from] where it is seen, when the hand has carried it there */
  function put(view, to, from = boxOf(view)) {
    moving.value = null
    return view.kind === 'room' ? moveRoom(view, to, from) : moveHouse(view, to, from)
  }

  /** What was picked up is put on the place pressed. */
  function putDown(key) {
    const to = moving.value && landing(moving.value, key)
    if (to) put(moving.value, to)
  }

  /** Back where it stood before it was last moved. */
  function putBack(room) {
    const { house, floor } = before.value
    before.value = null
    return put(room, { house, floor })
  }

  /** Nothing comes of what is in the hand, or picked up; tells whether anything was. */
  function cancel() {
    const held = letGoOf()
    const busy = held || Boolean(moving.value)
    moving.value = null
    return busy
  }

  return { moving, takes, putDown, before, putBack, travels, carried, point, over, carry, cancel }
}

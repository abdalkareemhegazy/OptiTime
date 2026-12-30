import { computed, shallowRef } from 'vue'
import { ACTS, sortedFor } from '@/features/equipment/lib/unitActs'
import { usePlanCarry } from '@/lib/plan/usePlanCarry'

/**
 * Units moved on the drawing: carried by the hand to another place, or
 * picked up with one press and put down with another. Where they are put,
 * how many go is asked before anything is done, and what was done is put
 * back with one press.
 *
 * @param {{ root: any, can: any, store: any, placeOf: (key: string) => any, stand: (key: string) => void }} on
 *   `placeOf` is a place by its key, `stand` chooses the one they were put in
 */
export function useEquipmentMoves({ root, can, store, placeOf, stand }) {
  /** Picked up with a press, and waiting for the press that puts them down. */
  const moving = shallowRef(null)
  /** Put down, and waiting for how many of them go. */
  const asked = shallowRef(null)
  /** The last ones moved and where they were before. */
  const before = shallowRef(null)

  /** Some of what is in a place, to go together: those that may, and why the others stay. */
  const batchOf = (units, from) => ({ ...sortedFor('move', units), from })

  /** The place a key names, when it takes them: any room, and only their owner's store. */
  function landing({ units, from }, key) {
    const place = key === from ? null : placeOf(key)
    if (!place) return null
    return place.room || units.every((unit) => unit.kind.owner === place.owner) ? place : null
  }

  function ask(batch, to) {
    moving.value = null
    asked.value = { batch, to }
  }

  const { carried, point, over, carry, letGoOf } = usePlanCarry({
    root,
    landing,
    may: ({ units }) => can[ACTS.move.may].value && units.length > 0,
    put: ask,
  })
  /** The place lit: the one under the hand, or the one units were put down in while it is asked how many. */
  const lit = computed(() => over.value || (asked.value?.to.key ?? ''))
  function takes(key) {
    const batch = carried.value?.view ?? moving.value
    return Boolean(batch && landing(batch, key))
  }

  function pickUp(batch) {
    asked.value = null
    moving.value = batch
  }
  function putDown(key) {
    const to = moving.value && landing(moving.value, key)
    if (to) ask(moving.value, to)
  }

  /** Moved, once it was said how many. Throws what the server refused. */
  async function send(ids, note) {
    const { batch, to } = asked.value
    await store.changeMany(ids, { room_id: to.room?.id ?? null }, note)
    before.value = { ids, at: to.key, from: batch.from }
  }
  function sent() {
    const { to } = asked.value
    asked.value = null
    stand(to.key)
  }

  /** Back where the last ones were. */
  async function putBack() {
    const { ids, from } = before.value
    await store.changeMany(ids, { room_id: placeOf(from)?.room?.id ?? null })
    before.value = null
    stand(from)
  }

  /** Nothing comes of what is in the hand, picked up or asked; tells whether anything was. */
  function cancel() {
    const held = letGoOf()
    const busy = held || Boolean(moving.value || asked.value)
    moving.value = null
    asked.value = null
    return busy
  }

  return {
    batchOf,
    carried,
    point,
    over: lit,
    carry,
    moving,
    takes,
    pickUp,
    putDown,
    asked,
    send,
    sent,
    before,
    putBack,
    cancel,
  }
}

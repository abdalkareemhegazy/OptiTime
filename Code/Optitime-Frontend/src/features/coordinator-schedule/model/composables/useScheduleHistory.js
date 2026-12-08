import { computed, ref } from 'vue'

const LIMIT = 100

/**
 * Undo/redo for moves on the board, whether made by hand or by the automatic
 * repair. Each entry is `{ id, from: placement, to: placement }`, where a
 * placement is `{ day, start, room_id }`; `apply(id, placement)` performs the
 * move and returns whether it succeeded.
 */
export function useScheduleHistory(apply) {
  const past = ref([])
  const future = ref([])

  const canUndo = computed(() => past.value.length > 0)
  const canRedo = computed(() => future.value.length > 0)

  function record(entry) {
    past.value = [...past.value, entry].slice(-LIMIT)
    future.value = []
  }

  function undo() {
    const entry = past.value[past.value.length - 1]
    if (!entry || !apply(entry.id, entry.from)) return null
    past.value = past.value.slice(0, -1)
    future.value = [...future.value, entry]
    return entry
  }

  function redo() {
    const entry = future.value[future.value.length - 1]
    if (!entry || !apply(entry.id, entry.to)) return null
    future.value = future.value.slice(0, -1)
    past.value = [...past.value, entry]
    return entry
  }

  function clear() {
    past.value = []
    future.value = []
  }

  return { canUndo, canRedo, record, undo, redo, clear }
}

import { computed, ref } from 'vue'

const LIMIT = 100

/**
 * Undo/redo for changes on the board, whether made by hand or by the automatic
 * repair. Each entry is `{ id, from, to }`, where each side holds what changed
 * of the lecture — `{ day, start, room_id }` for a move, and its end, its
 * weeks or its lock for the other changes (Phase 6, step 6);
 * `apply(id, fields)` sets them and returns whether it succeeded. An entry
 * may also be `{ moves: [{ id, from, to }, …] }`, several lectures changed in
 * one step (a swap, Phase 6, step 8): undone last first, redone in order.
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

  /** Applies one side of an entry, each lecture of it, in the order that side needs. */
  function applySide(entry, side) {
    const steps = entry.moves ?? [entry]
    const ordered = side === 'from' ? [...steps].reverse() : steps
    return ordered.every((step) => apply(step.id, step[side]))
  }

  function undo() {
    const entry = past.value[past.value.length - 1]
    if (!entry || !applySide(entry, 'from')) return null
    past.value = past.value.slice(0, -1)
    future.value = [...future.value, entry]
    return entry
  }

  function redo() {
    const entry = future.value[future.value.length - 1]
    if (!entry || !applySide(entry, 'to')) return null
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

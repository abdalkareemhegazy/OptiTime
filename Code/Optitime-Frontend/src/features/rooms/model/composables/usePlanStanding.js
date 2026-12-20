import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { siteOf } from '@/features/rooms/lib/plan'
import { iconForType } from '@/features/rooms/lib/roomDirectory'
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { localName } from '@/lib/names'
import { HOUSE_TINT } from '@/lib/plan/building'

/** What is not kept yet, among the ids of what is. */
const NEW = 'new'

/** The rows with the one being drawn among them: over itself as it is kept, or after the others. */
function withDrawn(rows, drawn) {
  if (!drawn) return rows
  return rows.some((row) => row.id === drawn.id)
    ? rows.map((row) => (row.id === drawn.id ? { ...row, ...drawn } : row))
    : [...rows, drawn]
}

/**
 * What stands where on the drawing: as the register has it, a room where it
 * was just put until the register says so, and whatever is being drawn as far
 * as it has come.
 *
 * @param {{ places: any, rooms: any, editor: any, spots: any }} from `spots` is where each room just moved is
 */
export function usePlanStanding({ places, rooms, editor, spots }) {
  const { t } = useI18n()

  /** What every kind being drawn says of itself; a new one is in order, and holds nothing yet. */
  const drawn = computed(() => {
    if (!editor.onPlan) return null
    const { kind, draft, saved } = editor
    return {
      id: saved?.id ?? NEW,
      kind,
      code: draft.code,
      name: localName({ ...draft, code: '' }) || t(`pages.roomsManagement.new.${kind}`),
      drawn: true,
      ...(saved ? {} : { state: 'ready', isOpen: true, lacks: [], houses: [], tint: HOUSE_TINT }),
    }
  })

  const drawnRoom = computed(() => {
    if (drawn.value?.kind !== 'room') return null
    const { draft } = editor
    return {
      ...drawn.value,
      type: draft.type,
      icon: iconForType(draft.type),
      capacity: Number(draft.capacity) || 0,
      branch: draft.building_id || NO_BUILDING,
      floor: draft.floor === '' ? null : draft.floor,
    }
  })

  const drawnPlace = computed(() => {
    if (!drawn.value || drawn.value.kind === 'room') return null
    const { draft, saved } = editor
    const above = places.value.find((place) => place.id === draft.campus_id)?.row ?? null
    return {
      ...drawn.value,
      above,
      row: {
        rooms_count: 0,
        buildings_count: 0,
        seats: 0,
        ...saved,
        floors_count: Number(draft.floors_count) || 1,
      },
    }
  })

  const stoodRooms = computed(() => {
    const at = spots.value
    const moved = at.size
      ? rooms.value.map((room) => (at.has(room.id) ? { ...room, ...at.get(room.id) } : room))
      : rooms.value
    return withDrawn(moved, drawnRoom.value)
  })
  const stoodPlaces = computed(() => withDrawn(places.value, drawnPlace.value))

  return { rooms: stoodRooms, site: computed(() => siteOf(stoodPlaces.value, stoodRooms.value)) }
}

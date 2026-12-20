/** The campuses, the buildings on them and the rooms in them, as the drawing stands them. */
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { apart, byCode } from '@/lib/plan/building'

/**
 * Each campus with its buildings, each building with its rooms by code, and
 * the rooms that are in none.
 */
export function siteOf(places, rooms) {
  const inside = apart([...rooms].sort(byCode), (room) => room.branch)
  const fronts = apart(
    places.filter((place) => place.kind === 'building'),
    (place) => place.above?.id,
  )
  return {
    plots: places
      .filter((place) => place.kind === 'campus')
      .map((campus) => ({
        campus,
        houses: (fronts.get(campus.id) ?? []).map((place) => ({
          place,
          rooms: inside.get(place.id) ?? [],
        })),
      })),
    loose: inside.get(NO_BUILDING) ?? [],
  }
}

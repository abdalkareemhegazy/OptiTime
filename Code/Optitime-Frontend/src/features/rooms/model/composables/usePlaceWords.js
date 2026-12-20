import { useI18n } from 'vue-i18n'
import { listFormat } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.roomsManagement'
/** The names a line says of whom a building houses, before it counts the rest. */
const NAMED = 2

/** A campus's or a building's values in words, the same wherever it is shown. */
export function usePlaceWords() {
  const { t, locale } = useI18n()
  const counted = useCounted()

  /** A campus counts its buildings; a building says whom it houses, or how high it is. */
  function under(view) {
    if (view.kind === 'campus') {
      return counted(`${KEY}.buildings`, view.row.buildings_count, { zero: true })
    }
    const names = view.houses.map((house) => localName(house))
    if (!names.length) return counted(`${KEY}.floors`, view.row.floors_count)
    const said =
      names.length > NAMED + 1
        ? [...names.slice(0, NAMED), counted(`${KEY}.others`, names.length - NAMED)]
        : names
    return t(`${KEY}.houses`, { names: listFormat(locale.value).format(said) })
  }

  const rooms = (view) => counted(`${KEY}.shown.rooms`, view.row.rooms_count, { zero: true })
  const seats = (view) => counted(`${KEY}.seats`, view.row.seats, { zero: true })
  /** The rooms of a building out of service on their own account. */
  const offline = (view) =>
    view.row.offline_rooms_count ? counted(`${KEY}.offline`, view.row.offline_rooms_count) : ''

  return { t, counted, under, rooms, seats, offline }
}

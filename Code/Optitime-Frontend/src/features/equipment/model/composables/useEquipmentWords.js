import { useI18n } from 'vue-i18n'
import { STATES } from '@/features/equipment/lib/equipment'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import { daysFromTo, toYmd } from '@/lib/clock'
import { factLine, inOrder, longDate, number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.equipment'

/**
 * What is said of a unit, a kind and where they are, the same wherever it is
 * said: in the lists, on the drawing and in their details.
 */
export function useEquipmentWords() {
  const { t, locale } = useI18n()
  const counted = useCounted()
  const { floor } = useRoomWords()

  /** «13 جهازًا»; with none, «لا أجهزة». */
  const devices = (count) => counted(`${KEY}.devices`, count, { zero: true })
  const roomsOf = (count) => counted(`${KEY}.inRooms`, count)

  /** Whose it is, and the store it is kept in when it is in no room: its owner's. */
  const owner = (kind) => localName(kind.faculty) || t(`${KEY}.owner.shared`)
  const store = (faculty) =>
    faculty ? t(`${KEY}.store.of`, { name: localName(faculty) }) : t(`${KEY}.store.central`)

  const room = (one) => (one.name && one.name !== one.code ? `${one.code} · ${one.name}` : one.code)
  /** Where a unit is, and what that is in. */
  const place = (unit) => (unit.room ? room(unit.room) : store(unit.kind.faculty))
  const placeIn = (unit) =>
    unit.room ? factLine([localName(unit.room.building), floor(unit.room.floor)]) : ''

  const status = (unit) => t(`${KEY}.statuses.${unit.status}`)

  /** When what is lent comes back: late by so many days, on its day, or when it is asked for. */
  function due({ due_on: on, overdue }) {
    if (!on) return t(`${KEY}.due.none`)
    if (!overdue) return t(`${KEY}.due.on`, { date: longDate(on) })
    return counted(`${KEY}.due.late`, daysFromTo(on, toYmd()) - 1)
  }
  /** The same beside its day: how long is left until it. */
  const dueIn = ({ due_on: on, overdue }) =>
    on && !overdue
      ? counted(`${KEY}.mine.left`, daysFromTo(toYmd(), on) - 1, { zero: true })
      : due({ due_on: on, overdue })

  /** How long the maker answers for it. */
  const warranty = ({ until }) => (until ? longDate(until) : '')
  function warrantyLeft({ warranty: how, until }) {
    if (how === 'none') return t(`${KEY}.warranty.none`)
    if (how === 'soon')
      return counted(`${KEY}.warranty.left`, daysFromTo(toYmd(), until) - 1, { zero: true })
    return how === 'expired' ? t(`${KEY}.warranty.expired`) : ''
  }

  /** What its units are: the device, and how many others there are of the kind. */
  function made({ devices: names, altName }) {
    if (names.length < 2) return names[0] ?? altName
    return factLine([names[0], counted(`${KEY}.otherDevices`, names.length - 1)])
  }

  const price = (value, currency) =>
    t(`${KEY}.price`, { amount: number(value, 0), currency: t(`${KEY}.currencies.${currency}`) })

  /** Units taken together: one kind by its name, several by how many there are. */
  function batchName({ units }) {
    const [{ kind }] = units
    const same = units.every((unit) => unit.kind.id === kind.id)
    return factLine([same && kind.name, devices(units.length)])
  }

  /** What some rooms hold: «89 جهازًا · في 12 قاعة». */
  const spreadOf = ({ units, rooms }) => factLine([devices(units), rooms && roomsOf(rooms)])

  /** Where a kind's units are: how many rooms have some, and how many are in the store. */
  const spread = ({ rooms, stored }) =>
    factLine([rooms && roomsOf(rooms), stored && counted(`${KEY}.stored`, stored)])

  /** The states a kind's units are in, but for those that work; when they all do, that. */
  const condition = ({ states, count }) =>
    states.works === count
      ? t(`${KEY}.allWork`)
      : STATES.filter((state) => state !== 'works' && states[state])
          .map((state) => counted(`${KEY}.some.${state}`, states[state]))
          .join(' · ')

  /** What a group of the list is headed by, and what stands beside it. */
  const heading = (group) =>
    ({
      all: () => t(`${KEY}.allOf.${group.key}`),
      category: () => t(`${KEY}.categories.${group.key}`),
      kind: () => group.kind.name,
      holder: () => group.loan.name,
      nobody: () => t(`${KEY}.nobody`),
      store: () => store(group.faculty),
      building: () => localName(group.building) || t(`${KEY}.noBuilding`),
    })[group.as]()
  const beside = (group) =>
    ({
      kind: () => owner(group.kind),
      holder: () => inOrder(group.loan.number || group.loan.contact),
      building: () => localName(group.campus),
    })[group.as]?.() ?? ''

  /** A heading's colour: that of the college it is of, where it is of one. */
  const tintOf = ({ faculty, kind }) => (faculty ?? kind?.faculty)?.color || 'var(--ot-brand-700)'

  return {
    t,
    locale,
    counted,
    floor,
    devices,
    made,
    owner,
    store,
    room,
    place,
    placeIn,
    status,
    due,
    dueIn,
    warranty,
    warrantyLeft,
    price,
    batchName,
    spreadOf,
    spread,
    condition,
    heading,
    beside,
    tintOf,
  }
}

import { useI18n } from 'vue-i18n'
import { factLine, number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.roomsManagement'

/**
 * A room's values in words, the same wherever it is shown: its kind and
 * floor, whose it is, its seats, and how much of the week it carries, or why
 * it carries none.
 */
export function useRoomWords() {
  const { t } = useI18n()
  const counted = useCounted()

  /** «الطابق الأرضي»، «الطابق 2»، «القبو 1»; nothing when it was never said. */
  const floor = (at) =>
    at === null
      ? ''
      : at === 0
        ? t(`${KEY}.floor.ground`)
        : t(`${KEY}.floor.${at < 0 ? 'below' : 'above'}`, { count: number(Math.abs(at)) })

  /** Where a room would stand, said from the building it is in: its floor, and another building by its name. */
  const spot = (house, at, from = '') =>
    factLine([house.id !== from || at === null ? house.name : '', floor(at)])

  const kind = (view) => factLine([t(`${KEY}.types.${view.type}`), floor(view.floor)])

  /** What a group of the list is headed by, and what its rows say under their names: their building too, when they are of them all. */
  const heading = (group) =>
    group.across ? t(`${KEY}.allBuildings`) : (group.place?.name ?? t(`${KEY}.noBuilding`))
  const under = (view, group) => factLine([kind(view), group.across && localName(view.building)])

  /** The department first in line for it, its faculty, or every faculty. */
  const owner = (view) =>
    localName(view.department) || localName(view.faculty) || t(`${KEY}.owner.shared`)

  const seats = (view) => counted(`${KEY}.seats`, view.capacity)
  const exam = (view) => t(`${KEY}.exam`, { count: number(view.examCapacity) })

  /** How much of the week it carries; one off the week says why. */
  const week = (view) =>
    view.use
      ? t(`${KEY}.week.share`, { percent: number(view.percent) })
      : t(`${KEY}.week.${view.closedBy ? 'closed' : 'aside'}`)

  /** What is left of its week, or that nothing is placed in it yet. */
  const left = (view) =>
    !view.use
      ? ''
      : view.use === 'none'
        ? t(`${KEY}.week.empty`)
        : counted(`${KEY}.week.free`, Math.round(view.freeHours), { zero: true })

  return { t, counted, floor, spot, kind, heading, under, owner, seats, exam, week, left }
}

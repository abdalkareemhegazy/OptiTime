/**
 * A new room among its neighbours: the next number on its floor, a name that
 * goes on as theirs do, and the kind and seats most of them have. All of it
 * a suggestion, to be written over.
 */
import { westernDigits } from '@/lib/digits'
import { compareCodes } from '@/lib/formats'
import { text } from '@/lib/names'

const SEATS = 30
/** A name that ends in a number: «قاعة المعلوماتية 311»، «مختبر البرمجة 15». */
const NUMBERED = /^(.*?)\s*(\d+)$/
const partsOf = (name) => NUMBERED.exec(westernDigits(name))

const two = (count) => String(count).padStart(2, '0')
/** What a floor's numbers begin with: 3 on the third, 0 on the ground, B1 in the first basement. */
const stemOf = (floor) => (floor < 0 ? `B${-floor}` : String(floor))

/** The commonest of them, the earliest of two as common. */
function mostOf(values) {
  const counts = new Map()
  for (const value of values) counts.set(value, (counts.get(value) ?? 0) + 1)
  return [...counts].reduce((most, one) => (one[1] > (most?.[1] ?? 0) ? one : most), null)?.[0]
}

/** The next free number on a floor, after the highest its codes have: 312 after INF-311. */
function nextNumber(prefix, floor, rooms, taken) {
  const start = `${prefix}${stemOf(floor)}`
  const counted = rooms
    .filter((room) => text(room.code).startsWith(start))
    .map((room) => text(room.code).slice(start.length))
    .filter((rest) => /^\d{2}$/.test(rest))
  let count = Math.max(0, ...counted.map(Number)) + 1
  while (taken.has(`${start}${two(count)}`)) count += 1
  return `${stemOf(floor)}${two(count)}`
}

/**
 * A name after another's: where that one says its room's own number, the new
 * room's; where it is one of a series, the next of it in the building.
 */
function nameAfter(name, { own, number, among }) {
  const [, stem, held] = partsOf(name) ?? [null, name, '']
  if (held && held === own) return text(`${stem} ${number}`)
  const series = among.map(partsOf).filter((found) => found?.[1] === stem)
  return text(`${stem} ${Math.max(1, ...series.map((found) => Number(found[2]))) + 1}`)
}

/**
 * @param {{
 *   building: { id: string, code: string },
 *   floor: number,
 *   rooms: any[],
 *   taken: Set<string>,
 *   called: (type: string) => { ar: string, en: string },
 * }} where `rooms` are all there are, and `called` says what a kind is called
 *   in either language, for the first of its kind in the building
 * @param {{ type?: string, like?: any }} [as] its kind when it is chosen, or the room it is like
 */
export function roomOn({ building, floor, rooms, taken, called }, { type = '', like = null } = {}) {
  const own = rooms
    .filter((room) => room.building_id === building.id)
    .sort((a, b) => compareCodes(a.code, b.code))
  const here = own.filter((room) => room.floor === floor)
  const kind =
    like?.type ||
    type ||
    mostOf(here.map((room) => room.type)) ||
    mostOf(own.map((room) => room.type)) ||
    'classroom'

  const same = [here, own].map((some) => some.filter((room) => room.type === kind))
  const model = like ?? same[0].at(-1) ?? same[1].at(-1) ?? null
  const prefix = `${text(building.code)}-`
  const number = nextNumber(prefix, floor, here, taken)
  const named = (field, language) =>
    model
      ? nameAfter(text(model[field]), {
          own: text(model.code).slice(prefix.length),
          number,
          among: own.map((room) => text(room[field])),
        })
      : `${called(kind)[language]} ${number}`

  return {
    building_id: building.id,
    floor,
    type: kind,
    code: `${prefix}${number}`,
    name_ar: named('name_ar', 'ar'),
    name_en: named('name_en', 'en'),
    capacity:
      like?.capacity ??
      mostOf((same[0].length ? same[0] : same[1]).map((room) => room.capacity)) ??
      SEATS,
  }
}

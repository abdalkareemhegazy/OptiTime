/**
 * What may be done to units, wherever they are chosen: whose permission each
 * act takes, and what keeps a unit from it. Of several units an act is done
 * to those it may be, and the others stay as they are, said with why.
 */
import { tally } from '@/lib/narrowing'

const lent = (unit) => (unit.loan ? 'lent' : '')
const here = (unit) => (unit.loan ? '' : 'here')
const gone = (unit) => (unit.inService ? '' : 'retired')

/**
 * In the order they are offered. `keeps` says what keeps a unit from it, or
 * nothing; one done to `several` is offered only of more than one, whose own
 * file does it for one. A `rare` one stands apart from the others.
 */
export const ACTS = {
  takeBack: {
    icon: 'bi bi-box-arrow-in-down',
    may: 'lend',
    keeps: here,
  },
  extend: {
    icon: 'bi bi-calendar-plus',
    may: 'lend',
    keeps: here,
  },
  transfer: {
    icon: 'bi bi-arrow-left-right',
    may: 'lend',
    // One under repair is nobody's to hand over until it is mended.
    keeps: (unit) => here(unit) || (unit.held ? 'held' : ''),
  },
  lend: {
    icon: 'bi bi-person-plus',
    may: 'lend',
    keeps: (unit) => lent(unit) || gone(unit) || (unit.status === 'available' ? '' : 'unfit'),
  },
  move: {
    icon: 'bi bi-arrows-move',
    may: 'update',
    keeps: (unit) => lent(unit) || gone(unit),
  },
  state: {
    icon: 'bi bi-toggles',
    may: 'update',
    // While a report is in effect, the state is the report's.
    keeps: (unit) => lent(unit) || gone(unit) || (unit.held ? 'held' : ''),
  },
  restore: {
    icon: 'bi bi-arrow-counterclockwise',
    may: 'update',
    keeps: (unit) => (unit.inService ? 'inService' : ''),
  },
  purchase: { icon: 'bi bi-bag-check', may: 'update', several: true, keeps: () => '' },
  attach: { icon: 'bi bi-paperclip', may: 'update', several: true, keeps: () => '' },
  receipt: { icon: 'bi bi-file-earmark-text', may: '', keeps: here },
  labels: { icon: 'bi bi-qr-code', may: '', keeps: () => '' },
  retire: {
    icon: 'bi bi-archive',
    may: 'update',
    rare: true,
    keeps: (unit) => lent(unit) || gone(unit),
  },
  delete: { icon: 'bi bi-trash3', may: 'delete', rare: true, keeps: lent },
}

/** How a loan may end, which is the state its unit is in from then on. */
export const RETURNED_AS = ['available', 'out_of_service', 'missing']

/**
 * The units an act may be done to, and how many it may not, by why.
 *
 * @returns {{ units: any[], left: Array<{ why: string, count: number }> }}
 */
export function sortedFor(act, units) {
  const { keeps } = ACTS[act]
  const kept = units.map(keeps).filter(Boolean)
  const count = tally(kept, (why) => why)
  return {
    units: units.filter((unit) => !keeps(unit)),
    left: [...new Set(kept)].map((why) => ({ why, count: count(why) })),
  }
}

/** The acts that may be done to any of the units, by whoever `can`. */
export const actsFor = (units, can) =>
  Object.keys(ACTS).filter((act) => {
    const { may, several, keeps } = ACTS[act]
    if (several && units.length < 2) return false
    return (!may || can[may].value) && units.some((unit) => !keeps(unit))
  })

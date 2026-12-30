/**
 * What is, and was, in somebody's hands: the loans as a list of rows, the
 * same on their own page, under their name on the equipment page, and on
 * paper.
 */
import { iconForCategory } from '@/features/equipment/lib/equipment'
import { deviceOf } from '@/features/equipment/lib/unitView'
import { daysFromTo, toYmd } from '@/lib/clock'
import { factLine, inOrder } from '@/lib/formats'
import { localName, text } from '@/lib/names'

/** Whose a loan is: somebody with an account, or a name and how to reach them. */
export const holderOf = ({ borrower_id: id, name, contact }) => id ?? `${name} ${contact ?? ''}`
/** What is in the hands of whoever has a loan, among some units. */
export const heldBy = (units, loan) =>
  units.filter((unit) => unit.loan && holderOf(unit.loan) === holderOf(loan))

const daysApart = (from, to) => Math.max(0, daysFromTo(from, to) - 1)

/**
 * How far a loan has gone: the share of its line that is past, and where on
 * it the day it was due stands, which is before its end once it is late. One
 * with no date has no line to be along.
 */
function wayOf({ taken, due, today }) {
  if (!due) return null
  const agreed = Math.max(1, daysApart(taken, due))
  const past = daysApart(taken, today)
  const whole = Math.max(agreed, past)
  return { past: past / whole, due: agreed / whole }
}

/** A row of `GET /me/equipment`. */
export function loanOf(row, { locale, today = toYmd() }) {
  const { unit, due_on: due } = row
  const taken = toYmd(new Date(row.taken_at))
  return {
    id: row.id,
    tag: unit.asset_tag,
    name: localName(unit, locale),
    icon: iconForCategory(unit.category),
    device: factLine([
      [unit.manufacturer, unit.model].map(text).filter(Boolean).join(' '),
      inOrder(unit.serial_number),
    ]),
    purpose: text(row.purpose),
    from: localName(row.given_by, locale),
    taken,
    /** The day its borrower said they received it, or none yet. */
    confirmed: row.confirmed_at ? toYmd(new Date(row.confirmed_at)) : '',
    due: due ?? '',
    overdue: row.overdue,
    left: due ? daysApart(today, due) : 0,
    way: wayOf({ taken, due, today }),
    returned: row.returned_at ? toYmd(new Date(row.returned_at)) : '',
    as: row.returned_as ?? '',
  }
}

/** A lent unit of the register, as its details draw it and a paper lists it. */
export function loanOfUnit(unit, today = toYmd()) {
  const taken = toYmd(new Date(unit.loan.taken_at))
  const due = unit.loan.due_on ?? ''
  return {
    tag: unit.tag,
    name: unit.name,
    device: deviceOf(unit),
    purpose: text(unit.loan.purpose),
    taken,
    due,
    way: wayOf({ taken, due, today }),
  }
}

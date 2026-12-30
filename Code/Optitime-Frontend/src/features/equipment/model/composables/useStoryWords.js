import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { asWritten, factLine, hourSpan, longDate, longDateTime, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.equipment.story'

/** The mark of each thing that may happen to a unit, and the ink of the ones that tell of trouble or its end. */
const LOOKS = {
  bought: ['bi bi-bag-check'],
  added: ['bi bi-plus-lg'],
  moved: ['bi bi-arrows-move'],
  state: ['bi bi-toggles'],
  retired: ['bi bi-archive'],
  restored: ['bi bi-arrow-counterclockwise', 'var(--ot-success)'],
  lost: ['bi bi-question-circle', 'var(--ot-danger)'],
  found: ['bi bi-check2-circle', 'var(--ot-success)'],
  lent: ['bi bi-person-check', 'var(--ot-info)'],
  passed: ['bi bi-arrow-left-right', 'var(--ot-info)'],
  confirmed: ['bi bi-check2-circle', 'var(--ot-success)'],
  extended: ['bi bi-calendar-plus'],
  returned: ['bi bi-box-arrow-in-down'],
  reported: ['bi bi-exclamation-triangle', 'var(--ot-warning)'],
  repaired: ['bi bi-tools', 'var(--ot-success)'],
  report_cancelled: ['bi bi-x-circle'],
  lecture: ['bi bi-calendar-event'],
  counted: ['bi bi-clipboard-check'],
}
/** A loan may end badly, and a stock-take may not find it. */
const INKS = {
  out_of_service: 'var(--ot-warning)',
  missing: 'var(--ot-danger)',
}

/** What happened to a unit, a step at a time, as a line to read. */
export function useStoryWords() {
  const { t, status, store, room } = useEquipmentWords()

  /** A room as it was called in the step, or its owner's store. */
  const place = (one, unit) =>
    one ? room({ code: one.code, name: localName({ ...one, code: '' }) }) : store(unit.kind.faculty)

  /** A lecture by its course and section; one no longer on the timetable, as it was called then. */
  const lecture = ({ label, section, ...course }) =>
    course.code ? factLine([localName(course), section]) : label
  const until = ({ due_on: due }) => [
    due ? t(`${KEY}.until`, { date: longDate(due) }) : t('pages.equipment.due.none'),
  ]

  const TITLES = {
    moved: (step, unit) => ({ from: place(step.from, unit), to: place(step.to, unit) }),
    state: (step) => ({ state: status({ status: step.to_status }) }),
    lent: (step) => ({ name: localName(step.with) }),
    passed: (step) => ({ from: localName(step.before), to: localName(step.with) }),
    returned: (step) => ({ name: localName(step.with) }),
    lecture: (step) => ({ lecture: lecture(step.lecture) }),
    counted: (step, unit) => ({ place: place(step.to, unit) }),
  }
  /** Which of its words a step takes, when it may have gone more ways than one. */
  const ways = ({ kind, to_status: to, result }) =>
    ({ returned: `returned.${to ?? 'available'}`, counted: `counted.${result}` })[kind] ?? kind

  /** What more is known of it, beside when it was and who did it. */
  const MORE = {
    bought: ({ supplier, invoice_number: invoice }) => [
      supplier && t(`${KEY}.from`, { name: supplier }),
      invoice && t(`${KEY}.invoice`, { number: invoice }),
    ],
    added: (step, unit) => ('to' in step ? [t(`${KEY}.in`, { place: place(step.to, unit) })] : []),
    restored: (step, unit) => [t(`${KEY}.in`, { place: place(step.to, unit) })],
    retired: ({ reason }) => [reason && t(`pages.equipment.retired.${reason}`)],
    lent: until,
    passed: until,
    extended: until,
    returned: ({ late }) => [late && t(`${KEY}.late`)],
    lecture: ({ first_date: first, last_date: last, lecture: { start, end } }) => [
      first === last
        ? sayDate(first)
        : t(`${KEY}.between`, { first: longDate(first), last: longDate(last) }),
      hourSpan(start, end),
    ],
  }

  return (step, unit) => {
    const [icon, ink] = LOOKS[step.kind]
    return {
      icon,
      ink: INKS[step.kind === 'counted' ? step.result : step.to_status] ?? ink,
      title: t(`${KEY}.${ways(step)}`, TITLES[step.kind]?.(step, unit) ?? {}),
      more: factLine([...(MORE[step.kind]?.(step, unit) ?? []), step.reference]),
      note: asWritten(step.note),
      when: factLine([
        // Of a purchase only the day is known.
        step.kind === 'bought' ? longDate(step.at) : longDateTime(step.at),
        step.by && t(`${KEY}.by`, { name: localName(step.by) }),
      ]),
    }
  }
}

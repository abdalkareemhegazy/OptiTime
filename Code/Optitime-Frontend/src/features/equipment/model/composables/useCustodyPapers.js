import { holderOf, loanOfUnit } from '@/features/equipment/lib/custody'
import { useEquipmentPaper } from '@/features/equipment/model/composables/useEquipmentPaper'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { toYmd } from '@/lib/clock'
import { asWritten, compareCodes, inOrder, listFormat, longDate, shortDate } from '@/lib/formats'
import { apart } from '@/lib/plan/building'

const KEY = 'pages.equipment.papers'

/**
 * The papers of what people have in their hands: the receipt signed as units
 * are handed over, a page for each person; and the statement of everything
 * somebody has, or that they have nothing, for whoever asks them for it.
 */
export function useCustodyPapers() {
  const { locale, devices } = useEquipmentWords()
  const { t, busy, columns, listed, signatures, save } = useEquipmentPaper()

  const list = (values) => listFormat(locale.value).format([...new Set(values.filter(Boolean))])

  const titleOf = (title, facts, more) => ({
    is: 'title',
    title,
    facts: facts
      .filter(([, value]) => value)
      .map(([key, value]) => [t(`${KEY}.facts.${key}`), value]),
    ...more,
  })
  const tableOf = (title, loans) => ({
    is: 'table',
    title: t(`${KEY}.${title}`),
    columns: columns('index', 'tag', 'kind', 'device', 'takenOn', 'dueOn'),
    rows: listed(
      loans.map((loan) => ({
        tag: loan.tag,
        kind: loan.name,
        device: loan.device,
        takenOn: shortDate(loan.taken),
        dueOn: shortDate(loan.due) || t(`${KEY}.onAsking`),
      })),
    ),
  })

  /* ---- As they are handed over ---------------------------------------------------------------- */

  function receiptOf(units, at) {
    const [{ loan }] = units
    const loans = units.map(loanOfUnit)
    return [
      titleOf(
        loan.name,
        [
          ['number', inOrder(loan.number)],
          ['contact', inOrder(loan.contact)],
          ['devices', devices(units.length)],
          ['purpose', list(loans.map(({ purpose }) => asWritten(purpose)))],
        ],
        { fresh: at > 0 },
      ),
      tableOf('lent', loans),
      { is: 'paragraph', text: t(`${KEY}.undertaking`) },
      signatures(['handedOver', 'received', 'signedOn']),
    ]
  }

  /** @param {any[]} units lent ones, as the register has them */
  const saveReceipt = (units) =>
    save('receipt', () => {
      const sorted = [...units].sort((a, b) => compareCodes(a.tag, b.tag))
      const people = [...apart(sorted, ({ loan }) => holderOf(loan))]
      return {
        title: list(people.map(([, some]) => some[0].loan.name)),
        fileName: `receipt-${units.length > 1 ? toYmd() : units[0].tag}`,
        parts: people.flatMap(([, some], at) => receiptOf(some, at)),
      }
    })

  /* ---- Everything in one person's hands --------------------------------------------------------- */

  /** @param {{ name: string, number?: string, contact?: string, loans: any[] }} person */
  const saveStatement = ({ name, number, contact, loans }) =>
    save('statement', () => {
      const today = toYmd()
      const said = t(`${KEY}.${loans.length ? 'holds' : 'clear'}`, { date: longDate(today) })
      return {
        title: name,
        fileName: `statement-${today}`,
        parts: [
          titleOf(name, [
            ['number', inOrder(number)],
            ['contact', inOrder(contact)],
            ['devices', loans.length && devices(loans.length)],
          ]),
          ...(loans.length ? [tableOf('held', loans)] : []),
          { is: 'paragraph', text: said },
          signatures(['holder', 'storekeeper', 'signedOn']),
        ],
      }
    })

  return { busy, saveReceipt, saveStatement }
}

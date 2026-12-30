import { numberFormat, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

export const KEY = 'pages.substitutes'

const FSI = String.fromCharCode(0x2068)
const PDI = String.fromCharCode(0x2069)

/** A value that keeps its own direction inside any sentence. */
function isolate(value) {
  const text = `${value ?? ''}`.trim()
  return text ? `${FSI}${text}${PDI}` : ''
}

function number(value, locale) {
  return numberFormat(locale, {
    maximumFractionDigits: 1,
  }).format(Number(value) || 0)
}

/**
 * One of a candidate's reasons, warnings, or the problems with proposing
 * them, said: `kind` is 'reasons', 'warnings' or 'problems'.
 */
export function itemText(item, kind, t, te, locale) {
  const code = `${item?.code || ''}`
  const key = `${KEY}.${kind}.${code}`
  if (!te(key)) return code
  return t(key, {
    preference: number(item.preference, locale),
    count: number(item.count, locale),
    hours: number(item.hours, locale),
    max: number(item.max, locale),
    course: isolate(item.course),
    start: isolate(item.start),
    end: isolate(item.end),
  })
}

/** Where a substitution stands, said in a pill: needed, proposed (to whom), confirmed (who), ended (why). */
export function stateText(row, t, locale) {
  const name = isolate(localName(row?.substitute, locale))
  switch (row?.state) {
    case 'proposed':
      return t(`${KEY}.state.proposed`, { name })
    case 'confirmed':
      return t(`${KEY}.state.confirmed`, { name })
    case 'cancelled':
      return row.cancel_reason
        ? t(`${KEY}.cancelReasons.${row.cancel_reason}`)
        : t(`${KEY}.state.cancelled`)
    default:
      return t(`${KEY}.state.needed`)
  }
}

/** The leave a substitution comes from: its kind and dates. */
export function leaveLine(leave, t, locale) {
  if (!leave) return ''
  return t(`${KEY}.leaveLine`, {
    type: t(`${KEY}.leaveTypes.${leave.type}`),
    from: sayDate(leave.starts_on, locale, { weekday: false }),
    to: sayDate(leave.ends_on, locale, { weekday: false }),
  })
}

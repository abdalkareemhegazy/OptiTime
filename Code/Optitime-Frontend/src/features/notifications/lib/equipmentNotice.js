import { asText, calendarDate, isolate, listOf } from '@/features/notifications/lib/noticeText'
import { countKey } from '@/lib/countKey'

const KEY = 'pages.notifications'
const CONTENT = `${KEY}.content.equipment_loan`

/** What a loan's notice may tell, each with how it looks. */
const LOOKS = {
  lent: { icon: 'bi bi-laptop', tone: 'brand' },
  // Handed over days ago, and not said to be received.
  unconfirmed: { icon: 'bi bi-check2-square', tone: 'amber' },
  extended: { icon: 'bi bi-calendar-plus', tone: 'cyan' },
  due: { icon: 'bi bi-alarm', tone: 'amber' },
  overdue: { icon: 'bi bi-alarm', tone: 'danger' },
  // For whoever handed it over: what they lent is late.
  keeper_overdue: { icon: 'bi bi-alarm', tone: 'amber' },
  returned: { icon: 'bi bi-check2-circle', tone: 'emerald' },
  // With somebody else now.
  passed_on: { icon: 'bi bi-arrow-left-right', tone: 'emerald' },
  lost: { icon: 'bi bi-question-circle', tone: 'danger' },
}
const outcomeOf = ({ outcome }) => (outcome in LOOKS ? outcome : 'lent')
/** What is kept without a date is told so (`open`). */
const DATED = ['lent', 'extended']
/** The sentence says what they are, rather than something of them: «جهازان» and not «جهازين». */
const SUBJECT = ['lent', 'keeper_overdue', 'passed_on']

export const equipmentLook = (payload) => LOOKS[outcomeOf(payload)]

const tagsOf = ({ tags }) => (Array.isArray(tags) ? tags.map(asText).filter(Boolean) : [])
const named = (payload, key, other, locale) =>
  locale === 'ar'
    ? asText(payload[key]) || asText(payload[other])
    : asText(payload[other]) || asText(payload[key])

/** Equipment handed to the reader, its date moved, due, late, taken back, passed on or lost: «حاسوب محمول (CMP-2311)», or how many. */
export function equipmentContent(payload, { t, locale }) {
  const outcome = outcomeOf(payload)
  const count = Number(payload.count) || 1
  const [tag = ''] = tagsOf(payload)
  const one = named(payload, 'what_ar', 'what_en', locale)
  const open = DATED.includes(outcome) && !asText(payload.due_on)
  const several = `${CONTENT}.${SUBJECT.includes(outcome) ? 'what' : 'whatOf'}`
  return {
    title: t(`${CONTENT}.${outcome}.title`),
    message: t(`${CONTENT}.${outcome}.${open ? 'open' : 'message'}`, {
      what:
        count === 1
          ? isolate(tag ? `${one} (${tag})` : one)
          : t(countKey(several, count, { hundred: true }), { count }),
      date: calendarDate(payload.due_on, locale),
      borrower: isolate(named(payload, 'borrower', 'borrower_en', locale)),
    }),
  }
}

/** Which ones, when they are several, and who handed them over. */
export function equipmentDetails(payload, { t, locale }) {
  const tags = tagsOf(payload)
  const count = Number(payload.count) || 1
  const more = count - tags.length
  const by = named(payload, 'by', 'by_en', locale)
  return [
    count > 1 && {
      key: 'units',
      icon: 'bi bi-upc',
      label: t(`${KEY}.details.units`),
      value: listOf([...tags.map(isolate), more > 0 && isolate(`+${more}`)], locale),
    },
    outcomeOf(payload) === 'lent' &&
      by && {
        key: 'by',
        icon: 'bi bi-person',
        label: t(`${KEY}.details.handedBy`),
        value: isolate(by),
      },
  ].filter(Boolean)
}

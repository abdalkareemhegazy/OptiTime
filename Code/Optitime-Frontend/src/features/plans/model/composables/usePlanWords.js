import { useI18n } from 'vue-i18n'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.plans'

/** A plan said in words: whom it is for, what it holds, and what it lacks. */
export function usePlanWords() {
  const { t } = useI18n()
  const counted = useCounted()

  /** The years of admission it serves, or would once approved. */
  function forWhom({ state, year, until }) {
    if (state !== 'active') return t(`${KEY}.for.${state}`, { year })
    if (until === null) return t(`${KEY}.for.since`, { year })
    if (until === year) return t(`${KEY}.for.only`, { year })
    return t(`${KEY}.for.between`, { from: year, to: until })
  }

  const holds = ({ hours, courses }) =>
    [counted(`${KEY}.hours`, hours), counted(`${KEY}.courses`, courses, { zero: true })].join(' · ')

  /** What its report found, with the tone it is said in. */
  function standing({ state, errors, warnings }) {
    if (errors) {
      return {
        tone: 'danger',
        text: counted(`${KEY}.standing.${state === 'draft' ? 'errors' : 'found'}`, errors),
      }
    }
    if (state === 'draft') return { tone: 'success', text: t(`${KEY}.standing.ready`) }
    if (warnings) return { tone: 'quiet', text: counted(`${KEY}.standing.warnings`, warnings) }
    return { tone: 'faint', text: t(`${KEY}.standing.nothing`) }
  }

  /** What a group holds of the hours it asks for, in a short line; an empty one says so. */
  function groupHolds({ required, min }, held) {
    const hours = (count) => counted(`${KEY}.hours`, count)
    if (!held && !min) return t(`${KEY}.groupLine.empty`)
    if (!held) return t(`${KEY}.groupLine.asks`, { min: hours(min) })
    if (!min) return t(`${KEY}.groupLine.holds`, { held: hours(held) })
    const said = { held: hours(held), min: hours(min) }
    return t(`${KEY}.table.${required ? 'holdsRequired' : 'holdsElective'}`, said)
  }

  return { t, counted, forWhom, holds, standing, groupHolds }
}

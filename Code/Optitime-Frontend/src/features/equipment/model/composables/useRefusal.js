import { useI18n } from 'vue-i18n'
import { refusalOf } from '@/features/equipment/lib/equipmentErrors'
import { factLine } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.equipment.errors'
/** Units a refusal names; the rest are counted. */
const NAMED = 4

/** What the server refused, in words, with the units it names and why each. */
export function useRefusal() {
  const { t } = useI18n()
  const counted = useCounted()

  const unit = ({ tag, why, reference }) =>
    why ? t(`${KEY}.unit`, { tag, why: t(`${KEY}.why.${why}`, { reference }) }) : tag

  return (error, fallback) => {
    const { key, values, units } = refusalOf(error, fallback)
    const rest = units.length - NAMED
    return [
      t(key, values),
      factLine([...units.slice(0, NAMED).map(unit), rest > 0 && counted(`${KEY}.others`, rest)]),
    ]
      .filter(Boolean)
      .join(' ')
  }
}

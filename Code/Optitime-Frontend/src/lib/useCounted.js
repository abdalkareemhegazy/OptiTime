import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { KEPT, number } from '@/lib/formats'

/** Where the count stands in its words until it is written: a mark no sentence holds. */
const COUNT = '\u2063'

/** The count and a space on either side of it. */
const BESIDE = new RegExp(` ?${COUNT} ?`, 'g')

/**
 * A count with its noun, as the language says it: «13 شعبة»، «مدرّسان». The
 * number keeps the words beside it on its line, so «بعد 11 يومًا» never parts
 * at «11».
 *
 *   const counted = useCounted()
 *   counted('pages.x.sections', 13)
 *   counted('pages.x.left', 3, { zero: true }, { last: name })   // more values for the words
 */
export function useCounted() {
  const { t } = useI18n()
  return (key, count, options, values) =>
    t(countKey(key, count, { hundred: true, ...options }), { ...values, count: COUNT }).replace(
      BESIDE,
      (found) => found.replaceAll(' ', KEPT).replace(COUNT, number(count)),
    )
}

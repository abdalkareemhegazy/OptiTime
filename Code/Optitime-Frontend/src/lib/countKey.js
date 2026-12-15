/**
 * The i18n key for "N things" as Arabic counts them.
 *
 * One and two have their own words, three to ten take the plural, and from
 * eleven the noun is singular again: «ساعة واحدة»، «ساعتان»، «3 ساعات»،
 * «11 ساعة». Past a hundred the last two digits decide the same way, so
 * «103 ساعات» and «111 ساعة». A round hundred (or one or two past it) takes
 * the singular without the accusative's alif: a feminine noun reads as it
 * does from eleven («200 ساعة»), a masculine one loses its tanween («200
 * مقعد», not «200 مقعداً») — keys with such a noun pass `hundred` and carry
 * a `${key}Hundred` form. English needs only the one and the rest; its files
 * repeat the plural under the other keys. With `zero`, 0 has a key of its own too.
 *
 * @param {string} key the plural's key; the others are `${key}One`, `${key}Two`, `${key}Many`
 * @param {number} count
 * @param {{ zero?: boolean, hundred?: boolean }} [options]
 */
export function countKey(key, count, { zero = false, hundred = false } = {}) {
  if (zero && count === 0) return `${key}Zero`
  if (count === 1) return `${key}One`
  if (count === 2) return `${key}Two`
  const rest = count % 100
  if (count >= 100 && rest <= 2) return hundred ? `${key}Hundred` : `${key}Many`
  if (rest >= 3 && rest <= 10) return key
  if (count >= 11) return `${key}Many`
  return key
}

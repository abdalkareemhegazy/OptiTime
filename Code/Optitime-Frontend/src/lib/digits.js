/**
 * The digits of an Arabic or Persian keyboard («٣٤١», «۳۴۱») as the system
 * keeps them: 341. Both ranges start at a multiple of sixteen.
 */
export const westernDigits = (text) =>
  String(text ?? '').replace(/[٠-٩۰-۹]/g, (digit) => String(digit.codePointAt(0) & 15))

/**
 * What a number box keeps of what is written or pasted in it, and shows: a
 * whole number («1,200» is 1200, «3.5» is 3), or one with up to `decimals`
 * digits after its point («٢٫٥» and «2,5» are 2.5), in the system's digits. A
 * letter never shows, nor a sign, but the minus a `signed` number starts with
 * (a basement's floor, a point west or south).
 *
 * @param {HTMLInputElement} box
 * @param {number} [decimals]
 * @param {boolean} [signed]
 * @returns {string}
 */
export function keepNumber(box, decimals = 0, signed = false) {
  const written = westernDigits(box.value)
  const minus = signed && /^\s*[-−]/.test(written) ? '-' : ''
  const [whole, ...after] = written
    .replace(decimals ? /[٫,]/g : /٫/g, '.')
    .replace(/[^\d.]/g, '')
    .split('.')
  const kept =
    minus + (decimals && after.length ? `${whole}.${after.join('').slice(0, decimals)}` : whole)
  if (box.value !== kept) box.value = kept
  return kept
}

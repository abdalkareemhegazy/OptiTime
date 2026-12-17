/** Colours a person chose, as hex: read, tinted and shaded. */

/** `#5b4` and `#55bb44` as `55bb44`; null for anything else. */
function sixDigits(hex) {
  const cleaned = String(hex ?? '').replace('#', '')
  if (/^[0-9a-f]{6}$/i.test(cleaned)) return cleaned
  return /^[0-9a-f]{3}$/i.test(cleaned) ? cleaned.replace(/./g, '$&$&') : null
}

const channels = (digits) => [0, 2, 4].map((at) => Number.parseInt(digits.slice(at, at + 2), 16))

/** The colour seen through: `alpha` from 0 to 1. */
export function hexToRgba(hex, alpha, fallback = '#4f46e5') {
  return `rgba(${channels(sixDigits(hex) ?? sixDigits(fallback)).join(', ')}, ${alpha})`
}

/** The colour so many percent lighter, or darker for less than none. */
export function shadeHex(hex, percent, fallback = '#3a0ca3') {
  const digits = sixDigits(hex)
  if (!digits) return fallback
  const by = Math.round(2.55 * percent)
  return `#${channels(digits)
    .map((channel) =>
      Math.min(255, Math.max(0, channel + by))
        .toString(16)
        .padStart(2, '0'),
    )
    .join('')}`
}

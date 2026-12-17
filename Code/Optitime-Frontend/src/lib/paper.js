/**
 * The system's colours (assets/tokens.css) as its files take them: pages
 * drawn on a canvas for a PDF, and Excel sheets, neither of which reads the
 * page's CSS. Hex without '#', as a workbook writes it; `ink()` gives the
 * '#' form a canvas wants.
 */
export const PAPER = Object.freeze({
  band: '1B3359', // --ot-brand-800: a file's title band
  head: '213F70', // --ot-brand-700: the columns' titles
  brand: '2A4F8A', // --ot-brand-600
  brandSoft: 'B9CBE6', // --ot-brand-200
  brandLine: 'DBE5F3', // --ot-brand-100
  brandWash: 'EEF3FA', // --ot-brand-50
  gold: 'A0712A', // --ot-seal
  goldInk: '7D5810', // --ot-seal-ink
  goldLight: 'DCC08D', // --ot-seal-light
  goldWash: 'F6EFE1', // --ot-seal-wash
  text: '172238', // --ot-text
  muted: '4B5873', // --ot-text-muted
  faint: '5F6A82', // --ot-text-faint
  line: 'DDE3EC', // --ot-border
  lineSoft: 'E8ECF2', // --ot-border-soft
  lineStrong: 'C3CCD9', // --ot-border-strong
  zebra: 'F8F9FB', // --ot-surface-2
  quiet: 'EEF1F5', // --ot-surface-3
  white: 'FFFFFF',
  pass: '2C7356', // --ot-success
  passWash: 'E7F2EC',
  fail: 'A93636', // --ot-danger
  failWash: 'F8E8E8',
  part: '8A5A0E', // --ot-warning
  partWash: 'F8EFDC',
})

/** A colour of the paper as a canvas takes it: '#1B3359'. */
export function ink(name) {
  return `#${PAPER[name]}`
}

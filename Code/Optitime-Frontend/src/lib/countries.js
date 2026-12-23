/**
 * The countries a nationality, a home or a certificate can name, as ISO 3166-1
 * alpha-2 codes: the same list as the server's App\Support\Countries.
 *
 * Names come from the browser's own data (Intl.DisplayNames) in the reader's
 * language, so none is translated by hand, and the code stands in where a
 * browser has no name. Palestine is named as the institutions this is built
 * for name it, and Israel is not offered.
 */
import { collatorFor } from '@/lib/formats'

const COUNTRY_CODES = Object.freeze(
  (
    'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG ' +
    'BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI ' +
    'CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ' +
    'ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ ' +
    'GR GS GT GU GW GY HK HM HN HR HT HU ID IE IM IN IO IQ IR IS IT JE ' +
    'JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT ' +
    'LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV ' +
    'MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH ' +
    'PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH ' +
    'SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL ' +
    'TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF ' +
    'WS YE YT ZA ZM ZW'
  ).split(' '),
)

/** Where the browser's name is not the one these institutions use. */
const NAMES = {
  PS: { ar: 'فلسطين', en: 'Palestine' },
}

/** Neighbours offered first, before the alphabetical list. */
export const NEAR_COUNTRIES = Object.freeze(['SY', 'LB', 'JO', 'IQ', 'PS', 'EG', 'SA', 'TR'])

const namers = new Map()
const lists = new Map()

function language(locale) {
  return locale === 'en' ? 'en' : 'ar'
}

function namer(locale) {
  const lang = language(locale)
  if (!namers.has(lang)) {
    let names
    try {
      names = new Intl.DisplayNames([lang], { type: 'region' })
    } catch {
      // A browser without region names shows the codes.
      names = null
    }
    namers.set(lang, names)
  }
  return namers.get(lang)
}

export function isCountry(code) {
  return COUNTRY_CODES.includes(String(code ?? '').toUpperCase())
}

/** The country's name in the reader's language, or its code when none is known. */
export function countryName(code, locale = 'ar') {
  const key = String(code ?? '')
    .trim()
    .toUpperCase()
  if (!key) return ''
  const lang = language(locale)
  if (NAMES[key]) return NAMES[key][lang]
  try {
    return namer(lang)?.of(key) || key
  } catch {
    return key
  }
}

/**
 * Every country as `{ code, name }`, sorted by name in the reader's language,
 * with the given ones (the institution's country, its neighbours) first.
 *
 * @returns {{ first: {code: string, name: string}[], rest: {code: string, name: string}[] }}
 */
export function countryOptions(locale = 'ar', first = []) {
  const lang = language(locale)
  const head = [...new Set(first.map((code) => String(code ?? '').toUpperCase()))].filter(isCountry)
  const key = `${lang}|${head.join(',')}`
  if (!lists.has(key)) {
    const collator = collatorFor(lang)
    lists.set(key, {
      first: head.map((code) => ({ code, name: countryName(code, lang) })),
      rest: COUNTRY_CODES.filter((code) => !head.includes(code))
        .map((code) => ({ code, name: countryName(code, lang) }))
        .sort((a, b) => collator.compare(a.name, b.name)),
    })
  }
  return lists.get(key)
}

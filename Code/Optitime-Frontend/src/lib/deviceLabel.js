/**
 * A short, human name for this browser ("Chrome - Windows"), sent with every
 * request so the list of signed-in devices says which one is which.
 */
let cached = ''

const BROWSERS = [
  [/Edg\//, 'Edge'],
  [/OPR\/|Opera/, 'Opera'],
  [/Firefox\//, 'Firefox'],
  [/SamsungBrowser\//, 'Samsung Internet'],
  [/Chrome\//, 'Chrome'],
  [/Safari\//, 'Safari'],
]

const SYSTEMS = [
  [/Windows/, 'Windows'],
  [/Android/, 'Android'],
  [/iPhone|iPad|iPod/, 'iOS'],
  [/Mac OS X|Macintosh/, 'macOS'],
  [/CrOS/, 'ChromeOS'],
  [/Linux/, 'Linux'],
]

function pick(list, agent) {
  const hit = list.find(([pattern]) => pattern.test(agent))
  return hit ? hit[1] : ''
}

/** Parses any user-agent string; used for the device list as well. */
export function describeUserAgent(agent) {
  const text = String(agent ?? '')
  const browser = pick(BROWSERS, text)
  const system = pick(SYSTEMS, text)
  // Plain ASCII: the label travels in an HTTP header, where anything else
  // arrives as Latin-1 bytes rather than UTF-8.
  return [browser, system].filter(Boolean).join(' - ')
}

export function deviceLabel() {
  if (cached) return cached
  if (typeof navigator === 'undefined') return 'web'
  cached = describeUserAgent(navigator.userAgent) || 'web'
  return cached
}

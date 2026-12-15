import { getCurrentScope, onScopeDispose } from 'vue'
import { apiJson, onSaved } from '@/api/client'
import i18n from '@/i18n'

/**
 * Reading with a memory.
 *
 * What the server last answered is kept by address, so a screen opens with it
 * at once and only then asks whether anything changed. The question carries
 * the answer's own mark (its ETag): "304" means what is here still stands, and
 * the very same object is handed back.
 *
 * Two askers of one address share one request. After anything is saved, what
 * was kept is no longer shown until the server has confirmed it, so nobody
 * sees the state before their own change.
 *
 * Kept for half an hour, within one day, in this tab: a reload finds it, and
 * closing the tab or signing out forgets it.
 */

const MAX_AGE = 30 * 60 * 1000
/** Asked again this soon, by another part of the same screen, it is the same question. */
const JUST_ASKED = 2000
const MAX_KEPT = 40
/** Longer answers live in memory only: the tab's storage holds about 5 MB. */
const MAX_STORED = 160_000
const SHELF = 'optitime.kept '
const LAST_SAVE = 'optitime.last-save'

/** Sent to the server, and nothing a screen reads here changes. */
const QUIET =
  /^\/(auth\/(login|logout|step-up)|notifications|me\/preferences|profile\/settings|ai\/(conversations|messages)|emergency\/closure)(\/|$)/

const kept = new Map()
const onTheWay = new Map()
/** Answers asked for before this are not shown until the server confirms them. */
let lastSave = Number(stored(LAST_SAVE)) || 0

const keyOf = (path) => `${i18n.global.locale.value} ${path}`

function stored(name) {
  try {
    return window.sessionStorage.getItem(name)
  } catch {
    return null
  }
}

/** Puts a text on this tab's shelf, or takes it off (null); without one, memory does. */
function store(name, text) {
  try {
    if (text === null) window.sessionStorage.removeItem(name)
    else window.sessionStorage.setItem(name, text)
  } catch {
    // Full, or refused.
  }
}

function recall(key) {
  let entry = kept.get(key)
  if (!entry) {
    entry = JSON.parse(stored(SHELF + key) || 'null')
    if (entry) kept.set(key, entry)
  }
  if (!entry) return null
  const sameDay = new Date(entry.at).toDateString() === new Date().toDateString()
  if (sameDay && Date.now() - entry.at < MAX_AGE) return entry
  drop(key)
  return null
}

function drop(key) {
  kept.delete(key)
  store(SHELF + key, null)
}

function keep(key, entry) {
  // The newest last, so the first is the one longest unused.
  kept.delete(key)
  kept.set(key, entry)
  if (kept.size > MAX_KEPT) drop(kept.keys().next().value)
  store(SHELF + key, entry.size <= MAX_STORED ? JSON.stringify(entry) : null)
}

/** What is kept for an address and may be shown now, or undefined. */
function peek(path) {
  const entry = recall(keyOf(path))
  return entry && entry.at > lastSave ? entry.data : undefined
}

/**
 * The server's answer for an address: the object already kept when nothing
 * changed, a new one when something did.
 */
export function read(path) {
  const key = keyOf(path)
  const sameQuestion = onTheWay.get(key)
  if (sameQuestion) return sameQuestion
  const entry = recall(key)
  if (entry && entry.at > lastSave && Date.now() - entry.at < JUST_ASKED) {
    return Promise.resolve(entry.data)
  }

  const asked = ask(path, key).finally(() => {
    if (onTheWay.get(key) === asked) onTheWay.delete(key)
  })
  onTheWay.set(key, asked)
  return asked
}

async function ask(path, key) {
  const before = recall(key)
  const at = Date.now()
  const { data, response, size } = await apiJson(path, {
    skipLoading: true,
    headers: before?.mark ? { 'If-None-Match': before.mark } : {},
  })
  const entry =
    response.status === 304
      ? { ...before, at }
      : { data, mark: response.headers.get('ETag') || '', size, at }
  // One asked for later may have come first.
  if (!(kept.get(key)?.at > at)) keep(key, entry)
  return entry.data
}

/**
 * A reading made twice when it can be: at once from what is kept, then from the
 * server, and shown again only if one of the answers is another one.
 *
 * @template T
 * @param {(get: (path: string) => Promise<any>) => Promise<T>} reading asks for
 *   all it needs with `get`
 * @param {(made: T) => void} show
 * @returns {Promise<void>} once the server has answered
 */
export async function keptFirst(reading, show) {
  const before = new Map()
  let allKept = true
  const made = await reading(async (path) => {
    const answer = peek(path)
    if (answer === undefined) {
      allKept = false
      throw new Error('Not kept')
    }
    before.set(path, answer)
    return answer
  }).catch((problem) => {
    if (allKept) throw problem
  })
  if (allKept) show(made)

  const saved = lastSave
  const now = new Map()
  if (allKept) {
    await Promise.all([...before.keys()].map(async (path) => now.set(path, await read(path))))
    if ([...before].every(([path, answer]) => now.get(path) === answer)) return
  }
  const next = await reading(async (path) => (now.has(path) ? now.get(path) : read(path)))
  // Something was saved while this was on its way: it may be from before that.
  if (lastSave !== saved) return keptFirst(reading, show)
  show(next)
}

const holders = new Set()

/** Calls back when the account changes, whoever holds something of the last one, for as long as they are there. */
export function onForget(listener) {
  holders.add(listener)
  if (getCurrentScope()) onScopeDispose(() => holders.delete(listener))
}

/** Signing in or out, or acting as somebody else: nothing of the last account stays. */
export function forgetAll() {
  kept.clear()
  onTheWay.clear()
  for (const forget of holders) forget()
  for (const name of Object.keys(window.sessionStorage ?? {})) {
    if (name.startsWith(SHELF)) store(name, null)
  }
}

onSaved((path) => {
  if (QUIET.test(path)) return
  // Whoever asks from now on wants what was saved in it.
  onTheWay.clear()
  lastSave = Date.now()
  store(LAST_SAVE, String(lastSave))
})

import { onBeforeUnmount, reactive } from 'vue'

/** Typed into: asked once the typing pauses. */
const DELAY = 250

/**
 * People found as their name or e-mail is typed: only the last answer asked
 * for is kept, so a slow one never overwrites a later one.
 *
 * @param {(words: string) => Promise<any[]>} ask
 */
export function usePeopleFinder(ask) {
  const found = reactive({ words: '', rows: [], searching: false, failed: false, asked: false })
  let timer = 0
  let ticket = 0

  async function run() {
    clearTimeout(timer)
    const mine = ++ticket
    found.searching = true
    try {
      const rows = await ask(found.words.trim())
      if (mine === ticket) Object.assign(found, { rows, failed: false, asked: true })
    } catch {
      if (mine === ticket) found.failed = true
    } finally {
      if (mine === ticket) found.searching = false
    }
  }

  function find(words) {
    found.words = words
    clearTimeout(timer)
    timer = setTimeout(run, DELAY)
  }

  function reset() {
    clearTimeout(timer)
    ticket += 1
    Object.assign(found, { words: '', rows: [], searching: false, failed: false, asked: false })
  }

  onBeforeUnmount(() => clearTimeout(timer))
  return { found, find, run, reset }
}

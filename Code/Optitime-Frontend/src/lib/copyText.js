import { ref } from 'vue'

/** True once the text is on the clipboard (an older way where the API is missing or refused). */
export async function copyText(text) {
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text)
      return true
    }
  } catch {
    // Refused (not a secure page, or no permission): the older way below.
  }
  try {
    const area = document.createElement('textarea')
    area.value = text
    area.setAttribute('readonly', '')
    area.style.position = 'fixed'
    area.style.opacity = '0'
    document.body.appendChild(area)
    area.select()
    const done = document.execCommand('copy')
    area.remove()
    return done
  } catch {
    return false
  }
}

/** The same, with `copied` true for two seconds after, for the button to say so. */
export function useCopied() {
  const copied = ref(false)
  let timer = 0

  async function copy(text) {
    window.clearTimeout(timer)
    copied.value = await copyText(text)
    if (copied.value) timer = window.setTimeout(() => (copied.value = false), 2000)
    return copied.value
  }

  return { copied, copy }
}

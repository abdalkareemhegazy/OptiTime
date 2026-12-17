import { onScopeDispose, readonly, ref } from 'vue'

const MOUSE = '(hover: hover) and (pointer: fine)'

/** Whether the screen answers a media query, and from then on as it changes. */
export function useMedia(query) {
  const list = window.matchMedia(query)
  const matches = ref(list.matches)
  const follow = (event) => {
    matches.value = event.matches
  }
  list.addEventListener('change', follow)
  onScopeDispose(() => list.removeEventListener('change', follow))
  return readonly(matches)
}

/** Whether a mouse points here: things are dragged, and a field may take the focus, since no keyboard comes up over the page. */
export const useMouse = () => useMedia(MOUSE)
export const hasMouse = () => window.matchMedia(MOUSE).matches

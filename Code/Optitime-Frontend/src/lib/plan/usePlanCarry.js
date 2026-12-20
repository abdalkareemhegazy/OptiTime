import { ref, shallowRef } from 'vue'
import { pageScroller } from '@/lib/pageScroller'
import { useHold } from '@/lib/useHold'

/**
 * A thing carried over a drawing by the hand: how it is held, where it is,
 * and the place under it that takes it. A finger scrolls the page instead,
 * and moves a thing with two presses.
 *
 * @template Thing
 * @param {{
 *   root: import('vue').Ref<HTMLElement | null>,
 *   landing: (thing: Thing, key: string) => any,
 *   may: (thing: Thing) => boolean,
 *   put: (thing: Thing, to: any, from: { left: number, top: number }) => void,
 * }} on `landing` is where a place (by its `data-drop` key) puts the thing, or nothing when it does not take it
 */
export function usePlanCarry({ root, landing, may, put }) {
  /** What is in the hand, and how: the size it is seen at, and where in it it is held. */
  const carried = shallowRef(null)
  const point = shallowRef({ x: 0, y: 0 })
  /** The place under the hand, by its key. */
  const over = ref('')
  const { hold, letGo } = useHold(() => pageScroller(root.value))

  /** The nearest place under a point that takes it. */
  function under(thing, x, y) {
    let place = document.elementFromPoint(x, y)?.closest('[data-drop]')
    while (place && !landing(thing, place.dataset.drop)) {
      place = place.parentElement.closest('[data-drop]')
    }
    return place?.dataset.drop ?? ''
  }

  function drop() {
    carried.value = null
    over.value = ''
  }

  function carry(event, view) {
    if (event.button || event.pointerType === 'touch' || !may(view)) return
    const grip = event.currentTarget
    hold(event, {
      start({ clientX, clientY }) {
        const { left, top, width } = grip.getBoundingClientRect()
        carried.value = { view, width, x: clientX - left, y: clientY - top }
      },
      follow({ clientX, clientY }) {
        point.value = { x: clientX - carried.value.x, y: clientY - carried.value.y }
        over.value = under(view, clientX, clientY)
      },
      end({ kept }) {
        const to = kept && over.value && landing(view, over.value)
        drop()
        if (to) put(view, to, { left: point.value.x, top: point.value.y })
      },
    })
  }

  /** Nothing comes of what is in the hand; tells whether anything was. */
  function letGoOf() {
    const held = Boolean(carried.value)
    letGo()
    drop()
    return held
  }

  return { carried, point, over, carry, letGoOf }
}

import { onBeforeUnmount, onMounted } from 'vue'
import { lessMotion } from '@/lib/motion/lessMotion'

/** How far a press spreads, in squares, and how long after each other they light. */
const REACH = 4
const STEP_MS = 60

/**
 * The squares of the desk that answer the hand: the one under the pointer
 * lights up and its light stays a moment behind it, and a press spreads from
 * square to square. Each light is one opacity animation, so the page under it
 * has nothing to draw again.
 *
 * @param {{ desk: import('vue').Ref<HTMLElement|null>, trail: import('vue').Ref<HTMLElement|null>,
 *   squares: { across: number, down: number } }} parts `squares` is kept to the desk's size
 */
export function useDeskTrail({ desk, trail, squares }) {
  const resting = []
  let cell = 64
  let last = ''
  let observer = null

  function measure() {
    if (!desk.value) return
    cell = parseFloat(getComputedStyle(desk.value).getPropertyValue('--cell')) || cell
    squares.across = Math.ceil(desk.value.clientWidth / cell)
    squares.down = Math.ceil(desk.value.clientHeight / cell)
  }

  function light(column, row, strength, delay = 0) {
    if (column < 0 || row < 0 || column >= squares.across || row >= squares.down) return
    const square = resting.pop() ?? trail.value?.appendChild(document.createElement('b'))
    if (!square) return
    square.style.transform = `translate(${column * cell}px, ${row * cell}px)`
    square
      .animate(
        { opacity: [0, strength, 0], offset: [0, 0.18, 1] },
        { duration: 1300, delay, easing: 'ease-out' },
      )
      .finished.then(
        () => resting.push(square),
        () => {},
      )
  }

  function squareAt(event) {
    const box = desk.value.getBoundingClientRect()
    return [
      Math.floor((event.clientX - box.left) / cell),
      Math.floor((event.clientY - box.top) / cell),
    ]
  }

  function follow(event) {
    if (event.pointerType === 'touch' || !desk.value || lessMotion()) return
    const [column, row] = squareAt(event)
    if (last === `${column}:${row}`) return
    last = `${column}:${row}`
    light(column, row, 0.5)
    for (const [x, y] of [
      [1, 0],
      [-1, 0],
      [0, 1],
      [0, -1],
    ]) {
      light(column + x, row + y, 0.14, STEP_MS)
    }
  }

  function spread(event) {
    if (!desk.value || lessMotion()) return
    const [column, row] = squareAt(event)
    for (let x = -REACH; x <= REACH; x += 1) {
      for (let y = Math.abs(x) - REACH; y <= REACH - Math.abs(x); y += 1) {
        const away = Math.abs(x) + Math.abs(y)
        light(column + x, row + y, 0.55 * (1 - away / (REACH + 1)), away * STEP_MS)
      }
    }
  }

  onMounted(() => {
    measure()
    observer = new ResizeObserver(measure)
    observer.observe(desk.value)
    window.addEventListener('pointermove', follow, { passive: true })
    window.addEventListener('pointerdown', spread, { passive: true })
  })

  onBeforeUnmount(() => {
    observer?.disconnect()
    window.removeEventListener('pointermove', follow)
    window.removeEventListener('pointerdown', spread)
  })
}

import { computed, ref, shallowRef } from 'vue'
import { isStill, lastStage, moved, mostOf } from '@/features/requirements/lib/drawing'
import { snapped } from '@/features/requirements/lib/mapLayout'
import { reach } from '@/features/requirements/lib/mapLines'
import { swallowClick, useHold } from '@/lib/useHold'

/**
 * The hand on the board. A line is drawn from the side of a course to another
 * course: held down all the way, or with a press at each end; let go in the
 * open, it asks what to put there. A course is carried to another year, or
 * another place in its own; on the free board, anywhere.
 *
 * @param {{
 *   field: import('vue').Ref<HTMLElement>, scroller: import('vue').Ref<HTMLElement>,
 *   board: any, plan: import('vue').Ref<any>, zoom: import('vue').Ref<number>,
 * }} on `plan` is the drawing as placed
 */
export function usePenWork({ field, scroller, board, plan, zoom }) {
  /** Where the line comes from: the course, and whether it goes to what is after it or before it. */
  const source = shallowRef(null)
  /** The course carried, and where in it the hand holds it. */
  const carried = shallowRef(null)
  const point = shallowRef({ x: 0, y: 0 })
  /** The course under the hand. */
  const over = ref('')
  let last = null
  const { hold, letGo } = useHold(() => scroller.value)

  /** The hand on the board, from its reading start. */
  function pointOf({ clientX, clientY }) {
    const at = field.value.getBoundingClientRect()
    const rtl = document.documentElement.dir === 'rtl'
    return {
      x: (rtl ? at.right - clientX : clientX - at.left) / zoom.value,
      y: (clientY - at.top) / zoom.value,
    }
  }

  function follow(event) {
    last = event
    point.value = pointOf(event)
    const here = document.elementFromPoint(event.clientX, event.clientY)
    over.value = here?.closest('[data-course]')?.dataset.course ?? ''
  }

  /** Nothing comes of the line, or the course, the hand is at; tells whether there was one. */
  function cancel() {
    const busy = Boolean(source.value || carried.value)
    // The button may still be down: where it comes up is no press.
    if (letGo()) window.addEventListener('pointerup', swallowClick, { capture: true, once: true })
    source.value = null
    carried.value = null
    over.value = ''
    return busy
  }

  /* ---- A line ------------------------------------------------------------------------------------ */

  const ends = (id) => {
    const { id: from, way } = source.value
    return way === 'after' ? { from, to: id } : { from: id, to: from }
  }
  /** Why each course cannot be at the other end, or '': worked out once a line. */
  const shut = computed(
    () =>
      source.value &&
      new Map([...board.drawing.courses.keys()].map((id) => [id, board.why(ends(id))])),
  )

  function finish(id) {
    const line = id && ends(id)
    source.value = null
    over.value = ''
    if (line) board.draw(line)
  }

  /** Let go in the open: what should be there, for the line to go to? */
  function finishInTheOpen() {
    const { id: from, way } = source.value
    const spot = openSpot(point.value)
    source.value = null
    if (inside(last)) board.askFor(stageAt(point.value), { spot, tie: { id: from, way } })
  }

  /** From a side of a course; pressed and let go there, the next course pressed is the other end. */
  function wire(event, id, way) {
    if (event.button) return
    if (source.value && source.value.id !== id) {
      finish(id)
      return
    }
    const again = source.value?.way === way
    source.value = { id, way }
    follow(event)
    hold(event, {
      follow,
      end({ dragged, kept }) {
        if (!kept || (again && !dragged)) source.value = null
        else if (dragged && over.value) finish(over.value)
        else if (dragged) finishInTheOpen()
      },
    })
  }

  /** The same without a pointer: from a side chosen by the keyboard. */
  function aim(id, way) {
    const box = plan.value.boxes.get(id)
    source.value = { id, way }
    point.value = { x: box.x + (way === 'after' ? box.width + 40 : -40), y: box.y }
  }

  /** The line under the hand; over a course it may end at, as it would run to it. */
  const wired = computed(() => {
    if (!source.value) return null
    if (over.value && !shut.value.get(over.value)) {
      const pair = board.pen === 'equals'
      return { ...plan.value.run(ends(over.value), { pair, arrow: !pair }), taken: true }
    }
    const { id, way } = source.value
    const { x, y, width, height } = plan.value.boxes.get(id)
    const side = { x: x + (way === 'after' ? width : 0), y: y + height / 2 }
    return { d: reach(side, point.value), taken: false }
  })

  /* ---- A course ---------------------------------------------------------------------------------- */

  /** The year a place on the board is in: after the last, another one. None where there are no years. */
  function stageAt({ x }) {
    const { columns } = plan.value
    if (!columns.length) return null
    const last = columns.findLast((column) => column.stage !== null)
    const beyond = x > last.x + last.width + (last === columns.at(-1) ? 12 : Infinity)
    if (beyond && lastStage(board.drawing) < mostOf(board.drawing))
      return lastStage(board.drawing) + 1
    const away = (column) => Math.abs(column.x + column.width / 2 - x)
    return columns.reduce((near, one) => (away(one) < away(near) ? one : near)).stage
  }

  /** Where a new course stands when it is asked for at a place: around it. */
  const openSpot = ({ x, y }) => snapped({ x: x - 95, y: y - 32 })

  function inside({ clientX, clientY }) {
    const at = scroller.value.getBoundingClientRect()
    return clientX > at.left && clientX < at.right && clientY > at.top && clientY < at.bottom
  }

  /** Where the course that is carried would stand: its year and its place in it, or its spot. */
  const landing = computed(() => {
    if (!carried.value) return null
    const { id, grip } = carried.value
    const corner = { x: point.value.x - grip.x, y: point.value.y - grip.y }
    if (board.free) return { spot: snapped(corner) }
    const { step, boxes, head } = plan.value
    const stage = stageAt({ x: corner.x + boxes.get(id).width / 2 })
    return { stage, at: Math.max(0, Math.round((corner.y - head) / step)) }
  })

  function carry(event, id) {
    if (event.button || event.pointerType !== 'mouse' || source.value) return
    if (isStill(board.drawing.courses.get(id)) && !board.free) return
    hold(event, {
      follow,
      start(from) {
        const box = plan.value.boxes.get(id)
        const at = pointOf(from)
        carried.value = { id, grip: { x: at.x - box.x, y: at.y - box.y } }
      },
      end({ kept }) {
        if (!carried.value) return
        const to = landing.value
        carried.value = null
        over.value = ''
        if (!kept) return
        if (to.spot) board.spot(id, to.spot)
        else board.place(id, to.stage, to.at)
      },
    })
  }

  return {
    source,
    point,
    over,
    shut,
    wired,
    wire,
    aim,
    finish,
    follow,
    carried,
    landing,
    carry,
    /** The drawing with the course where it would be let go. */
    preview: (drawing) =>
      landing.value && !landing.value.spot
        ? moved(drawing, carried.value.id, landing.value.stage, landing.value.at)
        : drawing,
    /** Asked for where the hand is. */
    ask(event) {
      const here = pointOf(event)
      board.askFor(stageAt(here), { spot: openSpot(here) })
    },
    cancel,
  }
}

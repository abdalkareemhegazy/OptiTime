import { reactive, toRefs } from 'vue'
import {
  added,
  brought,
  drawn,
  erased,
  moved,
  refusal,
  removed,
  spotted,
  written,
} from '@/features/requirements/lib/drawing'
import { below } from '@/features/requirements/lib/mapLayout'
import { pasted } from '@/features/requirements/lib/pastedOn'
import { START } from '@/features/requirements/lib/picking'

let turn = 0

/**
 * What is put on the board: courses there are, one after another; a new one;
 * or a whole plan, pasted. Asked by a line let go in the open, each is tied to
 * the course the line came from.
 *
 * @param {{
 *   state: { pen: string, free: boolean, chosen: string }, drawing: import('vue').Ref<any>,
 *   act: (next: import('@/features/requirements/lib/drawing').Drawing) => void,
 *   choose: (key: string) => void, sheet: import('./departmentSheet').departmentSheet,
 * }} board
 */
export function useDrawingAdds({ state, drawing, act, choose, sheet }) {
  const adds = reactive({
    /**
     * Where something is being added: its year, its place on the free board,
     * the side of a course a line to it comes from (`tie`), or that it is a
     * `list`; and in `puts` each one put there, as it was before.
     */
    adding: null,
    /** What the list of courses is asked: kept from one asking to the next. */
    picking: { ...START },
    /** The last one put on the board, for the eye to find it. */
    latest: '',
  })

  /** The card that asks what to put somewhere. */
  function askFor(stage, where = {}) {
    choose('')
    adds.picking.q = ''
    adds.adding = { turn: (turn += 1), stage, puts: new Map(), ...where }
  }

  /** The line asked for, were it to go to this one. */
  const lineTo = (id) => {
    const { tie } = adds.adding
    const ends = tie.way === 'after' ? { from: tie.id, to: id } : { from: id, to: tie.id }
    return { ...ends, pen: state.pen }
  }

  /** The drawing with a course on it, finished with where it was asked for, and by what. */
  function put(id, next) {
    const { spot, tie } = adds.adding
    // What the course is tied to already, where the sheet knows it.
    let filled = sheet.arrived ? sheet.arrived(next, id) : next
    if (spot && state.free && !drawing.value.courses.has(id)) {
      filled = spotted(next, id, spot)
      // The next of them stands under it.
      adds.adding.spot = below(spot)
    }
    if (tie && !refusal(filled, lineTo(id))) filled = drawn(filled, lineTo(id))
    act(filled)
    adds.latest = id
  }

  /** A new one, and over the list it was asked from, the card to write it on. */
  function add(known) {
    const fresh = { ...sheet.fresh?.(state), ...known }
    const { id, drawing: next } = added(drawing.value, adds.adding.stage, fresh)
    put(id, next)
    state.chosen = id
  }

  /** One there is: brought from its department, moved from its year, or tied where it stands. */
  function bring(course) {
    const { stage, tie, puts } = adds.adding
    const before = drawing.value.courses.get(course.id)
    puts.set(course.id, before)
    // On a plan, one asked for in a term joins it there; one a line asks for stands outside it.
    const joins = sheet.kind === 'term' && !tie
    const onBoard = before ? drawing.value : brought(drawing.value, course)
    if (tie && before) put(course.id, drawing.value)
    else if (before || joins) put(course.id, moved(onBoard, course.id, stage, Infinity, state.into))
    else put(course.id, onBoard)
  }

  /** Pressed again, it is as it was before. */
  function takeBack(id) {
    const { tie, puts } = adds.adding
    const before = puts.get(id)
    puts.delete(id)
    if (!before) act(removed(drawing.value, id))
    else if (!tie) act(written(moved(drawing.value, id, before.stage), id, before))
    else {
      const { from, to } = lineTo(id)
      act(erased(erased(drawing.value, `${from}>${to}`), [from, to].sort().join('=')))
    }
  }

  return {
    ...toRefs(adds),
    askFor,
    lineTo,
    add,
    bring,
    takeBack,

    /** Another new one, beside the one just written. */
    another(course) {
      const spot = drawing.value.spots.get(course.id)
      askFor(course.stage, { spot: spot && below(spot) })
      add()
    },

    /** What a pasted plan makes of the drawing: to be looked at, and then done. */
    pasted(rows, elsewhere) {
      const made = pasted(drawing.value, rows, {
        stage: adds.adding?.stage ?? null,
        elsewhere,
        into: state.into,
        fresh: sheet.fresh?.(state),
      })
      // On a plan, each comes with the lines the university has of it.
      for (const { id } of made.courses) {
        if (sheet.arrived) made.drawing = sheet.arrived(made.drawing, id)
      }
      return made
    },
  }
}

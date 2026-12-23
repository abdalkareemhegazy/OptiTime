import { computed, inject, provide, shallowRef, watch } from 'vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlanDraft } from '@/features/rooms/model/composables/usePlanDraft'
import { usePlanMoves } from '@/features/rooms/model/composables/usePlanMoves'
import { usePlanStanding } from '@/features/rooms/model/composables/usePlanStanding'
import { floorKey } from '@/lib/plan/building'
import { providePlanSurface } from '@/lib/plan/usePlanSurface'
import { usePlanVisit } from '@/lib/plan/usePlanVisit'
import { useMouse } from '@/lib/useMedia'

const PLAN = Symbol.for('places plan')

/** The share of a room's week that is booked, of a hundred; one off the week has none. */
export const usedOf = (room) => (room.use ? room.percent : 0)

/** The drawing at work, for the parts of it. */
export const usePlan = () => inject(PLAN)

/**
 * The drawing at work: what stands where, the building it has gone into, the
 * room chosen, what is being drawn in place, and what is moved. Everything is
 * done where it stands, as far as the person may, and kept at once.
 *
 * @param {import('vue').Ref<HTMLElement | null>} root the drawing
 */
export function providePlan(root) {
  const { shown, can, about, places, rooms, visible, narrowed, marked, toggle } = usePlaces()
  const desk = usePlacesDesk()
  const { editor } = desk

  const spots = shallowRef(new Map())
  const standing = usePlanStanding({ places, rooms, editor, spots })
  const { site } = standing

  const moves = usePlanMoves({
    root,
    spots,
    marked,
    desk,
    placeOf: (id) => places.value.find((place) => place.id === id) ?? null,
    mayMove: (view) => can[view.kind].update.value && !editor.onPlan,
  })
  const { moving, putDown } = moves
  const draft = usePlanDraft({ root, editor, marked, starting: moves.cancel })
  const { go, flight } = usePlanVisit({ root, shown, leaving: () => (marked.value = '') })

  /** The building the drawing is in, with its rooms. */
  const house = computed(
    () =>
      site.value.plots.flatMap((plot) => plot.houses).find(({ place }) => place.id === shown.at) ??
      null,
  )
  /** The room chosen, while it is in sight: in the building gone into, or in none. */
  const chosen = computed(
    () =>
      standing.rooms.value.find(
        (room) =>
          room.id === marked.value && (room.branch === shown.at || room.branch === NO_BUILDING),
      ) ?? null,
  )
  watch(chosen, (room) => {
    if (!room && rooms.value.length) marked.value = ''
  })

  /** Whether a row is not among those asked for; none is, until the register is narrowed. */
  const kept = computed(() => new Set(visible.value.map((view) => view.id)))
  const isFaint = (view) =>
    narrowed.value && !view.drawn && view.side === about.value && !kept.value.has(view.id)

  /** What may be done to a room here: to somebody who only reads, a press opens its details. */
  const mayTouch = computed(() =>
    ['create', 'update', 'delete'].some((verb) => can.room[verb].value),
  )

  function choose(room) {
    // The floor of a room pressed is as good a place to put another as its own press.
    if (moving.value) return putDown(floorKey({ id: room.branch }, room.floor))
    if (!draft.leaveDraft()) return
    if (mayTouch.value) marked.value = marked.value === room.id ? '' : room.id
    else toggle(keyOf(room))
  }

  /** Waiting to be put somewhere else: a building among the campuses, as it is seen from outside. */
  function pickUp(view) {
    if (!draft.leaveDraft()) return
    moving.value = view
    if (view.kind === 'building') go('')
  }

  /** One step back: what is carried, what is drawn, what is chosen, then out of the building. */
  function back() {
    if (moves.cancel()) return
    if (editor.onPlan) draft.escape()
    else if (marked.value) marked.value = ''
    else go('')
  }

  const plan = {
    ...moves,
    ...draft,
    can,
    /** A mouse drags; a finger scrolls, and moves things with two presses. */
    drags: useMouse(),
    desk,
    editor,
    site,
    house,
    chosen,
    isFaint,
    go,
    choose,
    pickUp,
    back,
  }
  provide(PLAN, plan)
  // A window's light is as high as its room's week is busy.
  providePlanSurface({
    flight,
    over: moves.over,
    travels: moves.travels,
    windowOf: (room) => ({
      state: room.state,
      use: usedOf(room),
      faint: isFaint(room),
      title: `${room.code} · ${room.name}`,
    }),
  })
  return plan
}

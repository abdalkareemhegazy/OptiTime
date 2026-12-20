import { nextTick, ref, watch } from 'vue'

/** Where each kind is seen once it is kept; a campus, where its next building would stand. */
const SEEN = {
  room: (id) => `[data-room="${id}"]`,
  building: (id) => `[data-front="${id}"]`,
  campus: (id) => `[data-drop="campus:${id}"] .add`,
}

/**
 * Drawing in place: a campus, a building or a room begun where it would
 * stand, or changed where it stands, then kept or let go of. Words not kept
 * yet are never lost to another press, and the keyboard goes on from where
 * it was.
 *
 * @param {{ root: any, editor: any, marked: any, starting: () => void }} on
 *   `root` is the drawing, `marked` the room chosen on it, and `starting` what is let go of first
 */
export function usePlanDraft({ root, editor, marked, starting }) {
  /** Counted up each time something else is pressed over words not kept: the card says so. */
  const refusals = ref(0)
  /** What the drawing began from, to go back to: the room chosen then, and the press. */
  let from = { room: '', press: null }

  const seen = (kind, id) => id && root.value?.querySelector(SEEN[kind](id))
  /** The same press, though it was made anew since. */
  function pressAgain() {
    const { press } = from
    const says = press?.getAttribute('aria-label')
    if (press?.isConnected || !says) return press?.isConnected ? press : null
    return root.value?.querySelector(`[aria-label="${CSS.escape(says)}"]`)
  }
  /** The keyboard goes on from the first of these places that is there, or from the drawing. */
  async function goOnFrom(...places) {
    await nextTick()
    const to = places.reduce((found, find) => found || find(), null) ?? root.value
    to?.focus({ preventScroll: true })
  }

  function drop() {
    editor.discard()
    marked.value = from.room
  }
  function refuses() {
    if (editor.dirty) refusals.value += 1
    return editor.dirty
  }
  /** Something else is pressed: tells whether nothing is being drawn any more. */
  function leaveDraft() {
    if (!editor.onPlan) return true
    if (refuses()) return false
    drop()
    return true
  }
  /** Let go of from its card: the room chosen before is chosen again. */
  function letGo() {
    drop()
    const { room } = from
    return goOnFrom(pressAgain, () => seen('room', room))
  }
  /** Escape lets go of it while nothing is written. */
  const escape = () => refuses() || letGo()

  function draw(open) {
    if (!leaveDraft()) return
    from = { room: marked.value, press: document.activeElement }
    starting()
    marked.value = ''
    open()
  }

  // Kept, from its card or from its file, a room is the one chosen.
  watch(
    () => editor.kept,
    ({ kind, id }) => kind === 'room' && (marked.value = id),
  )
  async function keep() {
    const { kind } = editor
    const made = await editor.save()
    if (made) goOnFrom(() => seen(kind, made.id), pressAgain)
  }

  return {
    refusals,
    leaveDraft,
    letGo,
    escape,
    keep,
    drawRoom: (place, floor) => draw(() => editor.drawRoom(place.row, floor)),
    drawBuilding: (campus) =>
      draw(() => editor.openCreate('building', { campus_id: campus.id }, 'plan')),
    drawCampus: () => draw(() => editor.openCreate('campus', {}, 'plan')),
    redraw: (view) => draw(() => editor.openRow(view, { at: 'plan' })),
    drawLike: (room) => draw(() => editor.openLike(room, 'plan')),
  }
}

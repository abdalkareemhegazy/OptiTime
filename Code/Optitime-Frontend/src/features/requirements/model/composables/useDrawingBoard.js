import { computed, inject, markRaw, provide, reactive, shallowRef, toRefs, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  MAX_STAGE,
  drawn,
  erased,
  isBlank,
  isStill,
  looseOf,
  mostOf,
  moved,
  redrawn,
  refusal,
  removed,
  shared,
  spotted,
  tidied,
  withGrade,
  withOther,
  withWay,
  withStage,
  withoutStage,
  written,
  stageless,
} from '@/features/requirements/lib/drawing'
import { keep, kept, letGo } from '@/features/requirements/lib/drawingKept'
import { departmentSheet } from '@/features/requirements/model/composables/departmentSheet'
import { useDrawingAdds } from '@/features/requirements/model/composables/useDrawingAdds'
import { useDrawingHistory } from '@/features/requirements/model/composables/useDrawingHistory'
import { useDrawingSave } from '@/features/requirements/model/composables/useDrawingSave'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { localName } from '@/lib/names'

const KEY = 'pages.requirements.board'
const BOARD = Symbol.for('drawing board')
/** The hand has rested this long: what it drew is kept on the device. */
const REST = 600

/** The board the page made, for the parts of it. */
export const useBoard = () => inject(BOARD)

/**
 * The board a department's requirements are drawn on: what is drawn, the line
 * or the course whose card is shown, and what each thing the hand does makes
 * of it. Nothing is the university's until all of it is saved.
 *
 * @param {{ onSaved: (answer: any) => unknown, sheet?: typeof departmentSheet }} options
 *   `sheet` is what is drawn: a department's map, or a study plan
 */
export function useDrawingBoard({ onSaved, sheet = departmentSheet }) {
  const { t } = useI18n()
  const toast = useToast()
  const { counted, boardKey } = useRequirementWords()

  const state = reactive({
    open: false,
    /** What the next line says. */
    pen: 'needs',
    /** Drawn without years: courses stand where they are put. */
    free: false,
    /** The line, the pair or the course whose card is shown. */
    chosen: '',
    /** What was just done for the hand, in words. */
    said: '',
    /** Whether to let go of what is not saved. */
    asking: false,
    /** On a plan, the group a course put in it goes to. */
    into: '',
  })
  /** What the server has, as it was when the drawing began. */
  const answer = shallowRef(null)
  /** A drawing left unsaved on this device, until it is gone on with or let go. */
  const left = shallowRef(null)

  const history = useDrawingHistory()
  const { first, drawing } = history
  const changes = computed(() => (state.open ? sheet.changesOf(first.value, drawing.value) : []))
  const loose = computed(() => (state.open ? looseOf(drawing.value) : []))
  /** The courses there are elsewhere, to be chosen among. */
  const elsewhere = sheet.catalogue(
    () => state.open,
    () => answer.value,
  )
  const keptAs = () => sheet.keptAs(answer.value)

  const adds = useDrawingAdds({ state, drawing, act, choose, sheet })
  const saving = useDrawingSave({
    answer,
    first,
    drawing,
    begin,
    sheet,
    choose: look,
    async onSaved(data) {
      const saved = counted(`${KEY}.saved`, changes.value.length)
      toast.success(loose.value.length ? t(`${KEY}.looseLeft`, { saved }) : saved)
      letGo(keptAs())
      state.open = false
      await onSaved(data)
    },
  })

  function begin(from, drawings = [sheet.begun(from)], free = null) {
    answer.value = from
    history.begin(drawings)
    saving.forget()
    adds.adding.value = null
    Object.assign(state, { open: true, chosen: '', said: '', asking: false })
    // Where no course has a year yet, they are not asked for.
    const { courses } = drawing.value
    state.free = free ?? (courses.size > 0 && stageless(drawing.value).length === courses.size)
  }

  /* ---- Kept on the device until it is saved ----------------------------------------------------- */

  function open(from) {
    begin(from)
    const work = kept(keptAs())
    left.value = work && sheet.changesOf(work.first, work.drawing).length ? work : null
  }

  /** The drawing left, over the map as it is now. */
  function goOn() {
    const work = left.value
    left.value = null
    const fresh = sheet.begun(answer.value)
    begin(answer.value, [fresh, sheet.redrawnOver(fresh, work.first, work.drawing)], work.free)
  }
  function letLeftGo() {
    letGo(keptAs())
    left.value = null
  }

  let turn = 0
  watch(drawing, () => {
    window.clearTimeout(turn)
    if (!state.open || left.value) return
    turn = window.setTimeout(() => {
      if (!state.open) return
      const of = keptAs()
      if (changes.value.length) {
        keep(of, { first: first.value, drawing: drawing.value, free: state.free })
      } else letGo(of)
    }, REST)
  })

  /* ---- What the hand does ----------------------------------------------------------------------- */

  function act(next, same) {
    history.act(next, same)
    saving.forget()
    state.said = ''
    // Something else drawn, the one left is let go of.
    if (left.value && changes.value.length) letLeftGo()
  }

  function step(by) {
    history.step(by)
    const { courses, lines, pairs } = drawing.value
    state.said = ''
    const there = courses.has(state.chosen) || [...lines, ...pairs].some(isChosen)
    if (!there) state.chosen = ''
  }
  const isChosen = (tie) => tie.key === state.chosen

  /** A card opened; a course added and left with nothing written goes with its card. */
  function choose(key) {
    const before = drawing.value.courses.get(state.chosen)
    adds.adding.value = null
    if (key === state.chosen) return
    state.chosen = key
    if (before && isBlank(before)) act(removed(drawing.value, before.id))
  }

  /** A card opened over the list it was found in. */
  function look(key) {
    state.chosen = key
  }

  /** From a card over the list to the list; from there, or any other card, to none. */
  function back() {
    const asked = state.chosen ? adds.adding.value : null
    choose('')
    adds.adding.value = asked
  }

  const lastOf = (next, pen) => (pen === 'equals' ? next.pairs : next.lines).at(-1).key
  const why = (line) => refusal(drawing.value, { ...line, pen: state.pen })

  function draw(line) {
    if (why(line)) return
    const next = drawn(drawing.value, { ...line, pen: state.pen })
    act(next)
    choose(lastOf(next, state.pen))
  }

  function say(tie, pen) {
    const next = redrawn(drawing.value, tie, pen)
    act(next)
    state.chosen = lastOf(next, pen)
  }

  function erase(key = state.chosen) {
    const course = drawing.value.courses.get(key)
    if (course && !course.fresh && !course.brought) return
    act(course ? removed(drawing.value, key) : erased(drawing.value, key))
    state.chosen = ''
  }

  /** A step with the arrows: to the next year, or the next place in its own. */
  function nudge(id, across, down) {
    const course = drawing.value.courses.get(id)
    if (isStill(course)) return
    const { ids } = drawing.value.columns.find((column) => column.ids.includes(id))
    const stage = course.stage + across
    if (down) act(moved(drawing.value, id, course.stage, Math.max(0, ids.indexOf(id) + down)))
    else if (course.stage && stage > 0 && stage <= mostOf(drawing.value)) {
      act(moved(drawing.value, id, stage, Infinity, state.into))
    }
  }

  /** A pasted plan put on the board, all of it as one thing done; with no years in it, they are asked for later. */
  function paste({ drawing: next, courses }) {
    act(next)
    adds.adding.value = null
    if (courses.some(({ row }) => row.year)) state.free = false
    state.said = counted(`${KEY}.paste.done`, courses.length)
  }

  /** A year for every course that has none, from the lines between them. */
  function share() {
    const count = stageless(drawing.value).length
    act(shared(drawing.value))
    Object.assign(state, { free: false, chosen: '', said: counted(boardKey('shared'), count) })
  }

  /* ---- Saved, or let go ---------------------------------------------------------------------------- */

  function save() {
    // The card of a new course left blank is no course.
    if (drawing.value.courses.get(state.chosen)?.fresh) choose('')
    if (changes.value.length) return saving.save()
    if (loose.value.length) saving.error.value = t(`${KEY}.errors.loose`)
    else state.open = false
    return undefined
  }

  function requestClose() {
    if (saving.saving.value) return
    if (changes.value.length) state.asking = true
    else state.open = false
  }

  function discard() {
    letGo(keptAs())
    state.open = false
  }

  /** What only this sheet does: a plan's groups, and its courses joining and leaving it. */
  const own = sheet.extend?.({ state, drawing, first, answer, act, choose }) ?? {}

  const board = reactive({
    ...own,
    // Its parts are components and rules, not state.
    sheet: markRaw(sheet),
    ...toRefs(state),
    ...adds,
    ...saving,
    ...history,
    answer,
    changes,
    loose,
    left,
    elsewhere,
    most: computed(() => (state.open ? mostOf(drawing.value) : MAX_STAGE)),
    stageless: computed(() => (state.open ? stageless(drawing.value).length : 0)),
    open,
    isOpen: computed(() => state.open),
    goOn,
    letLeftGo,
    choose,
    look,
    back,
    /** A course's name, or that it is a new one; of one taken out, as it was. */
    nameOf: (id) =>
      localName(drawing.value.courses.get(id) ?? first.value.courses.get(id)) ||
      t(`${KEY}.newCourse`),
    why,
    draw,
    say,
    erase,
    paste,
    write: (id, what) => act(written(drawing.value, id, what), `write ${id}`),
    place: (id, stage, at) => act(moved(drawing.value, id, stage, at, state.into)),
    spot: (id, spot) => act(spotted(drawing.value, id, spot)),
    nudge,
    grade: (key, grade) => act(withGrade(drawing.value, key, grade)),
    way: (key, way) => act(withWay(drawing.value, key, way)),
    stand: (line, other) => act(withOther(drawing.value, line, other)),
    addStage: () => act(withStage(drawing.value)),
    dropStage: () => act(withoutStage(drawing.value)),
    share,
    tidy: () => act(tidied(drawing.value)),
    undo: () => step(-1),
    redo: () => step(1),
    save,
    requestClose,
    keep: () => (state.asking = false),
    discard,
  })
  provide(BOARD, board)
  return board
}

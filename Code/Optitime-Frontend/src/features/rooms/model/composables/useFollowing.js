import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { suggestedCode } from '@/features/rooms/lib/placeDrafts'
import { examFollows, follow } from '@/features/rooms/lib/roomDrafts'
import { roomOn } from '@/features/rooms/lib/roomNumbers'
import { haveWords } from '@/i18n'
import { codeText } from '@/lib/names'

/** The fields that follow the rest until they are set by hand, under what each is called in `own`. */
const FOLLOWS = {
  code: 'code',
  floor: 'floor',
  exam_capacity: 'exam',
  is_schedulable: 'flags',
  is_bookable: 'flags',
}
/** What a room's follow. */
const LEADS = ['name_ar', 'name_en', 'type', 'capacity', 'building_id']
/** What a room drawn takes from its kind until it is written by hand. */
const OF_KIND = ['name_ar', 'name_en', 'capacity']

/** Nothing is set by hand yet in what is new. */
export const FRESH = { code: false, floor: false, exam: false, flags: false }
/** On the drawing a room is numbered where it stands: its floor, and the code after its neighbours'. */
export const STANDS = { ...FRESH, code: true, floor: true }
/** What there already is keeps its own, and so does one like it. */
export const KEPT = { ...STANDS, flags: true }

/**
 * What follows what as a campus, building or room is described: until it is
 * typed by hand, a campus's or building's code follows its English name, and
 * a room's code, floor, exam seats and switches what it is said to be. A
 * room drawn on a floor goes on as its neighbours do.
 *
 * @param {{ draft: any, state: any, rowsOf: (kind: string) => any[], faculties: any }} of
 *   `rowsOf` gives the rows there are of a kind
 */
export function useFollowing({ draft, state, rowsOf, faculties }) {
  const { t } = useI18n()

  const own = { ...FRESH }
  /** A new room's neighbours on the drawing, and which of its words were written by hand. */
  let beside = null
  let written = new Set()

  /** The codes of the other rooms. */
  const taken = computed(
    () =>
      new Set(
        rowsOf('room')
          .filter((row) => row.id !== state.saved?.id)
          .map((row) => codeText(row.code)),
      ),
  )
  const follows = () =>
    follow(draft, own, {
      buildingCode: rowsOf('building').find((row) => row.id === draft.building_id)?.code ?? '',
      taken: taken.value,
    })

  /**
   * A draft begins: what of it is set already, and whose neighbour it is.
   * Exam seats that are what the seats would give go on following them.
   */
  function begin(set, among = null) {
    Object.assign(own, set)
    beside = among
    written = new Set()
    if (state.kind !== 'room') return
    own.exam = set.flags && !examFollows(draft)
    follows()
  }

  const facultyOf = (departmentId) =>
    faculties.value.find((faculty) =>
      faculty.departments.some((department) => department.id === departmentId),
    )?.id ?? ''

  function afterRoom(field, value) {
    // A department is in its faculty; another faculty is not the department's.
    if (field === 'department_id' && value) draft.faculty_id = facultyOf(value)
    if (field === 'faculty_id' && facultyOf(draft.department_id) !== value) draft.department_id = ''
    if (field === 'type' && beside) {
      const suggested = roomOn(beside, { type: value })
      for (const one of OF_KIND) if (!written.has(one)) draft[one] = suggested[one]
    }
    if (LEADS.includes(field)) follows()
  }

  /** A field was set by hand: it is the person's from now on, and what follows it goes after it. */
  function after(field, value) {
    written.add(field)
    if (FOLLOWS[field]) own[FOLLOWS[field]] = true
    if (state.kind === 'room') afterRoom(field, value)
    else if (field === 'name_en' && !own.code) {
      draft.code = suggestedCode(state.kind, value, rowsOf(state.kind), state.saved?.id)
    }
  }

  /** What a kind of room is called in either language: the first of its kind in a building is named by it. */
  const called = (type) =>
    Object.fromEntries(
      ['ar', 'en'].map((locale) => [
        locale,
        t(`pages.roomsManagement.types.${type}`, {}, { locale }),
      ]),
    )
  /** The rooms a new one on a floor goes on from, once the words of both languages are here. */
  async function neighbours(building, floor) {
    await Promise.all(['ar', 'en'].map(haveWords))
    return { building, floor, rooms: rowsOf('room'), taken: taken.value, called }
  }

  return { taken, begin, after, neighbours }
}

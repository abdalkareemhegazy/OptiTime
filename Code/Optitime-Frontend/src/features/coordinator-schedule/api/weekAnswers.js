import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'

/**
 * What the server leaves out of its largest answers, put back.
 *
 * A term's week is three thousand lectures and may have thousands of soft
 * conflicts. A week (`WeekLectures` on the server) comes as short rows, and
 * beside them the courses, rooms, teachers, departments and buildings they
 * belong to, each named once, by id. A conflict says only what sets it apart
 * from nearly all the others.
 */

/** A group's entities by id, each object made once however many lectures share it. */
function entities(week, group) {
  const rows = week?.[group] ?? {}
  const made = new Map()
  return (id) => {
    if (!id || !rows[id]) return null
    if (!made.has(id)) made.set(id, { id, ...rows[id] })
    return made.get(id)
  }
}

/** The lectures in the board's shape, each with the names it is known by. */
export function lecturesOf(week) {
  const courseOf = entities(week, 'courses')
  const roomOf = entities(week, 'rooms')
  const teacherOf = entities(week, 'teachers')
  const departmentOf = entities(week, 'departments')
  const buildingOf = entities(week, 'buildings')

  return (Array.isArray(week?.lectures) ? week.lectures : []).map((lecture) => {
    const course = courseOf(lecture.course_id)
    const room = roomOf(lecture.room_id)
    const teacher = teacherOf(lecture.teacher_id)
    return {
      id: lecture.id,
      day: lecture.day,
      start: lecture.start,
      end: lecture.end,
      week_pattern: normalizeWeeks(lecture.weeks),
      is_locked: Boolean(lecture.locked),
      course_id: lecture.course_id,
      course_offering_id: lecture.offering_id,
      section_id: lecture.section_id,
      section_instructor_id: lecture.assignment_id,
      instructor_id: lecture.teacher_id,
      room_id: lecture.room_id,

      // Arabic leads, as in the rest of the interface; both names are there for
      // whoever shows them in the language on screen (`nameSessionsFor`).
      course_code: course?.code ?? '',
      course_name: course?.name_ar || course?.name_en || '',
      course_name_ar: course?.name_ar ?? '',
      course_name_en: course?.name_en ?? '',
      course_level: Number(course?.level) || 0,
      department_id: course?.department_id ?? '',
      department_code: departmentOf(course?.department_id)?.code ?? '',
      department: departmentOf(course?.department_id),

      section_name: lecture.section_name || lecture.section_number || '',
      section_type: lecture.section_type,
      section_component: lecture.component ?? '',
      section_capacity: lecture.capacity,
      is_lab: lecture.section_type === 'lab',

      room_code: room?.code ?? '',
      room_name: room?.name_ar || room?.name_en || '',
      room_name_ar: room?.name_ar ?? '',
      room_name_en: room?.name_en ?? '',
      room_capacity: Number(room?.capacity) || 0,
      building: buildingOf(room?.building_id),

      instructor_name: teacher?.name ?? '',
      instructor_name_en: teacher?.name_en ?? '',
      instructor_department: departmentOf(teacher?.department_id),
      instructor_max_hours: teacher?.max_hours ?? null,

      students_count: lecture.seated,
      open_comments: week.comments?.[lecture.id]?.open ?? 0,
    }
  })
}

/** What a version's conflicts name by id, read from its own week. */
export function namesOf(week) {
  return {
    lectures: Object.fromEntries(lecturesOf(week).map((lecture) => [lecture.id, lecture])),
    rooms: week?.rooms ?? {},
    teachers: week?.teachers ?? {},
  }
}

const USUAL_CONFLICT = {
  severity: 'soft',
  rule: null,
  movable: true,
  status: 'open',
  note: null,
  ignored_by: null,
  ignored_at: null,
}

/** The conflicts of an answer, each whole. */
export function conflictsOf(list) {
  return (Array.isArray(list) ? list : []).map((conflict) => ({ ...USUAL_CONFLICT, ...conflict }))
}

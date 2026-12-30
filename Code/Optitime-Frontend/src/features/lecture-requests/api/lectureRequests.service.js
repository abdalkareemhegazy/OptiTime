import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/** A date as the server keeps it, `YYYY-MM-DD`. */
const toYmd = (value) => `${value ?? ''}`.slice(0, 10)

/**
 * Who teaches a covered apology's lecture now (Phase 6, step 9): the
 * substitution's state (confirmed, proposed, needed when the substitute fell
 * through, released when there is none), the substitute, and whether the
 * lecture is still held.
 */
function normalizeCover(raw) {
  if (!raw || typeof raw !== 'object') return null
  const sub = raw.substitute && typeof raw.substitute === 'object' ? raw.substitute : null
  return {
    state: `${raw.state || 'released'}`,
    substitute: sub ? { name: `${sub.name || ''}`, name_en: `${sub.name_en || ''}` } : null,
    sitting_status: raw.sitting_status ? `${raw.sitting_status}` : '',
  }
}

export function normalizeLectureRequestRow(raw) {
  if (!raw || typeof raw !== 'object') return null
  const sess = raw.schedule_session ?? raw.scheduleSession ?? {}
  const co = sess.course_offering ?? sess.courseOffering ?? {}
  const course = co.course && typeof co.course === 'object' ? co.course : {}
  const si = sess.section_instructor ?? sess.sectionInstructor ?? {}
  const section = si.section && typeof si.section === 'object' ? si.section : {}
  const inst = raw.instructor && typeof raw.instructor === 'object' ? raw.instructor : {}
  const instUser = inst.user && typeof inst.user === 'object' ? inst.user : {}

  const code = `${course.code || ''}`.trim()
  // The course was always labelled with its English name, so an Arabic screen
  // showed "CS101 — Programming 1". Both names are carried, and the label
  // leads with Arabic because that is the language the app opens in.
  const nameAr = `${course.name_ar || course.name || ''}`.trim()
  const nameEn = `${course.name_en || course.name || ''}`.trim()
  const label = (name) =>
    [code, name].filter(Boolean).join(' — ') || `${raw.schedule_session_id || ''}`.trim()

  const id = `${raw.id || ''}`.trim()
  if (!id) return null

  // The lecture the request is about. All of this already travels with the
  // session and was being dropped, so the screens could name the course but
  // never which sitting of it — nor check that an apology falls on its weekday.
  const room = sess.room && typeof sess.room === 'object' ? sess.room : {}
  const rawRequestedRoom = raw.requested_room ?? raw.requestedRoom
  const requestedRoom =
    rawRequestedRoom && typeof rawRequestedRoom === 'object' ? rawRequestedRoom : {}
  const clock = (value) => `${value ?? ''}`.slice(0, 5)

  return {
    id,
    lecture_day: `${sess.day_value || ''}`.trim().toLowerCase(),
    lecture_start: clock(sess.start_time),
    lecture_end: clock(sess.end_time),
    // Arabic first: `name` is an accessor that resolves to English, and it is
    // not serialised at all when the room arrives as a plain model.
    room_name: `${room.name_ar || room.name_en || room.name || ''}`.trim(),
    schedule_session_id: `${raw.schedule_session_id || ''}`.trim(),
    instructor_id: `${raw.instructor_id || ''}`.trim(),
    instructor_name: `${instUser.full_name || instUser.name || inst.name || ''}`.trim(),
    request_type: raw.request_type === 'makeup' ? 'makeup' : 'apology',
    requested_date: toYmd(raw.requested_date),
    // What a make-up proposes: its hours, and a room when it asks for one.
    requested_start: clock(raw.requested_start),
    requested_end: clock(raw.requested_end),
    requested_room_id: `${raw.requested_room_id || ''}`.trim(),
    requested_room_name:
      `${requestedRoom.name_ar || requestedRoom.name_en || requestedRoom.name || ''}`.trim(),
    reason_code: `${raw.reason_code || ''}`.trim(),
    // The dated sitting it is about, and who teaches it when covered (step 9).
    class_session_id: `${raw.class_session_id || ''}`.trim(),
    cover: normalizeCover(raw.cover),
    note: raw.note != null ? String(raw.note) : '',
    status: `${raw.status || 'pending'}`.trim(),
    review_note: raw.review_note != null ? String(raw.review_note) : '',
    reviewed_at: raw.reviewed_at ?? null,
    course_code: code,
    course_name_ar: nameAr,
    course_name_en: nameEn,
    course_label: label(nameAr || nameEn),
    course_label_en: label(nameEn || nameAr),
    section_label: `${section.section_name || section.id || ''}`.trim(),
  }
}

const rowsOf = (data) =>
  (Array.isArray(data) ? data : []).map(normalizeLectureRequestRow).filter(Boolean)

/**
 * Requests to miss a lecture or to repeat one: a teacher's own, and for the
 * coordinator everyone's, decided or covered with a substitute.
 */
export const lectureRequestsService = {
  async instructorList(get = read) {
    return rowsOf(await get('/instructor/lecture-requests'))
  },

  async coordinatorList(get = read) {
    return rowsOf(await get('/coordinator/lecture-requests'))
  },

  /**
   * @param {{ schedule_session_id: string, request_type: string, requested_date: string, note?: string, reason_code?: string, requested_start?: string, requested_end?: string, requested_room_id?: string }} asked
   */
  async instructorCreate(asked) {
    const { data } = await apiJson('/instructor/lecture-requests', {
      method: 'POST',
      json: {
        schedule_session_id: asked.schedule_session_id,
        request_type: asked.request_type,
        requested_date: toYmd(asked.requested_date),
        // A make-up proposes its hours, and a room when it asks for one.
        ...(asked.request_type === 'makeup' && {
          requested_start: asked.requested_start || null,
          requested_end: asked.requested_end || null,
          requested_room_id: asked.requested_room_id || null,
        }),
        reason_code: asked.reason_code || null,
        note: asked.note?.trim() || null,
      },
    })
    return normalizeLectureRequestRow(data)
  },

  async instructorUpdate(id, { requested_date: date, note }) {
    const { data } = await apiJson(`/instructor/lecture-requests/${id}`, {
      method: 'PUT',
      json: { requested_date: toYmd(date), note: note?.trim() ?? null },
    })
    return normalizeLectureRequestRow(data)
  },

  async instructorDelete(id) {
    await apiJson(`/instructor/lecture-requests/${id}`, { method: 'DELETE' })
  },

  async coordinatorUpdate(id, { status, review_note: note }) {
    const { data } = await apiJson(`/coordinator/lecture-requests/${id}`, {
      method: 'PUT',
      json: { status, review_note: note?.trim() ?? null },
    })
    return normalizeLectureRequestRow(data)
  },

  /**
   * The teachers free to stand in for an apology's lecture, best first:
   * `{ sitting, locked, candidates, left_out, total, cover }`.
   */
  async coordinatorSubstitutes(id) {
    const { data } = await apiJson(`/coordinator/lecture-requests/${id}/substitutes`, {
      skipLoading: true,
    })
    return data ?? {}
  },

  /** The apology covered by a substitute: the lecture is theirs that day, and the students are told. */
  async coordinatorCover(id, { substituteId, reviewNote = '' }) {
    const { data } = await apiJson(`/coordinator/lecture-requests/${id}/substitute`, {
      method: 'POST',
      skipLoading: true,
      json: { substitute_id: substituteId, review_note: reviewNote || null },
    })
    return normalizeLectureRequestRow(data)
  },
}

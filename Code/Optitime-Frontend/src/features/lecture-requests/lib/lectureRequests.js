/**
 * What a lecture request is, and what the server says when it refuses one.
 *
 * A request has three outcomes — waiting, approved, refused — but the API also
 * took the word "accepted" for the same thing as "approved", so a row could
 * come back in a state no screen had wording for. Everything is read through
 * one vocabulary here.
 */

const KEY = 'pages.coordinatorLectureRequests'

/**
 * `covered`: an apology answered with a substitute teaching the lecture
 * instead of calling it off (Phase 6, step 9).
 */
export const STATUSES = Object.freeze(['pending', 'covered', 'approved', 'rejected'])

export const TYPES = Object.freeze(['apology', 'makeup'])

export const STATUS_ICONS = Object.freeze({
  pending: 'bi bi-hourglass-split',
  covered: 'bi bi-person-check',
  approved: 'bi bi-check2-circle',
  rejected: 'bi bi-x-octagon',
})

export const TYPE_ICONS = Object.freeze({
  apology: 'bi bi-person-dash',
  makeup: 'bi bi-arrow-repeat',
})

/** One outcome, one word: rows stored as "accepted" read as approved. */
function canonicalStatus(status) {
  const value = String(status ?? 'pending')
    .trim()
    .toLowerCase()
  if (value === 'accepted') return 'approved'
  return STATUSES.includes(value) ? value : 'pending'
}

export function isPending(row) {
  return canonicalStatus(row?.status) === 'pending'
}

/** Why a teacher cannot give a lecture, as the server stores it. */
const REASONS = Object.freeze(['illness', 'official_duty', 'conference', 'family', 'other'])

/** A row as the page works with it, whatever the server called its state. */
export function decorateRequest(row) {
  const status = canonicalStatus(row?.status)
  const type = TYPES.includes(row?.request_type) ? row.request_type : 'apology'
  const start = String(row?.requested_start ?? '').slice(0, 5)
  const end = String(row?.requested_end ?? '').slice(0, 5)

  const cover = row?.cover && typeof row.cover === 'object' ? row.cover : null
  // Covered, but the substitute fell through (or the lecture went): it is decided again.
  const coverLost = status === 'covered' && (!cover || cover.state !== 'confirmed')

  return {
    ...row,
    status,
    type,
    cover,
    coverLost,
    // An apology waiting, or covered with nobody teaching it now, may be given a substitute.
    canCover: type === 'apology' && (status === 'pending' || coverLost),
    pending: status === 'pending',
    reviewed: status !== 'pending',
    note: String(row?.note ?? '').trim(),
    reviewNote: String(row?.review_note ?? '').trim(),
    // What a make-up proposes, so it can be approved as it stands rather than
    // turned into a conversation about when and where. Null for an older
    // request that only ever carried a date.
    proposal:
      type === 'makeup' && start && end
        ? { time: `${start} – ${end}`, room: String(row?.requested_room_name ?? '').trim() }
        : null,
    reason: REASONS.includes(row?.reason_code) ? row.reason_code : '',
  }
}

/** The counts the page shows above the list, over the whole trail of requests. */
export function summarize(rows) {
  const counts = {
    total: rows.length,
    pending: 0,
    covered: 0,
    approved: 0,
    rejected: 0,
    apologies: 0,
    makeups: 0,
  }

  for (const row of rows) {
    counts[canonicalStatus(row.status)] += 1
    if (row.type === 'makeup') counts.makeups += 1
    else counts.apologies += 1
  }

  return counts
}

/**
 * The rows that match what has been chosen, searched over the things a person
 * would actually type: the teacher, the course, the section, the reason.
 */
export function filterRequests(rows, { status = 'all', type = 'all', search = '' } = {}) {
  const term = String(search ?? '')
    .trim()
    .toLowerCase()

  return rows.filter((row) => {
    if (status !== 'all' && row.status !== status) return false
    if (type !== 'all' && row.type !== type) return false
    if (!term) return true

    return [
      row.instructor_name,
      row.course_label,
      row.course_label_en,
      row.course_code,
      row.section_label,
      row.note,
      row.reviewNote,
      row.requested_date,
    ].some((field) =>
      String(field ?? '')
        .toLowerCase()
        .includes(term),
    )
  })
}

/** Waiting first, then by the date being asked for. */
export function sortRequests(rows) {
  return [...rows].sort((a, b) => {
    if (a.pending !== b.pending) return a.pending ? -1 : 1
    return String(a.requested_date).localeCompare(String(b.requested_date))
  })
}

/**
 * Why a review was refused, as a key the page can say in its own words.
 *
 * The page used to show one generic "could not save" for everything, including
 * the one refusal that has a real explanation: the request had already been
 * decided, by someone else or in another tab.
 */
export function reviewErrorKey(error) {
  const code = error?.data?.code
  if (code === 'not_pending' || code === 'LR_NOT_PENDING') return `${KEY}.errors.notPending`

  const status = Number(error?.status)
  if (status === 403) return `${KEY}.errors.forbidden`
  if (status === 404) return `${KEY}.errors.missing`
  if (status === 422) return `${KEY}.errors.invalid`
  if (status === 0 || Number.isNaN(status)) return `${KEY}.errors.offline`

  return `${KEY}.errors.reviewFailed`
}

/** The state the server says the row is really in, when it refuses a review. */
export function refusedStatus(error) {
  const status = error?.data?.status
  return status ? canonicalStatus(status) : ''
}

const MY_KEY = 'pages.instructorLectureRequests'

/**
 * Why a teacher's own change was refused, in words that fit what they did.
 *
 * Editing a waiting request has to clear the same bar as creating one — the
 * date must still be ahead, still fall on the lecture's weekday, still sit
 * inside the term, and still not repeat a request already waiting. The page
 * used to answer every one of those with "it may no longer be pending", which
 * names the wrong reason and sends the reader looking in the wrong place.
 *
 * @param {'update'|'delete'} action
 * @returns {{ key: string, values: Record<string, string> }}
 */
export function myRequestError(error, action = 'update') {
  const data = error?.data && typeof error.data === 'object' ? error.data : {}
  const code = `${data.code || ''}`.trim()
  const plain = (key) => ({ key: `${MY_KEY}.errors.${key}`, values: {} })

  if (code === 'not_pending') return plain('notPending')
  if (code === 'requested_date_not_future') return plain('notFuture')
  if (code === 'duplicate') return plain('duplicate')
  // A substitute teaches that lecture on that date already (Phase 6, step 9).
  if (code === 'covered') return plain('covered')
  // A week the lecture is not held in (Phase 6, step 6).
  if (code === 'off_week') return plain('offWeek')
  // Called off or moved by the coordinator already (Phase 6, step 9).
  if (code === 'called_off') return plain('calledOff')
  if (code === 'day_mismatch') {
    // The day arrives as a short value; the page turns it into a day name.
    return { key: `${MY_KEY}.errors.dayMismatch`, values: { day: `${data.day || ''}`.trim() } }
  }
  if (code === 'outside_semester' || code === 'outside_teaching') {
    return {
      key: `${MY_KEY}.errors.${code === 'outside_teaching' ? 'outsideTeaching' : 'outsideSemester'}`,
      values: { start: `${data.start_date || ''}`, end: `${data.end_date || ''}` },
    }
  }
  if (code === 'on_holiday') {
    const holiday = data.holiday && typeof data.holiday === 'object' ? data.holiday : {}
    return {
      key: `${MY_KEY}.errors.onHoliday`,
      values: { name_ar: `${holiday.name_ar || ''}`, name_en: `${holiday.name_en || ''}` },
    }
  }
  if (code === 'during_exams') {
    const period = data.exam_period && typeof data.exam_period === 'object' ? data.exam_period : {}
    return {
      key: `${MY_KEY}.errors.duringExams`,
      values: { name_ar: `${period.name_ar || ''}`, name_en: `${period.name_en || ''}` },
    }
  }

  const status = Number(error?.status)
  if (status === 403) return plain('forbidden')
  if (status === 404) return plain('missing')
  if (status === 422) return plain('invalid')
  if (status === 0 || Number.isNaN(status)) return plain('offline')

  return plain(action === 'delete' ? 'deleteFailed' : 'updateFailed')
}

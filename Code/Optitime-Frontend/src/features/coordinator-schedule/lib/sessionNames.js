/**
 * A lecture's course and room, in the language being read.
 *
 * The mappers carry both names on every session and leave `course_name` and
 * `room_name` on the Arabic one, because that is the language the app opens in.
 * Reading those directly meant switching to English changed the interface
 * around a timetable that stayed in Arabic; the names have to be chosen where
 * they are rendered, not where the session was fetched, or a language change
 * cannot reach them.
 */

function pick(ar, en, locale) {
  const arabic = `${ar || ''}`.trim()
  const english = `${en || ''}`.trim()
  return locale === 'ar' ? arabic || english : english || arabic
}

/** The same session with its course and room named for this locale. */
export function nameSessionFor(session, locale) {
  if (!session) return session
  return {
    ...session,
    course_name:
      pick(session.course_name_ar, session.course_name_en, locale) || session.course_name || '',
    room_name: pick(session.room_name_ar, session.room_name_en, locale) || session.room_name || '',
  }
}

/** The whole week, named for this locale. */
export function nameSessionsFor(sessions, locale) {
  return (Array.isArray(sessions) ? sessions : []).map((item) => nameSessionFor(item, locale))
}

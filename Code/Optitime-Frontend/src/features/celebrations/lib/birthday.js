/**
 * A student's birthday, on the day as their own device counts it.
 *
 * The server sends only the month and day ("MM-DD"), never the year, and the
 * day is read from this device's clock, so a student greeted just after
 * midnight is greeted on their day, whatever the server's time zone.
 */

function isLeap(year) {
  return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0
}

/** Whether "MM-DD" falls on the given day; 29 February is kept on the 28th in other years. */
export function isBirthday(monthDay, day = new Date()) {
  const match = /^(\d{2})-(\d{2})$/.exec(String(monthDay ?? ''))
  if (!match) return false
  const month = Number(match[1])
  const date = Number(match[2])
  const todayMonth = day.getMonth() + 1
  const todayDate = day.getDate()
  if (month === todayMonth && date === todayDate) return true
  return (
    month === 2 && date === 29 && todayMonth === 2 && todayDate === 28 && !isLeap(day.getFullYear())
  )
}

/** Names that are two words in Arabic: «عبد الرحمن», «أبو بكر». */
const COMPOUND = ['عبد', 'أبو', 'ابو']

/** The name a greeting calls someone by: the first of their names, in the reader's language. */
export function firstName(user, locale = 'ar') {
  const english = locale === 'en' ? String(user?.name_en ?? '').trim() : ''
  const full = english || String(user?.name ?? user?.full_name ?? '').trim()
  const words = full.split(/\s+/).filter(Boolean)
  if (!words.length) return ''
  if (COMPOUND.includes(words[0]) && words[1]) return `${words[0]} ${words[1]}`
  return words[0]
}

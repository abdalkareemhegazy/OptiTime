import { apiBlob, apiJson, saveBlob } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { mapCalendar } from '@/features/academic-calendar/lib/calendarEvents'

export const academicCalendarService = {
  /** What this person sees between two days. */
  async getEvents({ from, to, lectures = false }, get = read) {
    return mapCalendar(
      await get(`/calendar/events${queryOf({ from, to, lectures: lectures ? 1 : '' })}`),
    )
  },

  /** The same, as an .ics file handed to the browser. */
  async download({ from, to, lectures = true }) {
    const { blob, fileName } = await apiBlob(
      `/calendar/events.ics${queryOf({ from, to, lectures: lectures ? 1 : 0 })}`,
      { fileName: 'optitime-calendar.ics' },
    )
    saveBlob(blob, fileName)
  },

  /** This person's subscription address, without its secret: only when it was made and used. */
  async getFeed() {
    const { data } = await apiJson('/calendar/feed', { skipLoading: true })
    return data?.feed ?? null
  },

  /** A new address, replacing any before it. Its full form comes back this once. */
  async createFeed(withLectures) {
    const { data } = await apiJson('/calendar/feed', {
      method: 'POST',
      json: { with_lectures: Boolean(withLectures) },
    })
    return { feed: data?.feed ?? null, url: data?.url ?? '' }
  },

  async deleteFeed() {
    await apiJson('/calendar/feed', { method: 'DELETE' })
    return true
  },
}

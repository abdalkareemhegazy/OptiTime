import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { semestersService } from '@/features/semesters/api/semesters.service'

const NOTHING = { semesters: [], years: [], holidays: [], windowKinds: [] }

/**
 * Academic years and their terms, with what each term holds and the phase it
 * is in, and the holidays each year's days are read against: the years and
 * terms page in one answer.
 *
 * The timetable board reads `semesters` and `ensureInitialized` from here, so
 * those keep their names. Failures are thrown rather than swallowed: a load
 * that went wrong used to leave every screen believing there was no term at
 * all. Whatever changes, the answer is read again: making a term current
 * switches another off, and a holiday moves the days a term loses.
 */
export const useSemestersStore = defineStore('semesters', () => {
  const semesters = shallowRef([])
  const years = shallowRef([])
  const holidays = shallowRef([])
  const windowKinds = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    semestersService.register,
    (answer) => {
      semesters.value = answer.semesters
      years.value = answer.years
      holidays.value = answer.holidays
      windowKinds.value = answer.windowKinds
    },
    NOTHING,
  )

  /** Does `change`, then reads the page again; throws the API error, which the caller words. */
  async function changed(change) {
    const result = await change()
    await refresh()
    return result
  }

  /** @returns {Promise<object>} the saved term, as the list now gives it */
  const saveSemester = (id, draft) =>
    changed(() => semestersService.saveSemester(id, draft)).then(
      (saved) => semesters.value.find((item) => item.id === saved.id) ?? saved,
    )

  /** @returns {Promise<number>} how many other terms were switched off */
  const makeCurrent = (id) =>
    changed(() => semestersService.makeCurrent(id)).then(({ switchedOff }) => switchedOff)

  const deleteSemester = (id) => changed(() => semestersService.deleteSemester(id))

  /** A refused move carries its checks in `details`. */
  const transition = (id, to, comment, periodId) =>
    changed(() => semestersService.transition(id, to, comment, periodId))

  const saveYear = (id, draft) => changed(() => semestersService.saveYear(id, draft))
  const makeYearCurrent = (id) => changed(() => semestersService.makeYearCurrent(id))
  const deleteYear = (id) => changed(() => semestersService.deleteYear(id))

  const saveHoliday = (id, draft) => changed(() => semestersService.saveHoliday(id, draft))
  const deleteHoliday = (id) => changed(() => semestersService.deleteHoliday(id))

  const saveWindowKind = (id, draft) => changed(() => semestersService.saveWindowKind(id, draft))
  const deleteWindowKind = (id) => changed(() => semestersService.deleteWindowKind(id))

  return {
    semesters,
    years,
    holidays,
    windowKinds,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveSemester,
    makeCurrent,
    deleteSemester,
    transition,
    saveYear,
    makeYearCurrent,
    deleteYear,
    saveHoliday,
    deleteHoliday,
    saveWindowKind,
    deleteWindowKind,
  }
})

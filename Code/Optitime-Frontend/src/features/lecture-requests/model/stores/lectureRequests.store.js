import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { lectureRequestsService } from '@/features/lecture-requests/api/lectureRequests.service'
import { decorateRequest } from '@/features/lecture-requests/lib/lectureRequests'

/**
 * Requests to miss a lecture or to repeat one: a teacher's own, and for the
 * coordinator everyone's.
 *
 * A change comes back as `{ ok: true }` with the request's row brought up to
 * date, or as `{ ok: false, error }`: the server says why it refuses (the date
 * has passed, it is not that lecture's day, somebody decided it first), and
 * the page puts that into words.
 */
export const useLectureRequestsStore = defineStore('lectureRequests', () => {
  const instructorRequests = shallowRef([])
  const coordinatorRequests = shallowRef([])

  const mine = useShelf(
    async (get) => (await lectureRequestsService.instructorList(get)).map(decorateRequest),
    (rows) => (instructorRequests.value = rows),
  )
  const everyone = useShelf(
    async (get) => (await lectureRequestsService.coordinatorList(get)).map(decorateRequest),
    (rows) => (coordinatorRequests.value = rows),
  )

  /** Sends a change, and puts the request as it now stands in its list. */
  async function change(list, sending) {
    try {
      const row = decorateRequest(await sending)
      const rest = list.value.filter((item) => item.id !== row.id)
      list.value =
        rest.length === list.value.length
          ? [row, ...rest]
          : list.value.map((item) => (item.id === row.id ? row : item))
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  async function deleteInstructorRequest(id) {
    try {
      await lectureRequestsService.instructorDelete(id)
      instructorRequests.value = instructorRequests.value.filter((item) => item.id !== id)
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  return {
    instructorRequests,
    loadingInstructor: mine.loading,
    instructorLoaded: mine.initialized,
    loadErrorInstructor: mine.loadError,
    loadInstructorRequests: mine.refresh,

    coordinatorRequests,
    loadingCoordinator: everyone.loading,
    coordinatorLoaded: everyone.initialized,
    loadErrorCoordinator: everyone.loadError,
    loadCoordinatorRequests: everyone.refresh,

    createInstructorRequest: (asked) =>
      change(instructorRequests, lectureRequestsService.instructorCreate(asked)),
    instructorUpdatePending: (id, changes) =>
      change(instructorRequests, lectureRequestsService.instructorUpdate(id, changes)),
    deleteInstructorRequest,
    reviewCoordinatorRequest: (id, decision) =>
      change(coordinatorRequests, lectureRequestsService.coordinatorUpdate(id, decision)),
    coverCoordinatorRequest: (id, cover) =>
      change(coordinatorRequests, lectureRequestsService.coordinatorCover(id, cover)),
  }
})

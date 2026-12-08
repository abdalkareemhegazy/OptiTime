import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { authService } from '@/features/auth/api/auth.service'
import { lectureRequestsService } from '@/features/lecture-requests/api/lectureRequests.service'
import { decorateRequest, summarize } from '@/features/lecture-requests/lib/lectureRequests'

export const useLectureRequestsStore = defineStore('lectureRequests', () => {
  const instructorRequests = ref([])
  const coordinatorRequests = ref([])
  const loadingInstructor = ref(false)
  const loadingCoordinator = ref(false)
  const instructorLoaded = ref(false)
  const coordinatorLoaded = ref(false)
  // A load that fails is not an empty list: without these the pages showed
  // "no requests yet" for a refused or dropped request, which reads as though
  // nobody had asked for anything.
  const loadErrorInstructor = ref(false)
  const loadErrorCoordinator = ref(false)

  const totalInstructorRequests = computed(() => instructorRequests.value.length)
  const totalCoordinatorRequests = computed(() => coordinatorRequests.value.length)
  const coordinatorCounts = computed(() => summarize(coordinatorRequests.value))

  async function loadInstructorRequests() {
    loadingInstructor.value = true
    loadErrorInstructor.value = false
    try {
      const rows = await lectureRequestsService.instructorList()
      instructorRequests.value = rows.map(decorateRequest)
      instructorLoaded.value = true
      return true
    } catch {
      loadErrorInstructor.value = true
      instructorRequests.value = []
      return false
    } finally {
      loadingInstructor.value = false
    }
  }

  async function loadCoordinatorRequests() {
    loadingCoordinator.value = true
    loadErrorCoordinator.value = false
    try {
      const rows = await lectureRequestsService.coordinatorList()
      coordinatorRequests.value = rows.map(decorateRequest)
      coordinatorLoaded.value = true
      return true
    } catch {
      loadErrorCoordinator.value = true
      coordinatorRequests.value = []
      return false
    } finally {
      loadingCoordinator.value = false
    }
  }

  /**
   * Asks for a lecture to be missed or repeated.
   *
   * The server refuses for reasons it can name — the date has passed, it is not
   * the day that lecture is taught, it falls outside the term, the same request
   * is already waiting — and all of that was being flattened into a bare false,
   * so the page could only ever answer "could not submit". The reason is passed
   * back, the same way a review's is.
   *
   * @param {{ schedule_session_id: string, request_type: string, requested_date: string, note?: string, instructor_id?: string }} payload
   * @returns {Promise<{ ok: boolean, error?: unknown }>}
   */
  async function createInstructorRequest(payload) {
    try {
      const row = await lectureRequestsService.instructorCreate(payload)
      if (!row) return { ok: false }
      const decorated = decorateRequest(row)
      instructorRequests.value = [
        decorated,
        ...instructorRequests.value.filter((item) => item.id !== decorated.id),
      ]
      if (authService.isDemoMode()) {
        coordinatorRequests.value = (await lectureRequestsService.coordinatorList()).map(
          decorateRequest,
        )
      }
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  /**
   * Decides one request.
   *
   * The refusal the server has a real explanation for — the request was
   * already decided, here or in another tab — used to be flattened into a bare
   * false, so the page could only say "could not save". The reason is passed
   * back instead.
   *
   * @returns {Promise<{ ok: boolean, error?: unknown }>}
   */
  async function reviewCoordinatorRequest(id, { status, review_note: reviewNote }) {
    try {
      const row = await lectureRequestsService.coordinatorUpdate(id, {
        status,
        review_note: reviewNote,
      })
      if (!row) return { ok: false }

      const decorated = decorateRequest(row)
      coordinatorRequests.value = coordinatorRequests.value.map((item) =>
        item.id === decorated.id ? decorated : item,
      )
      if (authService.isDemoMode()) {
        instructorRequests.value = (await lectureRequestsService.instructorList()).map(
          decorateRequest,
        )
      }
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  /**
   * Moves a waiting request to another date, or rewrites its reason.
   *
   * The server judges the new date by the same rules that govern a new request,
   * and each refusal it can explain arrives with a code. Flattening those into
   * a bare false left the page saying "it may no longer be pending" to someone
   * whose real mistake was picking a date in the past.
   *
   * @returns {Promise<{ ok: boolean, error?: unknown }>}
   */
  async function instructorUpdatePending(id, partial) {
    try {
      const row = await lectureRequestsService.instructorUpdate(id, partial)
      if (!row) return { ok: false }
      const decorated = decorateRequest(row)
      instructorRequests.value = instructorRequests.value.map((item) =>
        item.id === decorated.id ? decorated : item,
      )
      if (authService.isDemoMode()) {
        coordinatorRequests.value = (await lectureRequestsService.coordinatorList()).map(
          decorateRequest,
        )
      }
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  /** @returns {Promise<{ ok: boolean, error?: unknown }>} */
  async function deleteInstructorRequest(id) {
    try {
      if (authService.isDemoMode()) {
        const ok = await lectureRequestsService.demoDeletePending(id)
        if (!ok) return { ok: false }
        instructorRequests.value = instructorRequests.value.filter((item) => item.id !== id)
        coordinatorRequests.value = coordinatorRequests.value.filter((item) => item.id !== id)
        return { ok: true }
      }
      const ok = await lectureRequestsService.instructorDelete(id)
      if (!ok) return { ok: false }
      instructorRequests.value = instructorRequests.value.filter((item) => item.id !== id)
      return { ok: true }
    } catch (error) {
      return { ok: false, error }
    }
  }

  return {
    instructorRequests,
    coordinatorRequests,
    loadingInstructor,
    loadingCoordinator,
    instructorLoaded,
    coordinatorLoaded,
    loadErrorInstructor,
    loadErrorCoordinator,
    totalInstructorRequests,
    totalCoordinatorRequests,
    coordinatorCounts,
    loadInstructorRequests,
    loadCoordinatorRequests,
    createInstructorRequest,
    reviewCoordinatorRequest,
    instructorUpdatePending,
    deleteInstructorRequest,
  }
})

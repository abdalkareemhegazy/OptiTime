import { defineStore } from 'pinia'
import { ref, shallowRef } from 'vue'
import { onForget } from '@/api/fresh'
import { useShelf } from '@/api/useShelf'
import { myResourceRequestsService } from '@/features/resource-requests/api/resourceRequests.service'

/**
 * A teacher's own resource requests, read once and kept in step with every
 * change, so the requests page and a lecture's details on the weekly
 * timetable say the same thing. What can be asked for (the portable kinds,
 * the room features) is read the first time the form opens.
 */
export const useMyResourceRequestsStore = defineStore('myResourceRequests', () => {
  const rows = shallowRef([])
  const options = ref(null)
  let optionsPromise = null

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    (get) => myResourceRequestsService.list(get),
    (found) => (rows.value = found),
  )
  onForget(() => (options.value = null))

  function loadOptions() {
    if (options.value) return Promise.resolve(options.value)
    if (!optionsPromise) {
      optionsPromise = myResourceRequestsService
        .options()
        .then((value) => (options.value = value))
        .finally(() => (optionsPromise = null))
    }
    return optionsPromise
  }

  function place(row) {
    rows.value = [row, ...rows.value.filter((item) => item.id !== row.id)]
    return row
  }

  /** Throws what the API said; the caller turns it into a message. */
  async function create(payload) {
    return place(await myResourceRequestsService.create(payload))
  }

  async function update(id, payload) {
    return place(await myResourceRequestsService.update(id, payload))
  }

  async function withdraw(id, reason = null) {
    return place(await myResourceRequestsService.withdraw(id, reason))
  }

  function get(id) {
    return myResourceRequestsService.get(id)
  }

  return {
    rows,
    options,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    loadOptions,
    create,
    update,
    withdraw,
    get,
  }
})

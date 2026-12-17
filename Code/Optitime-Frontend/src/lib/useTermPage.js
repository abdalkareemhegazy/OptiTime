import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useReading } from '@/api/useFresh'

/**
 * A page about one term, named in its address (`?semester=`): the one asked
 * for, or the one the server opens on, whose answer says which (`term`). The
 * last term stays on screen while another is on its way.
 *
 * @param {(semesterId: string, get: (path: string) => Promise<any>) => Promise<any>} reading
 */
export function useTermPage(reading) {
  const route = useRoute()
  const router = useRouter()
  const asked = ref(String(route.query.semester ?? ''))
  const read = useReading((get) => reading(asked.value, get), {
    of: () => asked.value,
    hold: true,
  })

  watch(
    () => read.data.value?.term?.id,
    (id) => {
      if (id && route.query.semester !== id) {
        router.replace({ query: { ...route.query, semester: id } })
      }
    },
    { immediate: true },
  )

  /** Another term in place of the one shown. */
  function switchTerm(id) {
    if (id) asked.value = id
  }

  return { ...read, asked, switchTerm }
}

import { computed, unref } from 'vue'
import { useReading } from '@/api/useFresh'
import { semestersService } from '@/features/semesters/api/semesters.service'

/**
 * Whether one kind of work is open now, for a page that does that work (the
 * exams office's marks).
 *
 * Asked of one semester when the page knows it (the term a mark sheet belongs
 * to), otherwise across the terms not yet closed. Until the answer arrives,
 * and if it cannot be had, the work counts as open: the server holds the rule
 * either way, and a page shut by a failed request helps nobody.
 *
 * @param {string} type                 'availability' | 'grade_entry' | …
 * @param {import('vue').Ref<string>|string} [semesterId]
 */
export function useWorkWindow(type, semesterId = '') {
  const { data, reload } = useReading(
    (get) => semestersService.getWorkStates(unref(semesterId) || '', get),
    { of: () => unref(semesterId) || 'any' },
  )
  const state = computed(() => data.value?.[type] ?? null)

  return { state, open: computed(() => state.value?.open !== false), reload }
}

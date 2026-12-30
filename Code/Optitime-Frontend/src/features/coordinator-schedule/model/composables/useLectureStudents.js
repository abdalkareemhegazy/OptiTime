import { computed } from 'vue'
import { useFresh } from '@/api/useFresh'
import { SAVED_ID } from '@/features/coordinator-schedule/api/weeklyScheduleMappers'

/**
 * Who sits in the lecture opened on the board. Read when it is opened: a term's
 * week seats tens of thousands, and the board itself needs only how many. One
 * not saved yet seats nobody.
 *
 * @param {() => string} versionId
 * @param {() => { id?: string }|null} lecture
 */
export function useLectureStudents(versionId, lecture) {
  const { data, loading } = useFresh(
    () => {
      const id = `${lecture()?.id ?? ''}`
      return versionId() && SAVED_ID.test(id)
        ? `/schedule-versions/${versionId()}/lectures/${id}/students`
        : ''
    },
    { map: (answer) => (Array.isArray(answer?.students) ? answer.students : []) },
  )
  return { students: computed(() => data.value ?? []), loading }
}

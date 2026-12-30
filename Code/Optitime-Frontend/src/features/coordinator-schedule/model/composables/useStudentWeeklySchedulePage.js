import { computed } from 'vue'
import { buildLoad } from '@/features/coordinator-schedule/lib/selfWeek'
import { useOwnTimetable } from '@/features/coordinator-schedule/model/composables/useOwnTimetable'
import { useAuthStore } from '@/store/auth.store'

/** A student's own week, read through the same shared parts as a teacher's. */
export function useStudentWeeklySchedulePage() {
  const authStore = useAuthStore()
  const can = {
    view: computed(() => authStore.hasPermission('student.schedule.view')),
    export: computed(() => authStore.hasPermission('student.schedule.export')),
  }
  const own = useOwnTimetable('/student/weekly-schedule', can.view)

  return {
    ...own,
    can,
    /** A student has no agreed range of hours, so nothing is measured against one. */
    load: computed(() => buildLoad(own.sessions.value, null)),
    /** How many different people teach this week, which is a student's own view. */
    instructors: computed(
      () => new Set(own.sessions.value.map((item) => item.instructor_name).filter(Boolean)).size,
    ),
  }
}

import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { coursesService } from '@/features/courses/api/courses.service'
import { flatIds } from '@/features/courses/lib/requirements'

const MIRROR = {
  both: 'both',
  counts_for_this: 'counts_for_other',
  counts_for_other: 'counts_for_this',
}

/** Another course's row with its side of a pair with `courseId` as it now stands. */
function withPairFrom(row, courseId, pair) {
  const list = (row.equivalencies || []).filter((item) => item.course_id !== courseId)
  const had = list.length !== (row.equivalencies || []).length
  if (!pair && !had) return row
  if (pair) {
    list.push({
      course_id: courseId,
      direction: MIRROR[pair.direction] || 'both',
      notes: pair.notes || '',
    })
  }
  return { ...row, equivalencies: list }
}

/** Every course a row requires, of either kind. */
function requirementIds(row) {
  if (!row) return []
  return [...flatIds(row.prerequisite_groups), ...flatIds(row.corequisite_groups)]
}

const NOTHING = { term: null, faculties: [], teachers: [], offerings: [], courses: [] }

/**
 * The register of courses, with what the running term offers of them, where
 * they belong and who teaches them.
 *
 * The coordinator timetable reads courses, semesterOfferings and
 * ensureInitialized from here, so those keep their names and row shape.
 */
export const useCoursesStore = defineStore('courses', () => {
  const courses = shallowRef([])
  const faculties = shallowRef([])
  const teachers = shallowRef([])
  const currentSemester = shallowRef(null)
  const semesterOfferings = shallowRef([])
  const togglingCourseIds = ref([])

  const currentSemesterId = computed(() => currentSemester.value?.id ?? '')

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    coursesService.getRegister,
    (register) => {
      courses.value = register.courses
      faculties.value = register.faculties
      teachers.value = register.teachers
      currentSemester.value = register.term
      semesterOfferings.value = register.offerings
    },
    NOTHING,
  )

  /**
   * Throws the API error on failure; the caller turns it into a message.
   *
   * @returns {Promise<{ course: object, removedDraftSessions: number }>}
   */
  async function saveCourse(id, draft) {
    const before = id ? courses.value.find((item) => item.id === id) : null
    const result = await coursesService.saveCourse(id, draft, faculties.value)
    // The courses it now requires, or no longer requires, count it in or out.
    const was = new Set(requirementIds(before))
    const now = new Set(requirementIds(result.course))
    const pairs = new Map((result.course.equivalencies || []).map((item) => [item.course_id, item]))
    courses.value = (
      id
        ? courses.value.map((item) => (item.id === id ? result.course : item))
        : [...courses.value, result.course]
    ).map((item) => {
      const change = Number(now.has(item.id)) - Number(was.has(item.id))
      let next = change
        ? { ...item, required_by_count: Math.max(0, (item.required_by_count || 0) + change) }
        : item
      if (item.id !== result.course.id)
        next = withPairFrom(next, result.course.id, pairs.get(item.id))
      return next
    })
    return result
  }

  /** Throws the API error on failure (CUR_COURSE_OFFERED while a running term offers it). */
  async function setArchived(id, archived) {
    const course = archived
      ? await coursesService.archiveCourse(id, faculties.value)
      : await coursesService.restoreCourse(id, faculties.value)
    courses.value = courses.value.map((item) => (item.id === id ? course : item))
    return course
  }

  /** A syllabus's figures, after it was saved. */
  function setTopicStats(id, count, lastWeek) {
    courses.value = courses.value.map((item) =>
      item.id === id ? { ...item, topics_count: count, topics_last_week: lastWeek || null } : item,
    )
  }

  /** The number of usual grade components, after they were saved or cleared. */
  function setTemplateCount(id, count) {
    courses.value = courses.value.map((item) =>
      item.id === id ? { ...item, assessment_template_count: count } : item,
    )
  }

  /** @returns {Promise<number>} lectures removed from draft timetables */
  async function removeCourse(id) {
    const removed = await coursesService.deleteCourse(id)
    courses.value = courses.value.filter((item) => item.id !== id)
    semesterOfferings.value = semesterOfferings.value.filter((item) => item.course_id !== id)
    return removed
  }

  /**
   * Offers a course this term, or withdraws it: shown at once, and put back as
   * it was should the server refuse. Throws the API error then.
   */
  async function setOffered(courseId, isActive) {
    if (!currentSemesterId.value || togglingCourseIds.value.includes(courseId)) return
    const before = semesterOfferings.value.find((item) => item.course_id === courseId)
    const put = (offering) => {
      semesterOfferings.value = [
        ...semesterOfferings.value.filter((item) => item.course_id !== courseId),
        ...(offering ? [offering] : []),
      ]
    }
    togglingCourseIds.value.push(courseId)
    put({
      ...before,
      course_id: courseId,
      semester_id: currentSemesterId.value,
      is_active: isActive,
      status: isActive ? 'draft' : 'cancelled',
    })
    try {
      put(
        await coursesService.setCourseOfferingActivation({
          semesterId: currentSemesterId.value,
          courseId,
          isActive,
        }),
      )
    } catch (error) {
      put(before)
      throw error
    } finally {
      togglingCourseIds.value = togglingCourseIds.value.filter((id) => id !== courseId)
    }
  }

  return {
    courses,
    faculties,
    teachers,
    initialized,
    loading,
    loadError,
    currentSemester,
    currentSemesterId,
    semesterOfferings,
    togglingCourseIds,
    refresh,
    ensureInitialized,
    saveCourse,
    setArchived,
    setTemplateCount,
    setTopicStats,
    removeCourse,
    setOffered,
  }
})

import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  buildDepartmentIndex,
  buildInstructorIndex,
  catalogTotals,
  coursesOnLoops,
  decorateCourse,
  filterCourses,
  placeOptions,
  roomCapacityFit,
} from '@/features/courses/lib/courseCatalog'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useCoursesManagementPage() {
  const store = useCoursesStore()
  const organization = useOrganizationStore()
  const instructorsStore = useInstructorsStore()
  const roomsStore = useRoomsStore()
  const authStore = useAuthStore()
  const { locale } = useI18n()

  const { courses, initialized, loading, loadError, currentSemester, semesterOfferings } =
    storeToRefs(store)
  const { faculties } = storeToRefs(organization)
  const { instructors } = storeToRefs(instructorsStore)
  const { rooms, initialized: roomsLoaded, loadError: roomsFailed } = storeToRefs(roomsStore)

  const can = {
    view: computed(() => authStore.hasPermission('courses.view')),
    create: computed(() => authStore.hasPermission('courses.create')),
    update: computed(() => authStore.hasPermission('courses.update')),
    delete: computed(() => authStore.hasPermission('courses.delete')),
    // Teachers and rooms only enrich the checks; the page works without them.
    seeTeachers: computed(() => authStore.hasPermission('users.view')),
    seeRooms: computed(() => authStore.hasPermission('rooms.view')),
  }

  store.ensureInitialized()
  if (can.seeTeachers.value) instructorsStore.ensureInitialized()
  if (can.seeRooms.value) roomsStore.ensureInitialized()

  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))
  const instructorIndex = computed(() => buildInstructorIndex(instructors.value))
  // Room checks are only made when the rooms really loaded; an empty list would
  // otherwise read as "no lab exists" and block every lab course.
  const roomFit = computed(() =>
    roomsLoaded.value && !roomsFailed.value
      ? roomCapacityFit(rooms.value)
      : { largestAny: 0, largestLab: 0, labCount: 0, known: false },
  )
  const offeringIndex = computed(
    () => new Map(semesterOfferings.value.map((item) => [item.course_id, Boolean(item.is_active)])),
  )
  const courseIndex = computed(
    () =>
      new Map(
        courses.value.map((row) => [
          row.id,
          {
            id: row.id,
            code: row.code,
            name: locale.value === 'ar' ? row.name_ar || row.name_en : row.name_en || row.name_ar,
          },
        ]),
      ),
  )
  const loops = computed(() => coursesOnLoops(courses.value))

  const views = computed(() =>
    can.view.value
      ? courses.value.map((row) =>
          decorateCourse(row, {
            locale: locale.value,
            departmentIndex: departmentIndex.value,
            instructorIndex: instructorIndex.value,
            roomFit: roomFit.value,
            offeringIndex: offeringIndex.value,
            courseIndex: courseIndex.value,
            loops: loops.value,
          }),
        )
      : [],
  )

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const state = ref('all') // all | ready | blocked | notOffered
  const kind = ref('') // '' | lab | roomOnly
  const faculty = ref('')
  const department = ref('')
  const sort = ref('code')

  const visible = computed(() =>
    filterCourses(views.value, {
      query: search.value,
      state: state.value,
      kind: kind.value,
      faculty: faculty.value,
      department: department.value,
      sort: sort.value,
    }),
  )

  const totals = computed(() => catalogTotals(views.value))
  const places = computed(() => placeOptions(views.value, { faculty: faculty.value }))

  // A department from another faculty would silently hide everything.
  watch(faculty, () => {
    if (
      department.value &&
      !places.value.departments.some((item) => item.id === department.value)
    ) {
      department.value = ''
    }
  })

  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      state.value !== 'all' ||
      Boolean(kind.value) ||
      Boolean(faculty.value) ||
      Boolean(department.value),
  )

  function clearFilters() {
    search.value = ''
    state.value = 'all'
    kind.value = ''
    faculty.value = ''
    department.value = ''
  }

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    courses,
    faculties,
    currentSemester,
    departmentIndex,
    instructorIndex,
    roomFit,
    views,
    visible,
    totals,
    places,
    search,
    state,
    kind,
    faculty,
    department,
    sort,
    filtered,
    clearFilters,
    can,
  }
}

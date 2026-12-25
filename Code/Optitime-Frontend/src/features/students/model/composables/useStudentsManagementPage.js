import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useList } from '@/api/useList'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useProgramsStore } from '@/features/programs/model/stores/programs.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'
import { buildDepartmentIndex, decorateStudent } from '@/features/students/lib/studentDirectory'
import { ALL_FACULTIES, NO_FACULTY, facultyBoxes } from '@/lib/facultyGroups'
import { useAuthStore } from '@/store/auth.store'

const NO_TOTALS = {
  all: 0,
  regular: 0,
  ready: 0,
  blocked: 0,
  graduating: 0,
  finished: 0,
  local: 0,
  international: 0,
  incomplete: 0,
  average_progress: 0,
}

/** What each choice of the college picker is called in an address. */
const ASKED_FACULTY = { [ALL_FACULTIES]: '', [NO_FACULTY]: 'none' }

export function useStudentsManagementPage() {
  const organization = useOrganizationStore()
  const authStore = useAuthStore()
  const { locale, t } = useI18n()

  // Student accounts are user accounts, so they follow the same permissions.
  const can = {
    create: computed(() => authStore.hasPermission('users.create')),
    update: computed(() => authStore.hasPermission('users.update')),
    delete: computed(() => authStore.hasPermission('users.delete')),
  }

  /* ---- One page of students -------------------------------------------------- */

  /** '' is the gateway: no college picked, so the boxes stand in for the list. */
  const facultyId = ref('')
  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const status = ref('all')
  const placement = ref('all')
  const department = ref('')
  const year = ref('')
  const record = ref('all')
  const sort = ref('name')
  // The departments offered are the chosen college's own.
  watch(facultyId, () => (department.value = ''), { flush: 'sync' })

  const list = useList(
    '/admin/students',
    {
      q: search,
      faculty: () => ASKED_FACULTY[facultyId.value] ?? facultyId.value,
      status,
      placement,
      department,
      year,
      record,
      sort,
    },
    { storageKey: 'students' },
  )
  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      status.value !== 'all' ||
      placement.value !== 'all' ||
      Boolean(department.value) ||
      Boolean(year.value) ||
      record.value !== 'all',
  )
  /** The chosen college's students in figures, or the whole body's. */
  const totals = computed(() => list.data.value?.totals ?? NO_TOTALS)
  const years = computed(() => list.data.value?.years ?? [])

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    placement.value = 'all'
    department.value = ''
    year.value = ''
    record.value = 'all'
  }

  /* ---- What the rows, the boxes and the editor name --------------------------- */

  const { faculties } = storeToRefs(organization)
  organization.ensureInitialized()
  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))

  // The programmes the editor offers; without the permission to read them the
  // editor measures against the faculty, as before programmes existed.
  const programsStore = useProgramsStore()
  const { programs } = storeToRefs(programsStore)
  if (authStore.hasPermission('programs.view')) programsStore.refresh()

  const views = computed(() =>
    list.rows.value.map((row) =>
      decorateStudent(row, { departmentIndex: departmentIndex.value, locale: locale.value }),
    ),
  )

  /** A box for each college with the students in it, and one for those in none. */
  const groups = computed(() =>
    facultyBoxes(
      new Map(
        (list.data.value?.faculties ?? []).map((held) => [
          held.id ?? NO_FACULTY,
          { count: held.count, extra: held.inactive },
        ]),
      ),
      faculties.value,
      { locale: locale.value, sharedName: t('common.faculty.sharedPeople') },
    ),
  )
  // Nothing to group means nothing to choose between, so the page falls
  // through to the list and its own empty state.
  const canGroupByFaculty = computed(
    () => faculties.value.length > 0 && groups.value.some((group) => group.count > 0),
  )

  /** The departments that hold students, with how many are in each. */
  const departmentOptions = computed(() =>
    (list.data.value?.departments ?? []).map((held) => ({
      id: held.id,
      label: departmentIndex.value.get(held.id)?.departmentName ?? '',
      faculty: departmentIndex.value.get(held.id)?.facultyName ?? '',
      count: held.count,
    })),
  )

  return {
    can,
    list,
    views,
    totals,
    years,
    refresh: list.reload,
    facultyId,
    canGroupByFaculty,
    groups,
    faculties,
    programs,
    search,
    status,
    placement,
    department,
    departmentOptions,
    year,
    record,
    sort,
    filtered,
    clearFilters,
  }
}

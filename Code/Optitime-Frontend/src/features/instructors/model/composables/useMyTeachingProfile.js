import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave } from 'vue-router'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { teachingProfileService } from '@/features/instructors/api/teachingProfile.service'
import {
  courseRows,
  KEY,
  LIMITS,
  loadView,
  nextSlot,
  officePayload,
  officeSnapshot,
  preferencesPayload,
  preferencesSnapshot,
  profileDraft,
  profileErrorKey,
  profileProblems,
  rankHours,
  serverProblems,
  slotMinutes,
} from '@/features/instructors/lib/teachingProfile'

const NO_PROBLEMS = () => ({ fields: {}, slots: {}, courses: {} })

/**
 * A teacher's own teaching profile, in "My space": what the department keeps
 * about them (rank, limits, the courses they can teach), to read; and what is
 * theirs to keep — their office, their office hours, and how much they would
 * like each course. Both are saved together from one bar.
 */
export function useMyTeachingProfile() {
  const { t } = useI18n()
  const toast = useToast()

  const loading = ref(true)
  const loadError = ref('')
  /** The account teaches nothing: there is no profile to show. */
  const notTeacher = ref(false)
  const profile = ref(null)
  const options = ref(null)
  const office = reactive({ office_location: '', office_hours: [] })
  const rows = ref([])
  const baseline = reactive({ office: '', preferences: '' })
  const saving = ref(false)
  const serverError = ref('')
  const fromServer = ref(NO_PROBLEMS())

  function adoptOffice(fresh) {
    const draft = profileDraft(fresh)
    office.office_location = draft.office_location
    office.office_hours = draft.office_hours
    baseline.office = officeSnapshot(office)
  }

  function adopt(fresh) {
    profile.value = fresh
    adoptOffice(fresh)
    rows.value = courseRows(fresh)
    baseline.preferences = preferencesSnapshot(rows.value)
    fromServer.value = NO_PROBLEMS()
  }

  async function load() {
    loading.value = true
    loadError.value = ''
    notTeacher.value = false
    try {
      await keptFirst(
        (get) => teachingProfileService.mine(get),
        (fresh) => {
          // What they began to change is left as it is.
          if (dirty.value) return
          options.value = fresh.options ?? {}
          adopt(fresh)
          loading.value = false
        },
      )
    } catch (error) {
      if (error?.status === 403) notTeacher.value = true
      else loadError.value = profileErrorKey(error, 'load')
    } finally {
      loading.value = false
    }
  }

  /* ---- What changed, and what is wrong ----------------------------------------------- */

  const officeDirty = computed(
    () => Boolean(profile.value) && officeSnapshot(office) !== baseline.office,
  )
  const preferencesDirty = computed(
    () => Boolean(profile.value) && preferencesSnapshot(rows.value) !== baseline.preferences,
  )
  const dirty = computed(() => officeDirty.value || preferencesDirty.value)

  load()

  const problems = computed(() => {
    const { office_hours: slots = {}, ...fields } = profileProblems(office, { hours: false })
    return {
      fields: { ...fromServer.value.fields, ...fields },
      slots: { ...fromServer.value.slots, ...slots },
      courses: { ...fromServer.value.courses },
    }
  })

  const valid = computed(() =>
    Object.values(problems.value).every((group) => Object.keys(group).length === 0),
  )

  /* ---- Changing it ------------------------------------------------------------------------ */

  function changed() {
    fromServer.value = NO_PROBLEMS()
    serverError.value = ''
  }

  function setLocation(value) {
    office.office_location = value
    changed()
  }

  function addSlot() {
    if (office.office_hours.length >= LIMITS.officeSlots) return
    office.office_hours.push(nextSlot(office.office_hours, options.value?.days ?? []))
    changed()
  }

  function removeSlot(index) {
    office.office_hours.splice(index, 1)
    changed()
  }

  function setSlot(index, field, value) {
    if (!office.office_hours[index]) return
    office.office_hours[index][field] = value
    changed()
  }

  function setPreference(courseId, value) {
    rows.value = rows.value.map((row) =>
      row.courseId === courseId ? { ...row, preference: value } : row,
    )
    changed()
  }

  /* ---- Saving ------------------------------------------------------------------------------- */

  async function save() {
    if (!dirty.value || saving.value || !valid.value) return
    saving.value = true
    serverError.value = ''
    let sent = {}
    try {
      if (officeDirty.value) {
        const fresh = await teachingProfileService.saveOffice(officePayload(office))
        // Saved as the server holds it; the stars, if they fail next, stay as set.
        profile.value = fresh
        adoptOffice(fresh)
      }
      if (preferencesDirty.value) {
        sent = { preferences: preferencesPayload(rows.value) }
        adopt(await teachingProfileService.savePreferences(sent.preferences))
      } else {
        fromServer.value = NO_PROBLEMS()
      }
      toast.success(t(`${KEY}.mine.toasts.saved`))
    } catch (error) {
      serverError.value = t(profileErrorKey(error))
      fromServer.value = serverProblems(error, sent)
    } finally {
      saving.value = false
    }
  }

  function reset() {
    if (profile.value) adopt(profile.value)
    serverError.value = ''
  }

  /* ---- Leaving with something unsaved -------------------------------------------------------- */

  function onBeforeUnload(event) {
    if (!dirty.value) return
    event.preventDefault()
    event.returnValue = ''
  }

  onBeforeRouteLeave(() => !dirty.value || window.confirm(t(`${KEY}.mine.unsaved.leave`)))
  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

  /* ---- What the page shows about it ----------------------------------------------------------- */

  const weekLoad = computed(() => (profile.value ? loadView(profile.value) : null))
  const usualHours = computed(() => rankHours(options.value, profile.value?.academic_rank))
  const officeHours = computed(() => Math.round((slotMinutes(office.office_hours) / 60) * 10) / 10)

  return {
    loading,
    loadError,
    notTeacher,
    profile,
    options,
    office,
    rows,
    dirty,
    problems,
    valid,
    saving,
    serverError,
    weekLoad,
    usualHours,
    officeHours,
    retry: load,
    setLocation,
    addSlot,
    removeSlot,
    setSlot,
    setPreference,
    save,
    reset,
  }
}

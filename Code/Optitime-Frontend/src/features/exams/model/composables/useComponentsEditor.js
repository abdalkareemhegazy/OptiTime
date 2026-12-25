import { computed, reactive, toRefs } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { examsService } from '@/features/exams/api/exams.service'
import {
  componentsErrorKey,
  sameParts,
  serverProblems,
  toPayload,
} from '@/features/exams/lib/gradeParts'
import { useGradeParts } from '@/features/exams/model/composables/useGradeParts'
import { useReadySets } from '@/features/exams/model/composables/useReadySets'
import { localName } from '@/lib/names'

const KEY = 'pages.examsSessionGrades.components'

/**
 * What a grade is made of, for a subject in one term (the exams pages) or for
 * a course, whose new terms each start from it (the courses register).
 *
 * The parts are edited whole and saved whole, since weights only make sense
 * together. In a term, removing a part that holds marks asks once more, saying
 * how many go with it, and the server counts the marks again when weights or
 * maximums change. A course whose parts are the standard ones keeps none of
 * its own. The ready sets are beside them, to start from and to add to.
 *
 * `source` says where the parts come from and go to; without one it is the
 * term of `offeringId`.
 *
 * @param {{ offeringId?: import('vue').Ref<string>, canEdit: import('vue').Ref<boolean>, onSaved?: () => unknown,
 *           source?: { mode: 'term'|'course', load: () => Promise<object>, save: (body: object) => Promise<unknown>, clear?: () => Promise<unknown> } }} options
 */
export function useComponentsEditor({ offeringId, canEdit, onSaved, source = null }) {
  const { t } = useI18n()
  const toast = useToast()

  const src = source ?? {
    mode: 'term',
    load: () => examsService.getSubject(offeringId.value),
    save: (body) => examsService.saveComponents(offeringId.value, body),
  }
  const forCourse = src.mode === 'course'

  const parts = useGradeParts()
  const sets = useReadySets(parts)

  const state = reactive({
    opened: false,
    loading: false,
    loadError: false,
    saving: false,
    serverError: '',
    confirmingDiscard: false,
    /** Parts about to be removed with marks in them, waiting for a yes. */
    losing: [],
    subject: null,
    /** In a term: the course starts its later terms from these too. */
    saveAsDefault: false,
    /** The tab open: 'parts' or 'sets'. */
    tab: 'parts',
    /** The ready set the parts were just started from. */
    startedFrom: null,
  })

  /** A closed subject's grades are final: its components wait until it is reopened. */
  const closed = computed(() => state.subject?.sheet?.status === 'closed')
  const readOnly = computed(() => !canEdit.value || closed.value)
  const hasOwn = computed(() => Boolean(state.subject?.course_has_template))
  // A course with no usual parts yet keeps these for its later terms, unless
  // told otherwise; one that has them is not changed by accident.
  const keptByDefault = computed(() => !forCourse && Boolean(state.subject) && !hasOwn.value)
  const dirty = computed(() => parts.dirty || state.saveAsDefault !== keptByDefault.value)

  async function open() {
    if (!forCourse && !offeringId?.value) return
    Object.assign(state, {
      opened: true,
      loading: true,
      loadError: false,
      serverError: '',
      confirmingDiscard: false,
      losing: [],
      tab: 'parts',
      startedFrom: null,
    })
    sets.leave()
    try {
      state.subject = await src.load()
      parts.start(state.subject?.components ?? [])
      state.saveAsDefault = keptByDefault.value
      if (!readOnly.value) sets.load()
    } catch {
      state.loadError = true
    } finally {
      state.loading = false
    }
  }

  function close() {
    Object.assign(state, { opened: false, confirmingDiscard: false, losing: [] })
    sets.leave()
    sets.keep()
  }

  function requestClose() {
    if (!readOnly.value && !state.saving && (dirty.value || sets.dirty)) {
      state.confirmingDiscard = true
    } else close()
  }

  function keepEditing() {
    state.confirmingDiscard = false
    state.losing = []
  }

  /** A ready set's parts in place of these: shown at once, saved when asked. */
  function use(set) {
    parts.replace(set.items)
    Object.assign(state, { tab: 'parts', startedFrom: set, serverError: '' })
  }

  async function done(said) {
    toast.success(t(`${KEY}.toasts.${said}`))
    close()
    await onSaved?.()
  }

  async function save(confirmDiscard = false) {
    if (readOnly.value || state.saving) return
    state.tab = 'parts'
    if (!parts.check()) return
    const standard = forCourse && sets.standard && sameParts(parts.rows, sets.standard.items)
    if (standard && !hasOwn.value) {
      close()
      return
    }

    state.saving = true
    state.serverError = ''
    try {
      if (standard) {
        await src.clear()
        await done('cleared')
      } else {
        await src.save({
          items: toPayload(parts.rows),
          save_as_default: state.saveAsDefault,
          confirm_discard: confirmDiscard,
        })
        await done(forCourse ? 'savedCourse' : 'saved')
      }
    } catch (error) {
      if (error?.data?.code === 'EXM_COMPONENTS_HAVE_MARKS' && !confirmDiscard) {
        state.losing = (error.data?.details?.components ?? []).map((row) => ({
          id: row.id,
          name: localName(row),
          marks: Number(row.marks) || 0,
        }))
        return
      }
      parts.refuse(serverProblems(error))
      state.serverError = t(componentsErrorKey(error))
    } finally {
      state.saving = false
    }
  }

  return reactive({
    ...toRefs(state),
    forCourse,
    parts,
    sets,
    closed,
    readOnly,
    hasOwn,
    dirty,
    marksEntered: computed(() => parts.rows.reduce((sum, row) => sum + (row.marks || 0), 0)),
    open,
    requestClose,
    keepEditing,
    discard: close,
    show: (tab) => (state.tab = tab),
    keepForLater: (value) => (state.saveAsDefault = value),
    use,
    inUse: (set) => sameParts(parts.rows, set.items),
    save: () => save(),
    confirmRemoval: () => save(true),
  })
}

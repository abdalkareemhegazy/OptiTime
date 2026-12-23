import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { semestersService } from '@/features/semesters/api/semesters.service'
import {
  DEFAULT_REMAINING_HOURS,
  MAX_GROUPS,
  MAX_GROUP_NAME,
  buildByYears,
  emptyGroup,
  groupProblems,
  shiftLocal,
} from '@/features/semesters/lib/priorityGroups'
import { semesterErrorKey } from '@/features/semesters/lib/semesterErrors'
import { isolateCode } from '@/lib/semesters'
import { toLocalInput } from '@/lib/clock'

const KEY = 'pages.semestersManagement.turns'

/** The server's reason for a group's opening → the panel's own words. */
const OPENS_REASONS = { outside_window: 'outsideWindow', before_previous: 'beforePrevious' }

function snapshot(groups) {
  return JSON.stringify(
    groups.map((group) => ({
      id: group.id,
      name_ar: group.name_ar,
      name_en: group.name_en,
      criteria: group.criteria,
      opens: group.opens,
    })),
  )
}

/**
 * A term's registration turns: read in its details (`show`), and changed in a
 * file of their own (`edit`, which AppFilePanel reads): the ordered groups,
 * how many students each takes as it is edited, and a way to build the usual
 * list — the expected graduates, then each year from the highest down.
 *
 * The counts come from the server, which is where the students are: every
 * change is sent as a preview, quietly, a moment after the last keystroke.
 */
export function usePriorityGroups({ can }) {
  const { t } = useI18n()
  const toast = useToast()

  /** The file the turns are changed in. */
  const open = ref(false)
  const target = ref(null)
  const loading = ref(false)
  const loadFailed = ref(false)
  const info = ref(null)
  const groups = ref([])
  const baseline = ref('[]')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const confirmingDiscard = ref(false)
  const counting = ref(false)
  const counts = ref({ groups: [], unmatched: 0, eligible: 0 })
  const generator = reactive({
    open: false,
    graduatesFirst: true,
    remainingHours: DEFAULT_REMAINING_HOURS,
    stepHours: 24,
    everyoneElse: false,
    start: '',
  })

  const editable = computed(
    () => Boolean(target.value) && !target.value.closed && can.editPriority.value,
  )
  const windows = computed(() => info.value?.windows ?? [])
  const hasWindow = computed(() => windows.value.length > 0)
  const dirty = computed(() => open.value && snapshot(groups.value) !== baseline.value)

  /** Where the first turn opens by default: the first registration window that has not ended. */
  const firstOpening = computed(() => {
    const now = new Date()
    const live = windows.value.find((row) => new Date(row.ends_at) > now) ?? windows.value[0]
    return live ? toLocalInput(live.starts_at) : ''
  })

  function adopt(payload) {
    info.value = payload
    groups.value = payload.groups
    baseline.value = snapshot(payload.groups)
    counts.value = {
      groups: payload.groups.map((group) => group.students_count),
      unmatched: payload.unmatched,
      eligible: payload.eligible,
    }
    generator.remainingHours = payload.defaultRemainingHours
  }

  async function load() {
    if (!target.value) return
    loading.value = true
    loadFailed.value = false
    try {
      await keptFirst(
        (get) => semestersService.getPriorityGroups(target.value.id, get),
        (payload) => {
          // What is already being changed is not taken away.
          if (dirty.value) return
          adopt(payload)
          generator.start = firstOpening.value
        },
      )
    } catch {
      loadFailed.value = true
    } finally {
      loading.value = false
    }
  }

  /** Reads a term's turns, to show them. */
  function show(view) {
    target.value = view
    info.value = null
    groups.value = []
    baseline.value = '[]'
    open.value = false
    load()
  }

  /** Opens their file; with none yet, on building them by year. */
  function edit() {
    if (!editable.value) return
    attempted.value = false
    serverError.value = ''
    serverFields.value = {}
    confirmingDiscard.value = false
    generator.open = groups.value.length === 0
    generator.start = generator.start || firstOpening.value
    open.value = true
  }

  function requestClose() {
    if (saving.value) return
    if (dirty.value && editable.value) {
      confirmingDiscard.value = true
      return
    }
    open.value = false
  }

  /** Shut without saving: the turns are read again as they are kept. */
  function discard() {
    confirmingDiscard.value = false
    open.value = false
    load()
  }

  function keepEditing() {
    confirmingDiscard.value = false
  }

  /* ---- Changing the list ----------------------------------------------------------- */

  function changed() {
    serverError.value = ''
    serverFields.value = {}
  }

  function addGroup() {
    if (!editable.value || groups.value.length >= MAX_GROUPS) return
    const last = groups.value[groups.value.length - 1]
    // A day after the last turn, or when the window opens.
    const opens = last?.opens ? shiftLocal(last.opens, 24) : firstOpening.value
    groups.value = [...groups.value, emptyGroup(opens)]
    changed()
  }

  function removeGroup(key) {
    if (!editable.value) return
    groups.value = groups.value.filter((group) => group.key !== key)
    changed()
  }

  /** Moves a group one place up (-1) or down (+1); its opening moves with the order it takes. */
  function move(key, step) {
    if (!editable.value) return
    const list = [...groups.value]
    const index = list.findIndex((group) => group.key === key)
    const other = index + step
    if (index < 0 || other < 0 || other >= list.length) return
    const openings = list.map((group) => group.opens)
    ;[list[index], list[other]] = [list[other], list[index]]
    // The moments stay in order; the groups trade places in it.
    list.forEach((group, i) => (group.opens = openings[i]))
    groups.value = list
    changed()
  }

  function setField(key, field, value) {
    if (!editable.value) return
    const group = groups.value.find((row) => row.key === key)
    if (!group) return
    group[field] = value
    changed()
  }

  function setCriterion(key, field, value) {
    if (!editable.value) return
    const group = groups.value.find((row) => row.key === key)
    if (!group) return
    group.criteria[field] = field === 'expected_graduation' ? Boolean(value) : value
    changed()
  }

  function toggleLevel(key, level) {
    if (!editable.value) return
    const group = groups.value.find((row) => row.key === key)
    if (!group) return
    const levels = new Set(group.criteria.levels)
    levels.has(level) ? levels.delete(level) : levels.add(level)
    group.criteria.levels = [...levels].sort((a, b) => a - b)
    changed()
  }

  function setGenerator(field, value) {
    if (field in generator) generator[field] = value
  }

  /** How many turns the generator would make. */
  const generatedCount = computed(
    () =>
      Math.min(MAX_GROUPS, Math.max(1, info.value?.maxLevel || 4)) +
      (generator.graduatesFirst ? 1 : 0) +
      (generator.everyoneElse ? 1 : 0),
  )

  /** Replaces the list with turns by year, from the generator's choices. */
  function build() {
    if (!editable.value) return
    groups.value = buildByYears({
      maxLevel: info.value?.maxLevel || 4,
      start: generator.start || firstOpening.value,
      stepHours: Number(generator.stepHours) || 24,
      graduatesFirst: generator.graduatesFirst,
      remainingHours: Number(generator.remainingHours) || 0,
      everyoneElse: generator.everyoneElse,
    })
    generator.open = false
    changed()
  }

  /* ---- Counting the students as the list changes ---------------------------------- */

  let timer = null
  let asked = 0
  watch(
    () => (open.value ? JSON.stringify(groups.value.map((group) => group.criteria)) : ''),
    (value, previous) => {
      if (!value || value === previous || !editable.value || !target.value) return
      clearTimeout(timer)
      timer = setTimeout(async () => {
        const ticket = ++asked
        counting.value = true
        try {
          const fallback = windows.value[0]?.starts_at ?? new Date().toISOString()
          const payload = await semestersService.previewPriorityGroups(
            target.value.id,
            groups.value,
            fallback,
          )
          if (ticket !== asked) return
          counts.value = {
            groups: payload.groups.map((group) => group.students_count),
            unmatched: payload.unmatched,
            eligible: payload.eligible,
          }
        } catch {
          // The counts stay as they were; saving says what is wrong.
        } finally {
          if (ticket === asked) counting.value = false
        }
      }, 380)
    },
  )

  /** Each group with its students, by position (a count belongs to a place in the order). */
  const rows = computed(() =>
    groups.value.map((group, index) => ({
      ...group,
      count: counts.value.groups[index] ?? 0,
    })),
  )

  /* ---- Checks and saving ----------------------------------------------------------- */

  const problems = computed(() => groupProblems(groups.value, windows.value))

  const errors = computed(() => {
    const found = {}
    if (attempted.value) {
      for (const [index, fields] of Object.entries(problems.value)) {
        for (const [field, reason] of Object.entries(fields)) {
          found[`${index}.${field}`] = t(`${KEY}.errors.${reason}`, { max: MAX_GROUP_NAME })
        }
      }
    }
    for (const [field, reason] of Object.entries(serverFields.value)) {
      found[field] = t(`${KEY}.errors.${reason}`, { max: MAX_GROUP_NAME })
    }
    return found
  })

  const valid = computed(() => Object.keys(problems.value).length === 0)

  async function save() {
    if (!editable.value || saving.value) return
    attempted.value = true
    if (!valid.value) return
    saving.value = true
    serverError.value = ''
    serverFields.value = {}
    try {
      adopt(await semestersService.savePriorityGroups(target.value.id, groups.value))
      attempted.value = false
      open.value = false
      toast.success(t(`${KEY}.toasts.saved`, { code: isolateCode(target.value.code) }))
    } catch (error) {
      const fields = {}
      for (const [field, messages] of Object.entries(error?.data?.errors ?? {})) {
        const match = /^groups\.(\d+)\.opens_at$/.exec(field)
        const reason = OPENS_REASONS[[].concat(messages)[0]]
        if (match && reason) fields[`${match[1]}.opens`] = reason
      }
      serverFields.value = fields
      serverError.value = Object.keys(fields).length
        ? t(`${KEY}.errors.checkRows`)
        : t(semesterErrorKey(error, 'save'))
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode: 'edit',
    target,
    loading,
    loadFailed,
    info,
    windows,
    hasWindow,
    rows,
    counts,
    counting,
    generator,
    generatedCount,
    editable,
    dirty,
    errors,
    saving,
    serverError,
    confirmingDiscard,
    maxGroups: MAX_GROUPS,
    show,
    edit,
    requestClose,
    discard,
    keepEditing,
    reload: load,
    addGroup,
    removeGroup,
    move,
    setField,
    setCriterion,
    toggleLevel,
    setGenerator,
    build,
    save,
  })
}

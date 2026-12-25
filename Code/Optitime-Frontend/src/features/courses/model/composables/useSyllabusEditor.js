import { compareCodes } from '@/lib/formats'
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { coursesService } from '@/features/courses/api/courses.service'
import {
  DEFAULT_WEEKS,
  MAX_DESCRIPTION,
  MAX_TITLE,
  MAX_TOPICS,
  MAX_WEEK,
  orderedTopics,
  parsePasted,
  partsShown,
  rowsOfPart,
  syllabusSnapshot,
  syllabusSummary,
  topicKey,
  topicsFromApi,
  topicsToApi,
  weeksOf,
} from '@/features/courses/lib/topics'

const KEY = 'pages.coursesManagement.syllabus'

/** The server's reason for a topic it refused → the message's key. */
const REASONS = {
  required: 'required',
  too_long: 'tooLong',
  week: 'week',
  missing: 'missing',
  duplicate: 'missing',
  not_taught: 'notTaught',
}

/**
 * A course's syllabus in a drawer over the course panel: its topics week by
 * week, in a part for its lectures and a part for its lab, added one by one,
 * pasted as a list, or copied from another course, and saved whole.
 *
 * @param {{ canEdit: import('vue').Ref<boolean>, courses: import('vue').Ref<object[]>, onSaved?: (id: string, topics: object[]) => void }} options
 */
export function useSyllabusEditor({ canEdit, courses, onSaved }) {
  const { t, locale } = useI18n()
  const toast = useToast()

  const state = reactive({
    open: false,
    courseId: '',
    code: '',
    name: '',
    loading: false,
    loadError: false,
    saving: false,
    serverError: '',
    rows: [],
    baseline: '',
    // The parts the course has, and the one being shown.
    parts: ['theory'],
    part: 'theory',
    guide: DEFAULT_WEEKS,
    extraWeeks: 0,
    attempted: false,
    serverFields: {},
    confirmingDiscard: false,
    expanded: {},
    panel: '',
    paste: { text: '', startWeek: 1, oneWeek: false },
    copy: { query: '', sourceId: '', mode: 'append', loading: false },
  })

  const readOnly = computed(() => !canEdit.value)
  const dirty = computed(() => state.open && syllabusSnapshot(state.rows) !== state.baseline)
  const shownParts = computed(() => partsShown(state.parts, state.rows))
  const weeks = computed(() =>
    weeksOf(state.rows, { guide: state.guide, extra: state.extraWeeks, part: state.part }),
  )
  const summary = computed(() => syllabusSummary(state.rows, state.guide, state.part))
  const counts = computed(() =>
    Object.fromEntries(shownParts.value.map((part) => [part, rowsOfPart(state.rows, part).length])),
  )
  /** The part shown is one the course no longer has: its topics are to go. */
  const untaught = computed(() => !state.parts.includes(state.part))
  const full = computed(() => state.rows.length >= MAX_TOPICS)

  /* ---- Opening and loading --------------------------------------------------------- */

  function reset() {
    Object.assign(state, {
      loading: false,
      loadError: false,
      saving: false,
      serverError: '',
      rows: [],
      baseline: syllabusSnapshot([]),
      parts: ['theory'],
      part: 'theory',
      extraWeeks: 0,
      attempted: false,
      serverFields: {},
      confirmingDiscard: false,
      expanded: {},
      panel: '',
    })
    state.paste.text = ''
    state.paste.startWeek = 1
    state.paste.oneWeek = false
    state.copy.query = ''
    state.copy.sourceId = ''
  }

  async function load() {
    state.loading = true
    state.loadError = false
    try {
      const data = await coursesService.getTopics(state.courseId)
      state.rows = topicsFromApi(data?.topics)
      state.parts = Array.isArray(data?.parts) && data.parts.length ? data.parts : ['theory']
      state.part = partsShown(state.parts, state.rows)[0]
      state.guide = Number(data?.weeks) || DEFAULT_WEEKS
      state.baseline = syllabusSnapshot(state.rows)
    } catch {
      state.loadError = true
    } finally {
      state.loading = false
    }
  }

  /** Opens on a saved course: `{ id, code, name }`. */
  function open(course) {
    if (!course?.id) return
    reset()
    state.courseId = course.id
    state.code = course.code || ''
    state.name = course.name || ''
    state.open = true
    load()
  }

  /* ---- Editing ----------------------------------------------------------------------- */

  function touched(key) {
    if (!key) return
    const next = { ...state.serverFields }
    delete next[key]
    state.serverFields = next
  }

  function row(key) {
    return state.rows.find((item) => item.key === key)
  }

  /** The lectures' part or the lab's. */
  function setPart(part) {
    if (shownParts.value.includes(part)) state.part = part
  }

  /** Every topic of the part shown into another part (one the course has). */
  function movePartTo(part) {
    if (readOnly.value || !state.parts.includes(part) || part === state.part) return
    for (const item of rowsOfPart(state.rows, state.part)) {
      item.component = part
      touched(item.key)
    }
    state.part = part
  }

  function addTopic(week) {
    if (readOnly.value || full.value) return null
    const item = {
      key: topicKey(),
      id: null,
      component: state.part,
      week_no: Math.min(MAX_WEEK, Math.max(1, Number(week) || 1)),
      title_ar: '',
      title_en: '',
      description: '',
      sort: 0,
    }
    // After the week's last topic of the part, so it is taught last in that week.
    const ordered = orderedTopics(rowsOfPart(state.rows, state.part))
    const lastInWeek = ordered.filter((r) => r.week_no === item.week_no).at(-1)
    const at = lastInWeek ? state.rows.indexOf(lastInWeek) + 1 : state.rows.length
    state.rows.splice(at, 0, item)
    return item.key
  }

  function removeTopic(key) {
    if (readOnly.value) return
    const at = state.rows.findIndex((item) => item.key === key)
    if (at >= 0) state.rows.splice(at, 1)
    touched(key)
  }

  /** Earlier or later within its week (and its part). */
  function moveTopic(key, direction) {
    if (readOnly.value) return
    const item = row(key)
    if (!item) return
    const siblings = orderedTopics(rowsOfPart(state.rows, item.component)).filter(
      (r) => r.week_no === item.week_no,
    )
    const at = siblings.indexOf(item)
    const other = siblings[at + (direction < 0 ? -1 : 1)]
    if (!other) return
    const i = state.rows.indexOf(item)
    const j = state.rows.indexOf(other)
    state.rows.splice(i, 1, other)
    state.rows.splice(j, 1, item)
  }

  /** To another week, taught last there. */
  function setWeek(key, week) {
    if (readOnly.value) return
    const item = row(key)
    const value = Math.min(MAX_WEEK, Math.max(1, Number(week) || 1))
    if (!item || item.week_no === value) return
    state.rows.splice(state.rows.indexOf(item), 1)
    item.week_no = value
    state.rows.push(item)
    touched(key)
  }

  function setField(key, field, value) {
    if (readOnly.value) return
    const item = row(key)
    if (!item || !['title_ar', 'title_en', 'description'].includes(field)) return
    item[field] = String(value ?? '')
    touched(key)
  }

  function toggleDetails(key) {
    state.expanded = { ...state.expanded, [key]: !state.expanded[key] }
  }

  function addWeek() {
    const last = weeks.value.length
    if (last < MAX_WEEK) state.extraWeeks += 1
  }

  /* ---- Pasting a list, copying another course's ------------------------------------------ */

  function openPanel(name) {
    if (readOnly.value) return
    state.panel = state.panel === name ? '' : name
  }

  function setPaste(field, value) {
    if (field === 'text') state.paste.text = String(value ?? '')
    else if (field === 'startWeek')
      state.paste.startWeek = Math.min(MAX_WEEK, Math.max(1, Number(value) || 1))
    else if (field === 'oneWeek') state.paste.oneWeek = Boolean(value)
  }

  function setCopy(field, value) {
    if (field === 'mode') state.copy.mode = value === 'replace' ? 'replace' : 'append'
    else if (field === 'query') state.copy.query = String(value ?? '')
  }

  const pastePreview = computed(() =>
    parsePasted(state.paste.text, {
      startWeek: state.paste.startWeek,
      oneWeek: state.paste.oneWeek,
    }),
  )

  function applyPaste() {
    if (readOnly.value) return
    const room = MAX_TOPICS - state.rows.length
    const topics = pastePreview.value.slice(0, Math.max(0, room))
    for (const topic of topics) {
      state.rows.push({
        key: topicKey(),
        id: null,
        component: state.part,
        description: '',
        sort: 0,
        ...topic,
      })
    }
    state.paste.text = ''
    state.panel = ''
    if (topics.length) toast.success(t(`${KEY}.toasts.pasted`, { count: topics.length }))
  }

  function nameOf(item) {
    return locale.value === 'ar' ? item.name_ar || item.name_en : item.name_en || item.name_ar
  }

  /** Courses to copy from: those with a syllabus first. */
  const copyChoices = computed(() => {
    const needle = state.copy.query.trim().toLowerCase()
    return (courses.value || [])
      .filter((item) => item.id !== state.courseId)
      .map((item) => ({
        id: item.id,
        code: item.code,
        name: nameOf(item),
        topics: Number(item.topics_count) || 0,
      }))
      .filter(
        (item) =>
          !needle ||
          item.code.toLowerCase().includes(needle) ||
          item.name.toLowerCase().includes(needle),
      )
      .sort((a, b) => Number(b.topics > 0) - Number(a.topics > 0) || compareCodes(a.code, b.code))
      .slice(0, 60)
  })

  /**
   * Another course's topics of the part shown, added after this part's or in
   * their place; they are new topics here.
   */
  async function copyFrom(sourceId) {
    if (readOnly.value || !sourceId || state.copy.loading) return
    state.copy.loading = true
    try {
      const data = await coursesService.getTopics(sourceId)
      const copied = rowsOfPart(topicsFromApi(data?.topics), state.part).map((item) => ({
        ...item,
        id: null,
      }))
      if (!copied.length) {
        toast.info(t(`${KEY}.copy.nonePart.${state.part}`))
        return
      }
      if (state.copy.mode === 'replace') {
        state.rows = state.rows.filter((item) => item.component !== state.part)
      }
      const room = MAX_TOPICS - state.rows.length
      state.rows.push(...copied.slice(0, Math.max(0, room)))
      state.panel = ''
      toast.success(t(`${KEY}.toasts.copied`, { count: Math.min(copied.length, room) }))
    } catch {
      toast.error(t(`${KEY}.errors.copy`))
    } finally {
      state.copy.loading = false
    }
  }

  /* ---- Checks and saving ------------------------------------------------------------------- */

  /** Key → the first problem of each topic, as it stands. */
  const clientErrors = computed(() => {
    const found = {}
    for (const item of state.rows) {
      if (!state.parts.includes(item.component)) found[item.key] = t(`${KEY}.errors.notTaught`)
      else if (!item.title_ar.trim()) found[item.key] = t(`${KEY}.errors.required`)
      else if (item.title_ar.trim().length > MAX_TITLE || item.title_en.trim().length > MAX_TITLE)
        found[item.key] = t(`${KEY}.errors.tooLong`, { max: MAX_TITLE })
      else if (item.description.trim().length > MAX_DESCRIPTION)
        found[item.key] = t(`${KEY}.errors.tooLong`, { max: MAX_DESCRIPTION })
    }
    return found
  })

  const errors = computed(() => ({
    ...state.serverFields,
    ...(state.attempted ? clientErrors.value : {}),
  }))

  async function save() {
    if (readOnly.value || state.saving || state.loading || state.loadError) return
    state.attempted = true
    state.serverError = ''
    if (Object.keys(clientErrors.value).length) {
      state.serverError = t(`${KEY}.errors.fix`)
      showPartWithError(clientErrors.value)
      return
    }
    if (!dirty.value) {
      state.open = false
      return
    }
    state.saving = true
    const sent = orderedTopics(state.rows)
    try {
      const data = await coursesService.saveTopics(state.courseId, topicsToApi(state.rows))
      const topics = data?.topics ?? []
      onSaved?.(state.courseId, topics)
      toast.success(t(`${KEY}.toasts.saved`))
      state.open = false
    } catch (error) {
      const fields = {}
      for (const [path, messages] of Object.entries(error?.data?.errors || {})) {
        const reason = Array.isArray(messages) ? messages[0] : messages
        const match = path.match(/^topics\.(\d+)\./)
        const item = match ? sent[Number(match[1])] : null
        if (item) {
          fields[item.key] = t(`${KEY}.errors.${REASONS[reason] || 'invalid'}`, {
            max: path.endsWith('.description') ? MAX_DESCRIPTION : MAX_TITLE,
          })
        }
      }
      state.serverFields = fields
      showPartWithError(fields)
      const tooMany = Object.values(error?.data?.errors || {})
        .flat()
        .includes('too_many')
      state.serverError = !error?.status
        ? t(`${KEY}.errors.network`)
        : error.status === 403
          ? t(`${KEY}.errors.forbidden`)
          : tooMany
            ? t(`${KEY}.errors.tooMany`, { max: MAX_TOPICS })
            : Object.keys(fields).length
              ? t(`${KEY}.errors.fix`)
              : t(`${KEY}.errors.save`)
    } finally {
      state.saving = false
    }
  }

  /** The part with a topic to correct, when the part shown has none. */
  function showPartWithError(found) {
    const marked = state.rows.filter((item) => found[item.key])
    if (marked.length && !marked.some((item) => item.component === state.part)) {
      state.part = marked[0].component
    }
  }

  function requestClose() {
    if (state.saving) return
    if (dirty.value && !readOnly.value) {
      state.confirmingDiscard = true
      return
    }
    state.open = false
  }

  function discard() {
    state.confirmingDiscard = false
    state.open = false
  }

  function keepEditing() {
    state.confirmingDiscard = false
  }

  return reactive({
    state,
    readOnly,
    dirty,
    shownParts,
    counts,
    untaught,
    weeks,
    summary,
    full,
    errors,
    pastePreview,
    copyChoices,
    maxTopics: MAX_TOPICS,
    maxWeek: MAX_WEEK,
    maxTitle: MAX_TITLE,
    maxDescription: MAX_DESCRIPTION,
    open,
    load,
    setPart,
    movePartTo,
    addTopic,
    removeTopic,
    moveTopic,
    setWeek,
    setField,
    toggleDetails,
    addWeek,
    openPanel,
    setPaste,
    setCopy,
    applyPaste,
    copyFrom,
    save,
    requestClose,
    discard,
    keepEditing,
  })
}

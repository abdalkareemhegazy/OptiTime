<template>
  <div
    ref="rootEl"
    class="tb"
    :class="{
      'is-dragging': Boolean(dragId),
      'is-building': building,
      'is-compact': compact,
      'is-personal': personal,
    }"
  >
    <!-- How much of the week is on screen: which day, which lengths, how many rows. -->
    <div class="tb__bar">
      <div class="seg" role="group" :aria-label="t(`${KEY}.dayView`)">
        <button
          type="button"
          class="seg__btn"
          :class="{ 'is-on': !focusedDay }"
          :aria-pressed="!focusedDay ? 'true' : 'false'"
          @click="focusDay('')"
        >
          <i class="bi bi-calendar-week" aria-hidden="true"></i>
          {{ t(`${KEY}.wholeWeek`) }}
        </button>
        <button
          v-for="day in days"
          :key="day.value"
          type="button"
          class="seg__btn"
          :class="{ 'is-on': focusedDay === day.value }"
          :aria-pressed="focusedDay === day.value ? 'true' : 'false'"
          @click="focusDay(day.value)"
        >
          {{ day.label }}
          <span v-if="day.value === today" class="seg__today">{{ todayLabel }}</span>
          <small class="seg__count">{{ dayTotals.get(day.value)?.count ?? 0 }}</small>
        </button>
      </div>

      <div
        v-if="!personal && lengths.length > 1"
        class="seg"
        role="group"
        :aria-label="t(`${KEY}.lengthView`)"
      >
        <button
          type="button"
          class="seg__btn"
          :class="{ 'is-on': !lengthFilter }"
          :aria-pressed="!lengthFilter ? 'true' : 'false'"
          @click="lengthFilter = 0"
        >
          {{ t(`${KEY}.allLengths`) }}
        </button>
        <button
          v-for="length in lengths"
          :key="length.minutes"
          type="button"
          class="seg__btn"
          :class="{ 'is-on': lengthFilter === length.minutes }"
          :aria-pressed="lengthFilter === length.minutes ? 'true' : 'false'"
          @click="lengthFilter = length.minutes"
        >
          {{ durationLabel(length.minutes, t) }}
          <small class="seg__count">{{ length.count }}</small>
        </button>
      </div>

      <span class="tb__spacer"></span>

      <label v-if="!personal" class="tb__size">
        <span>{{ t(`${KEY}.rowsPerPage`) }}</span>
        <select v-model.number="pageSize">
          <option v-for="size in PAGE_SIZES" :key="size" :value="size">
            {{ size ? size : t(`${KEY}.allRows`) }}
          </option>
        </select>
      </label>

      <button v-if="building" type="button" class="tb__add" @click="addAt(focusedDay, '')">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
        {{ t(`${KEY}.addLecture`) }}
      </button>
    </div>

    <div class="tb__scroll">
      <table class="tb__table" :style="{ '--days': shownDays.length }">
        <colgroup>
          <col class="tb__col-time" />
          <col v-for="day in shownDays" :key="day.value" />
        </colgroup>

        <thead>
          <tr>
            <th class="tb__corner" scope="col">
              <i class="bi bi-clock" aria-hidden="true"></i>
              {{ t(`${KEY}.time`) }}
            </th>
            <th
              v-for="day in shownDays"
              :key="day.value"
              class="tb__day"
              :class="{ 'is-today': day.value === today }"
              scope="col"
            >
              <!-- The day's name opens that day on its own, and closes it again. -->
              <button
                type="button"
                class="tb__day-btn"
                :aria-pressed="focusedDay === day.value ? 'true' : 'false'"
                :title="
                  focusedDay === day.value
                    ? t('pages.coordinatorWeeklySchedule.board.showWholeWeek')
                    : t('pages.coordinatorWeeklySchedule.board.showThisDay')
                "
                @click="focusDay(focusedDay === day.value ? '' : day.value)"
              >
                <span class="tb__day-name">{{ day.label }}</span>
                <span v-if="day.value === today" class="tb__today">{{ todayLabel }}</span>
                <i
                  :class="
                    focusedDay === day.value
                      ? 'bi bi-arrows-angle-expand'
                      : 'bi bi-arrows-angle-contract'
                  "
                  aria-hidden="true"
                ></i>
              </button>
              <span class="tb__day-sum">
                {{ t(`${KEY}.lectures`, { count: dayTotals.get(day.value)?.count ?? 0 }) }}
                <b v-if="dayTotals.get(day.value)?.hours">
                  {{ t(`${KEY}.hours`, { count: dayTotals.get(day.value).hours }) }}
                </b>
              </span>
            </th>
          </tr>
        </thead>

        <tbody>
          <template v-for="row in pageRows" :key="row.key">
            <!-- Lectures of one length together: the two-hour ones first, then
                 the three-hour ones, and so on. -->
            <tr v-if="row.opensGroup" class="tb__group">
              <td :colspan="shownDays.length + 1">
                <span class="tb__group-pill">
                  <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                  {{ t(`${KEY}.lengthGroup`, { length: durationLabel(row.minutes, t) }) }}
                  <small>{{
                    t(`${KEY}.lectures`, { count: groupCounts.get(row.minutes) ?? 0 })
                  }}</small>
                </span>
              </td>
            </tr>

            <tr class="tb__row">
              <th class="tb__time" scope="row">
                <span class="tb__range" dir="ltr">{{ row.start }} – {{ row.end }}</span>
                <em class="tb__span">{{ durationLabel(row.minutes, t) }}</em>
              </th>

              <td
                v-for="day in shownDays"
                :key="day.value"
                class="tb__cell"
                :class="[cellClass(day.value, row), { 'is-today': day.value === today }]"
                :style="heatmap ? { '--heat': heatOf(day.value, row) } : null"
                @dragover="onDragOver(day.value, row, $event)"
                @dragleave="onDragLeave(day.value, row)"
                @drop.prevent="onDrop(day.value, row)"
              >
                <div class="tb__lecs">
                  <article
                    v-for="(session, index) in cellOf(day.value, row)"
                    :key="session.id"
                    class="lec"
                    :class="{
                      'is-conflict': conflictIds.has(session.id),
                      'is-selected': session.id === selectedId,
                      'is-dimmed': highlightIds && !highlightIds.has(session.id),
                      'is-lensed': highlightIds && highlightIds.has(session.id),
                      'is-fresh': freshIds.has(session.id),
                      'is-lifted': dragId === session.id,
                      'is-movable': movable,
                      'is-current': session.id === currentId,
                    }"
                    :style="{ '--h': hueOf(session), '--i': index }"
                    :data-sid="session.id"
                    role="button"
                    tabindex="0"
                    :draggable="movable ? 'true' : 'false'"
                    :aria-label="ariaOf(session, row)"
                    :aria-pressed="session.id === selectedId ? 'true' : 'false'"
                    @click="$emit('select', session)"
                    @keydown.enter.prevent="$emit('select', session)"
                    @keydown.space.prevent="$emit('select', session)"
                    @dragstart="onDragStart(session, $event)"
                    @dragend="onDragEnd"
                  >
                    <span class="lec__bar" aria-hidden="true"></span>

                    <span v-if="session.id === currentId" class="lec__now">
                      <span class="lec__pulse" aria-hidden="true"></span>
                      {{ nowLabel }}
                    </span>

                    <span class="lec__top">
                      <b class="lec__course">{{
                        session.course_name || session.course_code || '—'
                      }}</b>
                      <button
                        v-if="building"
                        type="button"
                        class="lec__drop"
                        :aria-label="removeLabel"
                        :title="removeLabel"
                        @click.stop="$emit('remove', session)"
                        @keydown.enter.stop
                        @keydown.space.stop
                      >
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                      </button>
                    </span>

                    <span class="lec__tags">
                      <span v-if="labIds.has(session.id)" class="lec__tag">{{ labLabel }}</span>
                      <span v-if="freshIds.has(session.id)" class="lec__new">{{ freshLabel }}</span>
                      <span v-if="conflictIds.has(session.id)" class="lec__clash">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        {{ t(`${KEY}.clash`) }}
                      </span>
                    </span>

                    <span v-if="session.section_name" class="lec__line">
                      <i class="bi bi-people" aria-hidden="true"></i>
                      <span>{{ session.section_name }}</span>
                    </span>
                    <span v-if="showInstructor" class="lec__line">
                      <i class="bi bi-person-video3" aria-hidden="true"></i>
                      <span>{{ session.instructor_name || '—' }}</span>
                    </span>
                    <span class="lec__line lec__room">
                      <i class="bi bi-door-open" aria-hidden="true"></i>
                      <span>{{ session.room_name || '—' }}</span>
                    </span>
                  </article>
                </div>

                <!-- Where a dragged lecture would land, said before it is let go. -->
                <span
                  v-if="overKey === cellKeyOf(day.value, row) && dragId"
                  class="tb__hint"
                  :class="`is-${overVerdict}`"
                >
                  <i :class="HINT_ICONS[overVerdict] || HINT_ICONS.ok" aria-hidden="true"></i>
                  <template v-if="overVerdict === 'blocked'">{{
                    t(`${KEY}.dropBlocked`)
                  }}</template>
                  <template v-else>
                    <span dir="ltr">{{ landingOf(row) }}</span>
                    <span v-if="overVerdict === 'clash'">· {{ t(`${KEY}.dropClash`) }}</span>
                  </template>
                </span>

                <button
                  v-if="building && !cellOf(day.value, row).length && !dragId"
                  type="button"
                  class="tb__plus"
                  :aria-label="t(`${KEY}.addHere`)"
                  :title="t(`${KEY}.addHere`)"
                  @click="addAt(day.value, row.start)"
                >
                  <i class="bi bi-plus-lg" aria-hidden="true"></i>
                </button>
              </td>
            </tr>
          </template>

          <tr v-if="sessions.length && !rows.length" class="tb__none-row">
            <td :colspan="shownDays.length + 1">{{ t(`${KEY}.noMatch`) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="pageCount > 1" class="tb__pager" :aria-label="t(`${KEY}.pages`)">
      <button type="button" class="pg" :disabled="page <= 1" @click="page -= 1">
        <i class="bi bi-chevron-right flip-rtl" aria-hidden="true"></i>
        {{ t(`${KEY}.previous`) }}
      </button>
      <button
        v-for="number in pageNumbers"
        :key="number"
        type="button"
        class="pg pg--num"
        :class="{ 'is-on': number === page }"
        :aria-current="number === page ? 'page' : undefined"
        @click="page = number"
      >
        {{ number }}
      </button>
      <span class="tb__page-of">{{ t(`${KEY}.pageOf`, { page, pages: pageCount }) }}</span>
      <button type="button" class="pg" :disabled="page >= pageCount" @click="page += 1">
        {{ t(`${KEY}.next`) }}
        <i class="bi bi-chevron-left flip-rtl" aria-hidden="true"></i>
      </button>
    </nav>

    <slot></slot>
  </div>
</template>

<script setup>
/**
 * The week as a timetable: days across the top, times down the side.
 *
 * The times are not a ruler of equal steps. They are the times the lectures
 * actually run — "08:00 – 10:00", "08:00 – 11:00" — one row for each, taken
 * from the week itself after it is generated. A lecture is always as long as
 * its own row, so nothing is stretched, squeezed or folded away, and every
 * lecture sits in exactly one cell.
 *
 * Rows are grouped by length, shortest first: all the two-hour lectures, then
 * the three-hour ones, then the four-hour ones. The whole week is never put on
 * screen at once — it comes a page of rows at a time, one day can be opened on
 * its own, and one length can be looked at alone.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  courseHue,
  durationLabel,
  sessionMinutes,
  sessionSpan,
  toMinutes,
  toTime,
} from '@/features/coordinator-schedule/lib/scheduleBoard'

const KEY = 'pages.coordinatorWeeklySchedule.board.table'
const PAGE_SIZES = [4, 6, 10, 20, 0]
const PAGE_SIZE_STORE = 'optitime.board.rowsPerPage'

const HINT_ICONS = {
  ok: 'bi bi-box-arrow-in-down',
  clash: 'bi bi-exclamation-triangle-fill',
  blocked: 'bi bi-slash-circle',
  self: 'bi bi-arrow-return-left',
}

const props = defineProps({
  /** [{ value, label }] — the study days, in the week's own order. */
  days: { type: Array, default: () => [] },
  sessions: { type: Array, default: () => [] },
  conflictIds: { type: Object, default: () => new Set() },
  labIds: { type: Object, default: () => new Set() },
  freshIds: { type: Object, default: () => new Set() },
  /** Non-null while a search is on: everything outside it fades back. */
  highlightIds: { type: Object, default: null },
  selectedId: { type: String, default: '' },
  /** Lectures may be dragged to another day and time. */
  movable: { type: Boolean, default: false },
  /** The week is being laid out by hand: lectures can be added and removed. */
  building: { type: Boolean, default: false },
  heatmap: { type: Boolean, default: false },
  compact: { type: Boolean, default: false },
  /** (sessionId, day, start) → 'ok' | 'clash' | 'blocked' | 'self' */
  predict: { type: Function, default: () => 'ok' },
  labLabel: { type: String, default: 'Lab' },
  freshLabel: { type: String, default: 'New' },
  removeLabel: { type: String, default: '' },
  /**
   * One person's own week — a teacher's or a student's: read only, every row
   * on one page, no length switch, and on a phone it opens on today.
   */
  personal: { type: Boolean, default: false },
  /** The day it is, marked on the table; '' when today is not a study day. */
  today: { type: String, default: '' },
  todayLabel: { type: String, default: '' },
  /** The lecture running right now, if any. */
  currentId: { type: String, default: '' },
  nowLabel: { type: String, default: '' },
  /** Off on a teacher's own week, where every lecture is theirs. */
  showInstructor: { type: Boolean, default: true },
})

const emit = defineEmits(['select', 'move', 'add', 'remove'])

const { t } = useI18n()
const rootEl = ref(null)

/* ---- What is on screen ------------------------------------------------------------ */

const focusedDay = ref('')
const lengthFilter = ref(0)
const page = ref(1)

const DEFAULT_PAGE_SIZE = 6

function readPageSize() {
  try {
    // Nothing saved is not the same as "all": Number(null) is 0, which is.
    const raw = window.localStorage.getItem(PAGE_SIZE_STORE)
    if (raw === null || raw === '') return DEFAULT_PAGE_SIZE
    const saved = Number(raw)
    return PAGE_SIZES.includes(saved) ? saved : DEFAULT_PAGE_SIZE
  } catch {
    return DEFAULT_PAGE_SIZE
  }
}
// A personal week is a handful of rows and shown whole; the choice of page size
// belongs to the coordinator's board and is not touched from here.
const pageSize = ref(props.personal ? 0 : readPageSize())
watch(pageSize, (size) => {
  if (props.personal) return
  try {
    window.localStorage.setItem(PAGE_SIZE_STORE, String(size))
  } catch {
    // A private window keeps the choice for this visit only.
  }
})

/**
 * On a phone five columns do not fit, so a personal week opens on one day —
 * today when it is a study day, the first day otherwise — and the day switch
 * above the table moves between them.
 */
function isNarrow() {
  try {
    return window.matchMedia('(max-width: 760px)').matches
  } catch {
    return false
  }
}

function openOnOneDayIfNarrow() {
  if (!props.personal || focusedDay.value || !props.days.length) return
  if (!isNarrow()) return
  const today = props.days.find((day) => day.value === props.today)
  focusedDay.value = (today ?? props.days[0]).value
}

onMounted(openOnOneDayIfNarrow)
watch(() => props.days.length, openOnOneDayIfNarrow)

function focusDay(day) {
  focusedDay.value = day
}

const shownDays = computed(() =>
  focusedDay.value ? props.days.filter((day) => day.value === focusedDay.value) : props.days,
)

const shownDayValues = computed(() => new Set(shownDays.value.map((day) => day.value)))

function minutesOf(session) {
  return sessionMinutes(session) || 0
}

function endOf(session) {
  return session.end || toTime(sessionSpan(session).start + minutesOf(session))
}

/** The lectures of the days on screen, before the length is chosen. */
const dayLectures = computed(() =>
  props.sessions.filter((session) => shownDayValues.value.has(session.day)),
)

/** The lengths the week actually has, for the length switch. */
const lengths = computed(() => {
  const counts = new Map()
  for (const session of dayLectures.value) {
    const minutes = minutesOf(session)
    counts.set(minutes, (counts.get(minutes) ?? 0) + 1)
  }
  return [...counts.entries()]
    .map(([minutes, count]) => ({ minutes, count }))
    .sort((a, b) => a.minutes - b.minutes)
})

const lectures = computed(() =>
  lengthFilter.value
    ? dayLectures.value.filter((session) => minutesOf(session) === lengthFilter.value)
    : dayLectures.value,
)

/**
 * One row for every time a lecture runs, shortest lectures first and, within
 * one length, earliest first.
 */
const rows = computed(() => {
  const byKey = new Map()
  for (const session of lectures.value) {
    const end = endOf(session)
    const key = `${session.start}|${end}`
    if (byKey.has(key)) continue
    byKey.set(key, {
      key,
      start: session.start,
      end,
      startMin: toMinutes(session.start),
      minutes: minutesOf(session),
    })
  }
  return [...byKey.values()].sort((a, b) => a.minutes - b.minutes || a.startMin - b.startMin)
})

const groupCounts = computed(() => {
  const counts = new Map()
  for (const session of lectures.value) {
    const minutes = minutesOf(session)
    counts.set(minutes, (counts.get(minutes) ?? 0) + 1)
  }
  return counts
})

const pageCount = computed(() =>
  pageSize.value ? Math.max(1, Math.ceil(rows.value.length / pageSize.value)) : 1,
)

/** A page of rows, each saying whether it begins a group of one length. */
const pageRows = computed(() => {
  const from = pageSize.value ? (page.value - 1) * pageSize.value : 0
  const slice = pageSize.value ? rows.value.slice(from, from + pageSize.value) : rows.value
  return slice.map((row, index) => ({
    ...row,
    opensGroup: index === 0 || slice[index - 1].minutes !== row.minutes,
  }))
})

/** At most seven page numbers, the current one in the middle when it can be. */
const pageNumbers = computed(() => {
  const total = pageCount.value
  const span = Math.min(7, total)
  const first = Math.max(1, Math.min(page.value - Math.floor(span / 2), total - span + 1))
  return Array.from({ length: span }, (_, index) => first + index)
})

// A different view starts at its first page; a shrinking one never shows a page past its end.
watch([focusedDay, lengthFilter, pageSize], () => {
  page.value = 1
})
watch(pageCount, (count) => {
  if (page.value > count) page.value = count
})
// A length that no longer exists (the last lecture of it moved) stops filtering.
watch(lengths, (list) => {
  if (lengthFilter.value && !list.some((item) => item.minutes === lengthFilter.value)) {
    lengthFilter.value = 0
  }
})
// A day that is no longer a study day stops being the one on screen.
watch(
  () => props.days.map((day) => day.value).join(','),
  () => {
    if (focusedDay.value && !props.days.some((day) => day.value === focusedDay.value)) {
      focusedDay.value = ''
    }
  },
)

/* ---- Cells --------------------------------------------------------------------- */

function cellKeyOf(day, row) {
  return `${day}|${row.key}`
}

const cells = computed(() => {
  const map = new Map()
  for (const session of lectures.value) {
    const key = `${session.day}|${session.start}|${endOf(session)}`
    if (!map.has(key)) map.set(key, [])
    map.get(key).push(session)
  }
  for (const list of map.values()) {
    list.sort((a, b) =>
      `${a.course_name || a.course_code}`.localeCompare(`${b.course_name || b.course_code}`),
    )
  }
  return map
})

function cellOf(day, row) {
  return cells.value.get(cellKeyOf(day, row)) ?? []
}

const busiestCell = computed(() =>
  Math.max(1, ...[...cells.value.values()].map((list) => list.length)),
)

function heatOf(day, row) {
  return Math.round((cellOf(day, row).length / busiestCell.value) * 100) / 100
}

/** How many lectures, and how many hours, each day carries. */
const dayTotals = computed(() => {
  const totals = new Map()
  for (const day of props.days) totals.set(day.value, { count: 0, minutes: 0, hours: 0 })
  for (const session of props.sessions) {
    const total = totals.get(session.day)
    if (!total) continue
    total.count += 1
    total.minutes += minutesOf(session)
  }
  for (const total of totals.values()) total.hours = Math.round((total.minutes / 60) * 10) / 10
  return totals
})

function hueOf(session) {
  return courseHue(session.course_code || session.course_id || session.id)
}

function ariaOf(session, row) {
  return [
    session.course_name || session.course_code,
    session.section_name,
    `${row.start} – ${row.end}`,
    session.instructor_name,
    session.room_name,
    props.conflictIds.has(session.id) ? t(`${KEY}.clash`) : '',
  ]
    .filter(Boolean)
    .join(' · ')
}

/* ---- Dragging a lecture to another day and time -------------------------------- */

const dragId = ref('')
const overKey = ref('')
const overVerdict = ref('ok')

const dragged = computed(() => props.sessions.find((session) => session.id === dragId.value))

function onDragStart(session, event) {
  if (!props.movable) {
    event.preventDefault()
    return
  }
  dragId.value = session.id
  event.dataTransfer.effectAllowed = 'move'
  // Firefox only starts a drag when some data is set.
  event.dataTransfer.setData('text/plain', `${session.id}`)
}

function onDragOver(day, row, event) {
  if (!dragId.value) return
  const verdict = props.predict(dragId.value, day, row.start) || 'blocked'
  overKey.value = cellKeyOf(day, row)
  overVerdict.value = verdict
  // Only a place the lecture can actually go accepts the drop.
  if (verdict === 'blocked' || verdict === 'self') return
  event.preventDefault()
  event.dataTransfer.dropEffect = 'move'
}

function onDragLeave(day, row) {
  if (overKey.value === cellKeyOf(day, row)) overKey.value = ''
}

function onDrop(day, row) {
  const id = dragId.value
  const verdict = overVerdict.value
  onDragEnd()
  if (!id || verdict === 'blocked' || verdict === 'self') return
  emit('move', { id, day, start: row.start })
}

function onDragEnd() {
  dragId.value = ''
  overKey.value = ''
  overVerdict.value = 'ok'
}

/** Where the dragged lecture would end up: its own length, from this row's start. */
function landingOf(row) {
  const minutes = dragged.value ? minutesOf(dragged.value) : row.minutes
  return `${row.start} – ${toTime(row.startMin + minutes)}`
}

function cellClass(day, row) {
  const key = cellKeyOf(day, row)
  return {
    'is-empty': !cellOf(day, row).length,
    'is-over': overKey.value === key && Boolean(dragId.value),
    [`is-${overVerdict.value}`]: overKey.value === key && Boolean(dragId.value),
    'is-hot': props.heatmap && cellOf(day, row).length > 0,
  }
}

/* ---- Building by hand ----------------------------------------------------------- */

function addAt(day, start) {
  emit('add', { day: day || '', start: start || '' })
}

/* ---- Bringing one lecture into view --------------------------------------------- */

/**
 * Shows a lecture wherever it now is: on its day if one day is open, with its
 * length if one length is chosen, and on the page that holds its row.
 */
async function reveal(id) {
  const session = props.sessions.find((item) => item.id === id)
  if (!session) return
  if (focusedDay.value && focusedDay.value !== session.day) focusedDay.value = session.day
  if (lengthFilter.value && lengthFilter.value !== minutesOf(session)) lengthFilter.value = 0
  await nextTick()

  const index = rows.value.findIndex(
    (row) => row.start === session.start && row.end === endOf(session),
  )
  if (index >= 0 && pageSize.value) page.value = Math.floor(index / pageSize.value) + 1
  await nextTick()

  const card = rootEl.value?.querySelector(`[data-sid="${CSS.escape(`${id}`)}"]`)
  card?.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' })
}

defineExpose({ reveal })
</script>

<style scoped>
.tb {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  min-height: 420px;
}

/* ---- The view bar ---------------------------------------------------------------- */

.tb__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
}

.tb__spacer {
  flex: 1 1 auto;
}

.seg {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.seg__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-text-soft);
  font: inherit;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.seg__btn:hover {
  color: var(--ot-text);
}

.seg__btn.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 8px -3px rgba(40, 30, 120, 0.3);
}

.seg__btn:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 1px;
}

.seg__count {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: 0.66rem;
  font-weight: 800;
  text-align: center;
}

.seg__btn.is-on .seg__count {
  background: color-mix(in srgb, var(--ot-brand-500) 14%, transparent);
}

.tb__size {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.74rem;
  font-weight: 700;
  color: var(--ot-text-soft);
}

.tb__size select {
  padding: 5px 10px;
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
}

.tb__add {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font: inherit;
  font-size: 0.8rem;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 8px 18px -10px rgba(109, 94, 252, 0.8);
}

/* ---- The table -------------------------------------------------------------------- */

/* The times stay put down the side while a wide week scrolls across. */
.tb__scroll {
  overflow: auto;
  max-height: max(520px, calc(100dvh - 240px));
  border-radius: var(--ot-r-lg);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.tb__table {
  width: 100%;
  min-width: calc(136px + var(--days) * 210px);
  border-collapse: separate;
  border-spacing: 0;
  table-layout: fixed;
}

.tb__col-time {
  width: 136px;
}

.tb__corner,
.tb__day {
  position: sticky;
  top: 0;
  z-index: 3;
  padding: 10px 12px;
  background: color-mix(in srgb, var(--ot-surface) 94%, transparent);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  border-bottom: 1px solid var(--ot-border);
  text-align: start;
  vertical-align: bottom;
}

.tb__corner {
  inset-inline-start: 0;
  z-index: 4;
  font-size: 0.72rem;
  font-weight: 800;
  color: var(--ot-text-soft);
  border-inline-end: 1px solid var(--ot-border);
}

.tb__day {
  border-inline-end: 1px solid var(--ot-border);
}

.tb__day:last-child {
  border-inline-end: 0;
}

.tb__day-btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 2px 0;
  border: 0;
  background: none;
  color: var(--ot-text);
  font: inherit;
  cursor: pointer;
}

.tb__day-btn i {
  font-size: 11px;
  color: var(--ot-text-soft);
  opacity: 0;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.tb__day-btn:hover i,
.tb__day-btn:focus-visible i,
.tb__day-btn[aria-pressed='true'] i {
  opacity: 1;
}

.tb__day-name {
  font-size: 0.95rem;
  font-weight: 800;
}

.tb__day-sum {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 8px;
  margin-top: 2px;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-soft);
}

.tb__day-sum b {
  font-weight: 800;
  color: var(--ot-text);
}

/* A band that opens each group of one length. */
.tb__group td {
  padding: 10px 12px 6px;
  background: var(--ot-surface-2);
  border-bottom: 1px solid var(--ot-border);
}

.tb__group-pill {
  position: sticky;
  inset-inline-start: 12px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  font-size: 0.76rem;
  font-weight: 800;
  color: var(--ot-brand-700, #4a32cf);
}

.tb__group-pill small {
  font-weight: 700;
  color: var(--ot-text-soft);
}

/* The time of the row, on the side the reader starts from. */
.tb__time {
  position: sticky;
  inset-inline-start: 0;
  z-index: 2;
  padding: 12px;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
  border-inline-end: 1px solid var(--ot-border);
  text-align: start;
  vertical-align: top;
}

.tb__range {
  display: block;
  font-size: 0.86rem;
  font-weight: 800;
  letter-spacing: -0.01em;
  font-variant-numeric: tabular-nums;
  color: var(--ot-text);
  white-space: nowrap;
}

.tb__span {
  display: inline-block;
  margin-top: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.66rem;
  font-style: normal;
  font-weight: 800;
}

.tb__cell {
  position: relative;
  padding: 8px;
  border-bottom: 1px solid var(--ot-border);
  border-inline-end: 1px solid var(--ot-border);
  vertical-align: top;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.tb__cell:last-child {
  border-inline-end: 0;
}

.tb__cell.is-hot {
  background: rgba(244, 63, 94, calc(var(--heat, 0) * 0.16));
}

/* A wide day lays its lectures side by side; a narrow one stacks them. */
.tb__lecs {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 8px;
}

.tb__cell.is-over.is-ok,
.tb__cell.is-over.is-self {
  background: color-mix(in srgb, #10b981 12%, transparent);
  box-shadow: inset 0 0 0 2px #34d399;
}

.tb__cell.is-over.is-clash {
  background: color-mix(in srgb, #f59e0b 12%, transparent);
  box-shadow: inset 0 0 0 2px #fbbf24;
}

.tb__cell.is-over.is-blocked {
  background: color-mix(in srgb, #f43f5e 10%, transparent);
  box-shadow: inset 0 0 0 2px #fb7185;
  cursor: not-allowed;
}

.tb__hint {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-top: 6px;
  padding: 3px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: 0.68rem;
  font-weight: 800;
  box-shadow: 0 4px 12px -6px rgba(0, 0, 0, 0.3);
  pointer-events: none;
}

.tb__hint.is-ok {
  color: #047857;
}

.tb__hint.is-clash {
  color: #b45309;
}

.tb__hint.is-blocked {
  color: #be123c;
}

.tb__plus {
  display: grid;
  place-items: center;
  width: 100%;
  min-height: 44px;
  border: 1.5px dashed var(--ot-border-strong);
  border-radius: 12px;
  background: transparent;
  color: var(--ot-text-soft);
  cursor: pointer;
  opacity: 0;
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.tb__cell:hover .tb__plus,
.tb__plus:focus-visible {
  opacity: 1;
}

.tb__plus:hover {
  border-color: var(--ot-brand-500);
  color: var(--ot-brand-700, #4a32cf);
}

.tb__none-row td {
  padding: 36px 16px;
  text-align: center;
  font-size: 0.85rem;
  color: var(--ot-text-soft);
}

/* ---- One lecture -------------------------------------------------------------------- */

.lec {
  --tint: hsl(var(--h) 92% 97%);
  --edge: hsl(var(--h) 62% 86%);
  --accent: hsl(var(--h) 72% 56%);
  --ink: hsl(var(--h) 55% 24%);

  position: relative;
  display: grid;
  gap: 3px;
  min-width: 0;
  padding: 9px 10px 10px;
  padding-inline: 14px 10px;
  border-radius: 13px;
  background: var(--tint);
  border: 1px solid var(--edge);
  color: var(--ink);
  cursor: pointer;
  outline: none;
  user-select: none;
  box-shadow: 0 1px 2px hsl(var(--h) 40% 30% / 0.06);
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    box-shadow var(--ot-d-base) var(--ot-ease),
    opacity var(--ot-d-slow) var(--ot-ease),
    filter var(--ot-d-slow) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: lec-in 480ms var(--ot-ease-out) backwards;
  animation-delay: min(calc(var(--i) * 40ms), 400ms);
}

@keyframes lec-in {
  0% {
    opacity: 0;
    transform: translateY(8px) scale(0.97);
  }
}

.lec.is-movable {
  cursor: grab;
}

.lec.is-movable:active {
  cursor: grabbing;
}

.lec:hover {
  transform: translateY(-2px);
  border-color: hsl(var(--h) 60% 76%);
  box-shadow:
    0 12px 22px -14px hsl(var(--h) 60% 35% / 0.55),
    0 2px 4px hsl(var(--h) 40% 30% / 0.06);
}

.lec:focus-visible {
  box-shadow: 0 0 0 3px hsl(var(--h) 80% 60% / 0.45);
}

.lec__bar {
  position: absolute;
  inset-block: 9px;
  inset-inline-start: 6px;
  width: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--accent);
}

.lec__top {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  min-width: 0;
}

/* The course by its name, which is what somebody scanning a week looks for. */
.lec__course {
  flex: 1 1 auto;
  min-width: 0;
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  overflow: hidden;
  font-size: 0.86rem;
  font-weight: 800;
  line-height: 1.35;
}

.lec__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.lec__tags:empty {
  display: none;
}

.lec__tag,
.lec__new,
.lec__clash {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  font-size: 0.6rem;
  font-weight: 800;
}

.lec__tag {
  background: hsl(var(--h) 70% 89%);
  color: var(--ink);
}

.lec__new {
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
}

.lec__clash {
  background: #ffe4e6;
  color: #9f1239;
}

.lec__line {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 0.72rem;
  font-weight: 600;
  color: hsl(var(--h) 38% 34%);
}

.lec__line span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lec__line i {
  flex: none;
  font-size: 11px;
  opacity: 0.75;
}

.lec__room {
  font-weight: 800;
  color: hsl(var(--h) 48% 28%);
}

.tb.is-compact .lec__line:not(.lec__room) {
  display: none;
}

.lec__drop {
  flex: none;
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: hsl(var(--h) 60% 90%);
  color: var(--ink);
  font-size: 9px;
  cursor: pointer;
}

.lec__drop:hover {
  background: #fecdd3;
  color: #9f1239;
}

.lec.is-conflict {
  border-color: #fda4af;
  background: linear-gradient(180deg, #fff1f2, var(--tint));
}

.lec.is-selected {
  border-color: var(--accent);
  box-shadow:
    0 0 0 2px hsl(var(--h) 72% 56% / 0.4),
    0 12px 22px -14px hsl(var(--h) 60% 35% / 0.5);
}

.lec.is-dimmed {
  opacity: 0.3;
  filter: saturate(0.5);
}

.lec.is-lensed {
  box-shadow:
    0 0 0 2px hsl(var(--h) 80% 60% / 0.5),
    0 10px 20px -12px hsl(var(--h) 60% 35% / 0.5);
}

.lec.is-lifted {
  opacity: 0.45;
  transform: scale(0.97);
}

.tb.is-dragging .lec:not(.is-lifted) {
  pointer-events: none;
}

/* ---- Today, and the lecture running now ------------------------------------------------ */

.seg__today,
.tb__today {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  color: #fff;
  font-size: 0.6rem;
  font-weight: 800;
}

.tb__day.is-today {
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
  box-shadow: inset 0 -2px 0 var(--ot-brand-500);
}

.tb__cell.is-today {
  background: color-mix(in srgb, var(--ot-brand-500) 3%, transparent);
}

.lec.is-current {
  border-color: color-mix(in srgb, var(--ot-danger) 55%, transparent);
  box-shadow:
    0 0 0 2px color-mix(in srgb, var(--ot-danger) 30%, transparent),
    0 12px 22px -14px hsl(var(--h) 60% 35% / 0.5);
}

.lec__now {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: var(--ot-danger);
  font-size: 0.62rem;
  font-weight: 800;
}

.lec__pulse {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-danger);
  animation: now-pulse 1.4s var(--ot-ease) infinite;
}

@keyframes now-pulse {
  50% {
    box-shadow: 0 0 0 5px color-mix(in srgb, var(--ot-danger) 18%, transparent);
  }
}

/* A personal week is read, not rearranged. */
.tb.is-personal .lec {
  cursor: pointer;
}

/* ---- Pages -------------------------------------------------------------------------- */

.tb__pager {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 6px;
}

.pg {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-width: 36px;
  height: 34px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
  justify-content: center;
}

.pg:disabled {
  opacity: 0.45;
  cursor: default;
}

.pg.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
}

.tb__page-of {
  padding: 0 6px;
  font-size: 0.74rem;
  font-weight: 700;
  color: var(--ot-text-soft);
}

/* Chevrons point the way the pages turn, in either direction of reading. */
:dir(ltr) .flip-rtl {
  transform: scaleX(-1);
}

/* On a phone the times column narrows so the one open day keeps its width. */
@media (max-width: 760px) {
  .tb__table {
    min-width: calc(96px + var(--days) * 200px);
  }

  .tb__col-time {
    width: 96px;
  }

  .tb__time {
    padding: 10px 8px;
  }

  .tb__range {
    font-size: 0.76rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .lec {
    animation: none;
  }

  .lec__pulse {
    animation: none;
  }

  .lec:hover {
    transform: none;
  }
}
</style>

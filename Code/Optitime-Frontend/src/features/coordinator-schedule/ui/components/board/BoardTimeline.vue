<template>
  <div
    class="tl"
    :class="{
      'is-dragging': dragging,
      'is-building': building,
      'is-week': week,
      'is-compact': compact,
    }"
    :style="{
      '--label-w': `${labelWidth}px`,
      '--day-w': `${dayWidth}px`,
      '--days': days.length,
      '--hour-w': `${ppx * 60}px`,
      '--lane-h': `${laneHeight}px`,
    }"
  >
    <div ref="scrollEl" class="tl__scroll">
      <div class="tl__grid">
        <!-- The corner: what the rows are, and how many. -->
        <div class="tl__corner">
          <i
            :class="by === 'room' ? 'bi bi-door-open' : 'bi bi-person-video3'"
            aria-hidden="true"
          ></i>
          <span>{{ t(`${KEY}.by.${by}`) }}</span>
          <small>{{
            t(countKey(`${KEY}.rows.${by}`, busyRows, { hundred: true }), { count: busyRows })
          }}</small>
        </div>

        <!-- Each day's head: its name and what it holds, over its own ruler of hours. -->
        <div
          v-for="day in days"
          :key="`head-${day.value}`"
          class="tl__head"
          :class="{ 'is-today': day.value === today }"
        >
          <button
            type="button"
            class="tl__day"
            :title="week ? t(`${KEY}.showDay`) : t(`${KEY}.showWeek`)"
            @click="$emit('focus', week ? day.value : '')"
          >
            <span class="tl__day-name">{{ day.label }}</span>
            <em v-if="day.value === today" class="tl__today">{{ t(`${KEY}.today`) }}</em>
            <small>{{
              t(countKey(`${KEY}.lectures`, countOf(day.value), { zero: true }), {
                count: countOf(day.value),
              })
            }}</small>
            <i
              :class="week ? 'bi bi-arrows-angle-expand' : 'bi bi-arrows-angle-contract'"
              aria-hidden="true"
            ></i>
          </button>
          <div class="tl__ruler" aria-hidden="true">
            <span
              v-for="hour in rulerHours"
              :key="hour.minute"
              class="tl__hour"
              :class="{ 'is-first': hour.minute === axis.start }"
              :style="{ insetInlineStart: `${(hour.minute - axis.start) * ppx}px` }"
              >{{ hour.label }}</span
            >
          </div>
        </div>

        <template v-for="row in rows" :key="row.id">
          <div
            class="tl__label"
            :class="{
              'is-clash': row.clash,
              'is-idle': !row.sessions.length,
              'is-picked': pickedRow === row.id,
            }"
            :style="{ height: `${rowHeight(row)}px` }"
          >
            <span class="tl__name">
              <bdi>{{ row.label }}</bdi>
              <i
                v-if="row.lab"
                class="bi bi-pc-display"
                :title="t(`${KEY}.marks.lab`)"
                aria-hidden="true"
              ></i>
            </span>
            <small class="tl__meta">
              <span v-if="row.capacity">{{
                t(countKey(`${KEY}.seats`, row.capacity, { hundred: true }), {
                  count: row.capacity,
                })
              }}</span>
              <span>{{
                row.sessions.length
                  ? t(`${KEY}.busy`, { hours: Math.round((row.minutes / 60) * 10) / 10 })
                  : t(`${KEY}.free`)
              }}</span>
            </small>
            <span
              v-if="by === 'room' && row.sessions.length"
              class="tl__use"
              :title="t(`${KEY}.usage`, { percent: usageOf(row) })"
              ><span :style="{ width: `${usageOf(row)}%` }"></span
            ></span>
            <span v-if="row.clash" class="tl__clash" :title="t(`${KEY}.rowClash.${by}`)">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            </span>
          </div>

          <div
            v-for="day in days"
            :key="`${row.id}-${day.value}`"
            class="tl__cell"
            :class="{
              'is-today': day.value === today,
              'is-over': ghost?.row === row.id && ghost?.day === day.value,
            }"
            :style="{ height: `${rowHeight(row)}px` }"
            :data-row="row.id"
            :data-day="day.value"
            @dragover="onDragOver(row, day.value, $event)"
            @dragleave="onDragLeave(row, day.value, $event)"
            @drop.prevent="onDrop(row, day.value)"
            @mousemove="onHover(row, day.value, $event)"
            @mouseleave="hover = null"
            @click="onCellClick(row, day.value, $event)"
          >
            <div
              v-for="band in breaks"
              :key="`break-${band.start}`"
              class="tl__break"
              :style="bandStyle(band)"
            ></div>
            <div
              v-for="band in closedOf(day.value)"
              :key="`closed-${band.start}`"
              class="tl__closed"
              :style="bandStyle(band)"
            ></div>

            <div
              v-for="item in barsOf(row, day.value)"
              :key="item.session.id"
              class="tl__bar"
              :style="barStyle(item)"
              @dragstart="onDragStart(item.session, $event)"
              @dragend="onDragEnd"
            >
              <BoardBlock
                :conflict="conflictIds.has(item.session.id)"
                :dimmed="Boolean(highlightIds) && !highlightIds.has(item.session.id)"
                :fresh="freshIds.has(item.session.id)"
                :lab="labIds.has(item.session.id)"
                :lensed="Boolean(highlightIds) && highlightIds.has(item.session.id)"
                :lifted="dragId === item.session.id"
                :movable="movable"
                :note="noteCounts.get(item.session.id) || 0"
                :now="item.session.id === currentId"
                :problem-title="problemTitles.get(item.session.id) || ''"
                :removable="building && !week"
                :selected="item.session.id === selectedId"
                :session="item.session"
                :shape="week ? 'chip' : 'wide'"
                :show-room="by !== 'room'"
                :show-teacher="by !== 'teacher' && showTeacher"
                @remove="$emit('remove', $event)"
                @select="$emit('select', $event)"
              />
            </div>

            <!-- Smart placement: the best places for the lecture picked, numbered. -->
            <button
              v-for="place in suggestionsAt(row, day.value)"
              :key="`suggest-${place.rank}`"
              type="button"
              class="tl__suggest"
              :class="{ 'is-first': place.rank === 1, 'is-hot': place.rank === hotSuggestion }"
              :style="{
                insetInlineStart: `${(toMinutes(place.start) - axis.start) * ppx + 1}px`,
                width: `${Math.max(22, (toMinutes(place.end) - toMinutes(place.start)) * ppx - 2)}px`,
              }"
              :title="place.title"
              @click.stop="$emit('suggest', place)"
            >
              <b>{{ place.rank }}</b>
              <span v-if="!week" dir="ltr">{{ place.start }}–{{ place.end }}</span>
            </button>

            <!-- Where the lecture dragged would land, and what that would do. -->
            <div
              v-if="ghost && ghost.row === row.id && ghost.day === day.value"
              class="tl__ghost"
              :class="`is-${ghost.verdict}`"
              :style="{
                insetInlineStart: `${(ghost.start - axis.start) * ppx}px`,
                width: `${Math.max(26, ghost.minutes * ppx)}px`,
              }"
            >
              <template v-if="!week">
                <span dir="ltr"
                  >{{ toTime(ghost.start) }}–{{ toTime(ghost.start + ghost.minutes) }}</span
                >
                <span v-if="ghost.verdict !== 'ok'">{{ t(`${KEY}.drop.${ghost.verdict}`) }}</span>
              </template>
              <!-- A chip's width says nothing: the week says it above the landing. -->
              <span v-else class="tl__tip">
                <bdi dir="ltr"
                  >{{ toTime(ghost.start) }}–{{ toTime(ghost.start + ghost.minutes) }}</bdi
                >
                <template v-if="ghost.verdict !== 'ok'">
                  · {{ t(`${KEY}.drop.${ghost.verdict}`) }}</template
                >
              </span>
            </div>

            <!-- Building by hand: the time a click would put a lecture at. -->
            <div
              v-if="hover && hover.row === row.id && hover.day === day.value"
              class="tl__add"
              :style="{ insetInlineStart: `${(hover.start - axis.start) * ppx}px` }"
              aria-hidden="true"
            >
              <span><i class="bi bi-plus-lg"></i>{{ toTime(hover.start) }}</span>
            </div>

            <div
              v-if="day.value === today && nowMinute !== null"
              class="tl__now"
              :style="{ insetInlineStart: `${(nowMinute - axis.start) * ppx}px` }"
              aria-hidden="true"
            ></div>
          </div>
        </template>

        <p v-if="!rows.length" class="tl__none">{{ t(`${KEY}.noRows.${by}`) }}</p>

        <!-- Rooms nothing is in yet: hidden until asked for, for a lecture to be moved to. -->
        <div v-if="idleCount" class="tl__more">
          <button type="button" class="tl__more-btn" @click="showIdle = !showIdle">
            <i :class="showIdle ? 'bi bi-eye-slash' : 'bi bi-door-closed'" aria-hidden="true"></i>
            {{ showIdle ? t(`${KEY}.idleHide`) : t(`${KEY}.idleShow`, { count: idleCount }) }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * The week read room by room, or teacher by teacher: a row each, the days
 * across, and each day's hours along the row, every lecture where it runs.
 * A room holds one lecture at a time, so nothing in a room's row covers
 * anything else — unless two really meet, and then the row takes a second
 * line and is marked. Its free time shows at a glance; so does how full it
 * is over the days read.
 *
 * The whole week fits the board's width, a lecture as a chip that names its
 * course (and says the rest on hover); one day alone is drawn wider, with
 * the course, the group and the teacher or the room on each lecture.
 *
 * A lecture is dragged to another time, another day, and (room by room) to
 * another room; teacher by teacher it keeps its teacher. Where it would land
 * says what that would do before it is dropped.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  axisOf,
  breaksOf,
  closedOf as closedBands,
  hoursOf,
  snapStart,
  timelineRows,
} from '@/features/coordinator-schedule/lib/boardLayout'
import { sessionMinutes, sessionSpan } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { isUsableRoom } from '@/features/rooms/lib/roomDirectory'
import BoardBlock from '@/features/coordinator-schedule/ui/components/board/BoardBlock.vue'
import { revealInBoard } from '@/features/coordinator-schedule/lib/revealInBoard'
import { countKey } from '@/lib/countKey'
import { localName } from '@/lib/names'
import { toMinutes, toTime } from '@/lib/clock'

const KEY = 'pages.coordinatorWeeklySchedule.grid'

const props = defineProps({
  /** [{ value, label }] — the days read: the whole week, or one. */
  days: { type: Array, default: () => [] },
  /** 'room' or 'teacher'. */
  by: { type: String, default: 'room' },
  /** The whole week shown, so the rows stay the same from one day to the next. */
  sessions: { type: Array, default: () => [] },
  rooms: { type: Array, default: () => [] },
  slots: { type: Array, default: () => [] },
  dayWindows: { type: Object, default: () => ({}) },
  stepMinutes: { type: Number, default: 30 },
  compact: { type: Boolean, default: false },
  today: { type: String, default: '' },
  conflictIds: { type: Object, default: () => new Set() },
  labIds: { type: Object, default: () => new Set() },
  freshIds: { type: Object, default: () => new Set() },
  highlightIds: { type: Object, default: null },
  noteCounts: { type: Object, default: () => new Map() },
  problemTitles: { type: Object, default: () => new Map() },
  selectedId: { type: String, default: '' },
  currentId: { type: String, default: '' },
  /** Smart placement: the best places for the lecture picked, `{ day, start, end, roomId, teacherId, rank, title }`. */
  suggestions: { type: Array, default: () => [] },
  hotSuggestion: { type: Number, default: 0 },
  showTeacher: { type: Boolean, default: true },
  movable: { type: Boolean, default: false },
  building: { type: Boolean, default: false },
  /** (id, day, start) → verdict, the lecture keeping its room. */
  predict: { type: Function, default: () => 'ok' },
  /** (id, day, start, roomId) → verdict, the lecture moved to that room. */
  predictRoom: { type: Function, default: () => 'ok' },
  incoming: { type: Object, default: null },
  /** (day, start, roomId) → verdict for a meeting brought in from outside. */
  predictIncoming: { type: Function, default: () => 'ok' },
})

const emit = defineEmits(['select', 'move', 'place', 'add', 'remove', 'focus', 'suggest'])

/** The suggested places in one row's day: its room's, or (teacher by teacher) its teacher's. */
function suggestionsAt(row, day) {
  return props.suggestions.filter(
    (place) =>
      place.day === day &&
      (props.by === 'room' ? place.roomId === row.id : place.teacherId === row.id),
  )
}

const { t } = useI18n()
const scrollEl = ref(null)

/* ---- The scale: the days fill the board's width ------------------------------------ */

const week = computed(() => props.days.length > 1)
const boardWidth = ref(1100)
const axis = computed(() => axisOf(props.slots, props.sessions))
const axisMinutes = computed(() => Math.max(60, axis.value.end - axis.value.start))

const labelWidth = computed(() => {
  if (boardWidth.value < 640) return 118
  return week.value ? 172 : 196
})

/** A day's width: its share of the board, never less than its lectures can be read at. */
const dayWidth = computed(() => {
  const least = week.value ? (props.compact ? 150 : 176) : props.compact ? 420 : 540
  const share = Math.floor(
    (boardWidth.value - labelWidth.value - 2) / Math.max(1, props.days.length),
  )
  return Math.max(least, share)
})

/** Pixels a minute. */
const ppx = computed(() => dayWidth.value / axisMinutes.value)
const laneHeight = computed(() => {
  if (week.value) return props.compact ? 22 : 28
  return props.compact ? 42 : 56
})
/** The least a row is: room for its name, its seats and how full it is. */
const rowLeast = computed(() => {
  if (week.value) return props.compact ? 40 : 46
  return props.compact ? 50 : 64
})

/** The hours the ruler names: each one when there is room, every other one when not. */
const rulerHours = computed(() => {
  const every = ppx.value * 60 >= 38 ? 1 : 2
  return hoursOf(axis.value).filter(
    (hour, index) => hour.minute < axis.value.end && index % every === 0,
  )
})

const breaks = computed(() => breaksOf(props.slots))
/** Starts are counted from the grid's first step, so a snapped start is always one it knows. */
const origin = computed(() => {
  const first = toMinutes(props.slots[0]?.start)
  return Number.isFinite(first) ? first : axis.value.start
})

function closedOf(day) {
  return closedBands(props.dayWindows, day, axis.value)
}

function bandStyle(band) {
  return {
    insetInlineStart: `${(band.start - axis.value.start) * ppx.value}px`,
    width: `${Math.max(1, (band.end - band.start) * ppx.value)}px`,
  }
}

/* ---- The rows -------------------------------------------------------------------------- */

const roomById = computed(() => new Map(props.rooms.map((room) => [room.id, room])))
const showIdle = ref(false)

/** Rooms in service that nothing in the week is in: a place a lecture could go. */
const idleRooms = computed(() => {
  if (props.by !== 'room') return []
  const used = new Set(props.sessions.map((session) => `${session.room_id || ''}`))
  return props.rooms.filter((room) => isUsableRoom(room) && !used.has(`${room.id}`))
})
const idleCount = computed(() => idleRooms.value.length)

const rows = computed(() =>
  timelineRows(
    props.sessions,
    props.days.map((day) => day.value),
    props.by,
    {
      roomById: roomById.value,
      localName,
      idleRooms: showIdle.value ? idleRooms.value : [],
    },
  ),
)
const busyRows = computed(() => rows.value.filter((row) => !row.idle).length)
const sessionById = computed(() => new Map(props.sessions.map((item) => [item.id, item])))

/** The row a selected lecture is in, marked at its name. */
const pickedRow = computed(() => {
  const session = sessionById.value.get(props.selectedId)
  if (!session) return ''
  return `${props.by === 'room' ? session.room_id : session.instructor_id}`
})

function rowHeight(row) {
  return Math.max(rowLeast.value, row.lanes * laneHeight.value + 8)
}

function barsOf(row, day) {
  return (row.byDay.get(day) ?? []).map((session) => {
    const span = sessionSpan(session)
    return {
      session,
      start: span.start,
      end: span.end,
      lane: row.placed.get(session.id)?.lane ?? 0,
      // The lines of a row sit in its middle.
      top: (rowHeight(row) - row.lanes * laneHeight.value) / 2,
    }
  })
}

function barStyle(item) {
  return {
    insetInlineStart: `${(item.start - axis.value.start) * ppx.value + 1}px`,
    width: `${Math.max(14, (item.end - item.start) * ppx.value - 2)}px`,
    top: `${item.top + item.lane * laneHeight.value + 1}px`,
    height: `${laneHeight.value - 3}px`,
  }
}

const counts = computed(() => {
  const map = new Map()
  for (const session of props.sessions) map.set(session.day, (map.get(session.day) ?? 0) + 1)
  return map
})

function countOf(day) {
  return counts.value.get(day) ?? 0
}

/** The open minutes of the days read: the ruler, less its breaks and closed hours. */
const openMinutes = computed(() =>
  props.days.reduce((sum, day) => {
    const shut = [...breaks.value, ...closedOf(day.value)].reduce(
      (total, band) => total + Math.max(0, band.end - band.start),
      0,
    )
    return sum + Math.max(0, axisMinutes.value - shut)
  }, 0),
)

/** How full a room is over the days read, out of the time it is open. */
function usageOf(row) {
  if (!openMinutes.value) return 0
  return Math.min(100, Math.round((row.minutes / openMinutes.value) * 100))
}

/* ---- Dragging ----------------------------------------------------------------------- */

const dragId = ref('')
const grabMinutes = ref(0)
const ghost = ref(null)

const dragged = computed(() => (dragId.value ? sessionById.value.get(dragId.value) : null))
const dragging = computed(() => Boolean(dragId.value) || Boolean(props.incoming))
const dragMinutes = computed(() =>
  dragged.value
    ? sessionMinutes(dragged.value) || props.stepMinutes
    : Number(props.incoming?.minutes) || props.stepMinutes,
)

function isRtl(element) {
  return getComputedStyle(element).direction === 'rtl'
}

/** How far along an element the pointer is, in minutes, whichever way the page reads. */
function offsetMinutes(event) {
  const rect = event.currentTarget.getBoundingClientRect()
  const offset = isRtl(event.currentTarget) ? rect.right - event.clientX : event.clientX - rect.left
  return offset / ppx.value
}

function verdictFor(row, day, start) {
  const at = toTime(start)
  if (!dragId.value) {
    return props.predictIncoming(day, at, props.by === 'room' ? row.id : '') || 'blocked'
  }
  const session = dragged.value
  if (props.by === 'room') {
    return session?.room_id === row.id
      ? props.predict(dragId.value, day, at) || 'blocked'
      : props.predictRoom(dragId.value, day, at, row.id) || 'blocked'
  }
  // A lecture keeps its teacher: it moves along its own row only.
  if (session && `${session.instructor_id}` !== row.id) return 'blocked'
  return props.predict(dragId.value, day, at) || 'blocked'
}

let liftTimer = 0

function onDragStart(session, event) {
  if (!props.movable || session.is_locked) {
    event.preventDefault()
    return
  }
  grabMinutes.value = Math.max(0, offsetMinutes(event))
  event.dataTransfer.effectAllowed = 'move'
  // Firefox only starts a drag when some data is set.
  event.dataTransfer.setData('text/plain', `${session.id}`)
  // The board is marked as dragging a moment later. Right after this event
  // the browser looks again for the lecture under the pointer and gives the
  // drag up if it is not there — and a board marked as dragging lets the
  // pointer through its lectures, so marking it now ended every drag at once.
  clearTimeout(liftTimer)
  liftTimer = setTimeout(() => {
    dragId.value = session.id
    hover.value = null
  })
}

function onDragOver(row, day, event) {
  if (!dragging.value) return
  const start = snapStart(
    axis.value.start + offsetMinutes(event) - (dragId.value ? grabMinutes.value : 0),
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    dragMinutes.value,
  )
  const verdict = verdictFor(row, day, start)
  ghost.value = { row: row.id, day, start, minutes: dragMinutes.value, verdict }
  // Only a place the lecture can actually take accepts the drop.
  if (verdict === 'blocked' || verdict === 'self') return
  event.preventDefault()
  event.dataTransfer.dropEffect = dragId.value ? 'move' : 'copy'
}

function onDragLeave(row, day, event) {
  // Moving over the lectures inside the cell is not leaving it.
  if (event.relatedTarget && event.currentTarget.contains(event.relatedTarget)) return
  if (ghost.value?.row === row.id && ghost.value?.day === day) ghost.value = null
}

function onDrop(row, day) {
  const landing = ghost.value
  const id = dragId.value
  const incoming = props.incoming
  onDragEnd()
  if (!landing || landing.row !== row.id || landing.day !== day) return
  if (['blocked', 'self'].includes(landing.verdict)) return
  const at = { day, start: toTime(landing.start) }
  const roomId = props.by === 'room' ? row.id : null
  if (id) emit('move', { id, ...at, roomId })
  else if (incoming) emit('place', { ...at, roomId })
}

function onDragEnd() {
  clearTimeout(liftTimer)
  dragId.value = ''
  ghost.value = null
}

// A meeting dragged in that leaves the board without a drop leaves nothing marked.
watch(
  () => props.incoming,
  (meeting) => {
    if (!meeting && !dragId.value) ghost.value = null
  },
)

/* ---- Building by hand ---------------------------------------------------------------- */

const hover = ref(null)

function startAt(event) {
  return snapStart(
    axis.value.start + offsetMinutes(event),
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    props.stepMinutes,
  )
}

function onHover(row, day, event) {
  if (!props.building || dragging.value || event.target?.closest?.('.tl__bar')) {
    hover.value = null
    return
  }
  hover.value = { row: row.id, day, start: startAt(event) }
}

function onCellClick(row, day, event) {
  if (!props.building || event.target?.closest?.('.tl__bar')) return
  emit('add', {
    day,
    start: toTime(startAt(event)),
    roomId: props.by === 'room' ? row.id : '',
  })
}

/* ---- Now ------------------------------------------------------------------------------ */

const nowMinute = ref(null)
let clock = null

function tick() {
  const now = new Date()
  const minute = now.getHours() * 60 + now.getMinutes()
  nowMinute.value = minute >= axis.value.start && minute <= axis.value.end ? minute : null
}

/* ---- Measuring ------------------------------------------------------------------------- */

let observer = null

function measure() {
  if (scrollEl.value?.clientWidth) boardWidth.value = scrollEl.value.clientWidth
}

onMounted(() => {
  measure()
  tick()
  clock = setInterval(tick, 60000)
  if (typeof ResizeObserver !== 'undefined' && scrollEl.value) {
    observer = new ResizeObserver(() => measure())
    observer.observe(scrollEl.value)
  }
})

onBeforeUnmount(() => {
  clearInterval(clock)
  clearTimeout(liftTimer)
  observer?.disconnect()
})

/* ---- Bringing one lecture into view --------------------------------------------------- */

/** Shows a lecture in its row: the board, then the page, moved only as far as they must. */
async function reveal(id) {
  await nextTick()
  const target = scrollEl.value?.querySelector(`[data-sid="${CSS.escape(`${id}`)}"]`)
  revealInBoard(scrollEl.value, target, {
    top: scrollEl.value?.querySelector('.tl__head')?.offsetHeight ?? 0,
    start: labelWidth.value,
  })
}

defineExpose({ reveal })
</script>

<style scoped>
.tl {
  --head-h: 58px;
  --line: color-mix(in srgb, var(--ot-text) 9%, transparent);
  --line-soft: color-mix(in srgb, var(--ot-text) 5%, transparent);

  position: relative;
  min-width: 0;
}

.tl__scroll {
  max-height: min(78vh, 980px);
  overflow: auto;
  /* Sideways the board keeps its scroll to itself (no swipe back a page);
     downwards, a wheel at its end goes on to scroll the page. */
  overscroll-behavior-x: contain;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  scrollbar-width: thin;
}

.tl__grid {
  display: grid;
  grid-template-columns: var(--label-w) repeat(var(--days), var(--day-w));
  width: max-content;
  min-width: 100%;
}

/* ---- The corner and the heads ------------------------------------------------------------ */

.tl__corner,
.tl__head {
  position: sticky;
  top: 0;
  z-index: 5;
  height: var(--head-h);
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
}

.tl__corner {
  inset-inline-start: 0;
  z-index: 7;
  display: flex;
  align-items: center;
  gap: 6px;
  padding-inline: 12px;
  border-inline-end: 1px solid var(--ot-border);
  font-size: 0.76rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.tl__corner small {
  margin-inline-start: auto;
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.tl__head {
  display: grid;
  grid-template-rows: 1fr 20px;
  min-width: 0;
  border-inline-end: 1px solid var(--ot-border);
}

.tl__head.is-today {
  background: color-mix(in srgb, var(--ot-brand-500) 6%, var(--ot-surface));
}

.tl__day {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  padding: 0 10px;
  border: 0;
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.tl__day:hover .tl__day-name {
  color: var(--ot-brand-700, #4a32cf);
}

.tl__day:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.tl__day-name {
  font-size: 0.86rem;
  font-weight: 700;
  white-space: nowrap;
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.tl__day small {
  overflow: hidden;
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl__day > i {
  margin-inline-start: auto;
  font-size: 0.7rem;
  color: var(--ot-text-faint);
  opacity: 0;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.tl__day:hover > i,
.tl__day:focus-visible > i {
  opacity: 1;
}

.tl__today {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
  color: #fff;
  font-size: 0.58rem;
  font-style: normal;
  font-weight: 600;
}

.tl__ruler {
  position: relative;
  overflow: hidden;
  border-top: 1px solid var(--line-soft);
}

.tl__hour {
  position: absolute;
  top: 50%;
  transform: translate(-50%, -50%);
  font-size: 0.62rem;
  font-weight: 600;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

html[dir='rtl'] .tl__hour {
  transform: translate(50%, -50%);
}

.tl__hour.is-first,
html[dir='rtl'] .tl__hour.is-first {
  transform: translate(0, -50%);
  padding-inline-start: 4px;
}

/* ---- A row's name ---------------------------------------------------------------------- */

.tl__label {
  position: sticky;
  inset-inline-start: 0;
  z-index: 4;
  display: grid;
  align-content: center;
  gap: 2px;
  min-width: 0;
  overflow: hidden;
  padding: 4px 12px;
  padding-inline-end: 26px;
  border-bottom: 1px solid var(--line);
  border-inline-end: 1px solid var(--ot-border);
  background: var(--ot-surface);
}

.tl__label.is-idle {
  color: var(--ot-text-muted);
}

.tl__label.is-picked {
  background: color-mix(in srgb, var(--ot-brand-500) 8%, var(--ot-surface));
}

.tl__name {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 0.78rem;
  font-weight: 600;
  line-height: 1.25;
}

.tl__name bdi {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl__name i {
  flex: none;
  font-size: 0.68rem;
  color: var(--ot-text-faint);
}

.tl__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0 8px;
  font-size: 0.64rem;
  font-weight: 600;
  line-height: 1.3;
  color: var(--ot-text-faint);
}

.tl.is-week .tl__meta span + span {
  display: none;
}

.tl__use {
  display: block;
  height: 3px;
  margin-top: 1px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--ot-surface-3);
}

.tl__use span {
  display: block;
  height: 100%;
  border-radius: 2px;
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-violet));
}

.tl__clash {
  position: absolute;
  inset-inline-end: 8px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 0.78rem;
  color: #e11d48;
}

.tl__label.is-clash {
  box-shadow: inset 3px 0 0 #fb7185;
}

html[dir='rtl'] .tl__label.is-clash {
  box-shadow: inset -3px 0 0 #fb7185;
}

/* ---- A row's day -------------------------------------------------------------------------- */

.tl__cell {
  position: relative;
  min-width: 0;
  border-bottom: 1px solid var(--line);
  border-inline-end: 1px solid var(--ot-border);
  background-image: repeating-linear-gradient(
    to right,
    var(--line-soft) 0,
    var(--line-soft) 1px,
    transparent 1px,
    transparent var(--hour-w)
  );
}

html[dir='rtl'] .tl__cell {
  background-image: repeating-linear-gradient(
    to left,
    var(--line-soft) 0,
    var(--line-soft) 1px,
    transparent 1px,
    transparent var(--hour-w)
  );
}

.tl__cell.is-today {
  background-color: color-mix(in srgb, var(--ot-brand-500) 3%, transparent);
}

.tl__cell.is-over {
  background-color: color-mix(in srgb, var(--ot-brand-500) 6%, transparent);
}

.tl.is-building .tl__cell {
  cursor: copy;
}

.tl__break,
.tl__closed {
  position: absolute;
  inset-block: 0;
  pointer-events: none;
}

.tl__break {
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, var(--ot-text) 6%, transparent) 0 4px,
    transparent 4px 8px
  );
}

.tl__closed {
  background: repeating-linear-gradient(
    45deg,
    color-mix(in srgb, var(--ot-text) 8%, transparent) 0 3px,
    transparent 3px 8px
  );
}

.tl__bar {
  position: absolute;
  z-index: 1;
}

.tl.is-dragging .tl__bar {
  pointer-events: none;
}

/* ---- Landing, adding, now ------------------------------------------------------------------- */

.tl__ghost {
  position: absolute;
  inset-block: 2px;
  z-index: 3;
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 1px;
  min-width: 0;
  padding: 0 6px;
  overflow: hidden;
  border: 2px dashed #10b981;
  border-radius: 8px;
  background: color-mix(in srgb, #10b981 12%, transparent);
  color: #047857;
  font-size: 0.64rem;
  font-weight: 600;
  white-space: nowrap;
  pointer-events: none;
}

.tl__ghost.is-clash,
.tl__ghost.is-closed {
  border-color: #f59e0b;
  background: color-mix(in srgb, #f59e0b 14%, transparent);
  color: #92400e;
}

.tl__ghost.is-blocked,
.tl__ghost.is-self {
  border-color: #f43f5e;
  background: color-mix(in srgb, #f43f5e 10%, transparent);
  color: #be123c;
}

.tl.is-week .tl__ghost {
  overflow: visible;
}

.tl__tip {
  position: absolute;
  bottom: calc(100% + 5px);
  inset-inline-start: -2px;
  padding: 3px 8px;
  border: 1px solid currentColor;
  border-radius: 7px;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-md);
  font-size: 0.68rem;
  white-space: nowrap;
}

.tl__suggest {
  position: absolute;
  inset-block: 3px;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
  padding: 0 4px;
  overflow: hidden;
  border: 2px dashed color-mix(in srgb, var(--ot-brand-500) 70%, transparent);
  border-radius: 8px;
  background: color-mix(in srgb, var(--ot-brand-500) 12%, var(--ot-surface));
  font: inherit;
  font-size: 0.64rem;
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
  white-space: nowrap;
  cursor: pointer;
}

.tl__suggest b {
  display: grid;
  flex: none;
  place-items: center;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--ot-brand-500);
  color: #fff;
  font-size: 0.6rem;
}

.tl__suggest.is-first {
  border-style: solid;
}

.tl__suggest.is-hot,
.tl__suggest:hover,
.tl__suggest:focus-visible {
  outline: none;
  z-index: 5;
  border-style: solid;
  box-shadow: 0 8px 20px -10px rgba(74, 50, 207, 0.6);
}

.tl.is-dragging .tl__suggest {
  display: none;
}

.tl__add {
  position: absolute;
  inset-block: 0;
  z-index: 2;
  width: 0;
  border-inline-start: 2px dashed var(--ot-brand-500);
  pointer-events: none;
}

.tl__add span {
  position: absolute;
  top: 50%;
  inset-inline-start: 4px;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  transform: translateY(-50%);
  border-radius: 6px;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.64rem;
  font-weight: 600;
  white-space: nowrap;
}

.tl__now {
  position: absolute;
  inset-block: 0;
  z-index: 2;
  width: 0;
  border-inline-start: 2px solid #e11d48;
  pointer-events: none;
}

/* ---- The end of the list --------------------------------------------------------------------- */

.tl__none {
  grid-column: 1 / -1;
  margin: 0;
  padding: 36px 16px;
  font-size: 0.85rem;
  color: var(--ot-text-soft);
  text-align: center;
}

.tl__more {
  position: sticky;
  inset-inline-start: 0;
  grid-column: 1 / -1;
  justify-self: start;
  padding: 8px 12px;
}

.tl__more-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 0 12px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: 0.74rem;
  font-weight: 600;
  color: var(--ot-text-soft);
  cursor: pointer;
}

.tl__more-btn:hover {
  border-style: solid;
  color: var(--ot-text);
}

.tl__more-btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (max-width: 640px) {
  .tl__scroll {
    max-height: 74vh;
  }

  .tl__label {
    padding-inline: 8px 22px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tl__day-name,
  .tl__day > i {
    transition: none;
  }
}
</style>

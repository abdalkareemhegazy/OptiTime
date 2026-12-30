<template>
  <div
    class="bw"
    :class="{
      'is-dragging': dragging,
      'is-building': building,
      'is-compact': compact,
      'is-single': shownDays.length === 1,
      'is-empty': !sessions.length,
    }"
    :style="{
      '--ppm': ppm,
      '--body-h': `${bodyHeight}px`,
      '--days': shownDays.length,
    }"
  >
    <div ref="scrollEl" class="bw__scroll">
      <div class="bw__grid">
        <!-- The heads: each day, with what it holds; a day opens on its own and closes again. -->
        <div class="bw__corner" aria-hidden="true"><i class="bi bi-clock"></i></div>
        <button
          v-for="day in shownDays"
          :key="`head-${day.value}`"
          type="button"
          class="bw__head"
          :class="{ 'is-today': day.value === today, 'is-focus': focusDay === day.value }"
          :aria-pressed="focusDay === day.value ? 'true' : 'false'"
          :title="focusDay === day.value ? t(`${KEY}.showWeek`) : t(`${KEY}.showDay`)"
          @click="$emit('focus', focusDay === day.value ? '' : day.value)"
        >
          <span class="bw__day">
            {{ day.label }}
            <em v-if="day.value === today" class="bw__today">{{ t(`${KEY}.today`) }}</em>
          </span>
          <small v-if="sessions.length" class="bw__sum">
            {{
              t(countKey(`${KEY}.lectures`, totals(day.value).count, { zero: true }), {
                count: totals(day.value).count,
              })
            }}
            <template v-if="totals(day.value).hours">
              · {{ t(`${KEY}.hours`, { count: totals(day.value).hours }) }}
            </template>
          </small>
        </button>

        <!-- The ruler: an hour a line, half hours fainter. -->
        <div class="bw__axis" aria-hidden="true">
          <span
            v-for="hour in hours"
            :key="hour.minute"
            class="bw__hour"
            :style="{ top: `${(hour.minute - axis.start) * ppm}px` }"
            dir="ltr"
            >{{ hour.label }}</span
          >
        </div>

        <div
          v-for="day in shownDays"
          :key="`col-${day.value}`"
          class="bw__col"
          :class="{ 'is-today': day.value === today, 'is-over': ghost?.day === day.value }"
          :data-day="day.value"
          @dragover="onDragOver(day.value, $event)"
          @dragleave="onDragLeave(day.value, $event)"
          @drop.prevent="onDrop(day.value)"
          @mousemove="onHover(day.value, $event)"
          @mouseleave="hover = null"
          @click="onColumnClick(day.value, $event)"
        >
          <!-- What the day is not open for: its breaks, and any closed part of a shaped day. -->
          <div
            v-for="band in breaks"
            :key="`break-${band.start}`"
            class="bw__break"
            :style="bandStyle(band)"
          >
            <span>{{ t(`${KEY}.break`) }}</span>
          </div>
          <div
            v-for="band in closedOf(day.value)"
            :key="`closed-${band.start}`"
            class="bw__closed"
            :style="bandStyle(band)"
          ></div>

          <!-- How full each step is, behind the lectures. -->
          <template v-if="heatmap">
            <div
              v-for="cell in heatOf(day.value)"
              :key="`heat-${cell.start}`"
              class="bw__heat"
              :style="{ ...bandStyle(cell), '--heat': cell.count / busiest }"
            ></div>
          </template>

          <!-- While a lecture is dragged: what starting at each step would do. -->
          <template v-if="dragging">
            <div
              v-for="cell in verdictsOf(day.value)"
              :key="`v-${cell.start}`"
              class="bw__verdict"
              :class="`is-${cell.verdict}`"
              :style="bandStyle(cell)"
            ></div>
          </template>

          <div
            v-for="item in placedOf(day.value)"
            :key="item.session.id"
            class="bw__slot"
            :style="slotStyle(item)"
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
              :problem-title="problemTitles.get(item.session.id) || ''"
              :now="item.session.id === currentId"
              :removable="building"
              :selected="item.session.id === selectedId"
              :session="item.session"
              :show-room="showRoom"
              :show-teacher="showTeacher"
              @remove="$emit('remove', $event)"
              @select="$emit('select', $event)"
            />
          </div>

          <!-- More lectures at once than the day's width shows: listed where they run. -->
          <div
            v-for="stack in stacksOf(day.value)"
            :key="stack.key"
            class="bw__stack"
            :style="slotStyle(stack)"
            role="group"
            :aria-label="
              t(countKey(`${KEY}.together`, stack.ids.length), { count: stack.ids.length })
            "
          >
            <p class="bw__stack-head">
              <i class="bi bi-layers" aria-hidden="true"></i>
              {{ t(countKey(`${KEY}.together`, stack.ids.length), { count: stack.ids.length }) }}
            </p>
            <ul class="bw__stack-list">
              <li v-for="session in stackSessions(stack)" :key="session.id">
                <button
                  type="button"
                  class="bw__stack-item"
                  :class="{
                    'is-conflict': conflictIds.has(session.id),
                    'is-selected': session.id === selectedId,
                    'is-dimmed': Boolean(highlightIds) && !highlightIds.has(session.id),
                    'is-now': session.id === currentId,
                  }"
                  :style="{ '--h': hueOf(session) }"
                  :data-sid="session.id"
                  :draggable="movable && !session.is_locked ? 'true' : 'false'"
                  :title="stackTitle(session)"
                  @click.stop="$emit('select', session)"
                  @dragstart="onDragStart(session, $event, true)"
                  @dragend="onDragEnd"
                >
                  <span class="bw__stack-time" dir="ltr">{{ session.start }}</span>
                  <span
                    class="bw__stack-kind"
                    :class="`is-${kindOf(session)}`"
                    :title="t(`${KEY}.types.${kindOf(session)}`)"
                    aria-hidden="true"
                  ></span>
                  <bdi class="bw__stack-code">{{ session.course_code }}</bdi>
                  <span class="bw__stack-room" :dir="session.room_code ? 'ltr' : undefined">{{
                    session.room_code || session.room_name
                  }}</span>
                  <i
                    v-if="session.is_locked"
                    class="bi bi-lock-fill bw__stack-lock"
                    aria-hidden="true"
                  ></i>
                  <i
                    v-if="conflictIds.has(session.id)"
                    class="bi bi-exclamation-triangle-fill bw__stack-clash"
                    aria-hidden="true"
                  ></i>
                </button>
              </li>
            </ul>
          </div>

          <!-- The suggested place pointed at in the panel: its stretch of the
               day marked over the lectures, named, and never in a click's
               way; the others stay in the panel's list. -->
          <div
            v-if="hotPlace?.day === day.value"
            class="bw__spot"
            :style="{
              top: `${(toMinutes(hotPlace.start) - axis.start) * ppm}px`,
              height: `${Math.max(18, (toMinutes(hotPlace.end) - toMinutes(hotPlace.start)) * ppm)}px`,
            }"
            aria-hidden="true"
          >
            <span class="bw__spot-tag">
              <b>{{ hotPlace.rank }}</b>
              <span dir="ltr">{{ hotPlace.start }}–{{ hotPlace.end }}</span>
              <small>{{ hotPlace.roomName }}</small>
            </span>
          </div>

          <!-- Where the lecture dragged would land, and what that would do. -->
          <div
            v-if="ghost && ghost.day === day.value"
            class="bw__ghost"
            :class="`is-${ghost.verdict}`"
            :style="{
              top: `${(ghost.start - axis.start) * ppm}px`,
              height: `${Math.max(18, ghost.minutes * ppm)}px`,
            }"
          >
            <span dir="ltr"
              >{{ toTime(ghost.start) }}–{{ toTime(ghost.start + ghost.minutes) }}</span
            >
            <span v-if="ghost.verdict !== 'ok'">{{ t(`${KEY}.drop.${ghost.verdict}`) }}</span>
          </div>

          <!-- Building by hand: the time a click would put a lecture at. -->
          <div
            v-if="hover && hover.day === day.value"
            class="bw__add"
            :style="{ top: `${(hover.start - axis.start) * ppm}px` }"
            aria-hidden="true"
          >
            <i class="bi bi-plus-lg"></i>
            <span dir="ltr">{{ toTime(hover.start) }}</span>
          </div>

          <div
            v-if="day.value === today && nowMinute !== null && sessions.length"
            class="bw__now"
            :style="{ top: `${(nowMinute - axis.start) * ppm}px` }"
            aria-hidden="true"
          ></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * The week as it is lived: days across, the day's hours down a ruler, and
 * every lecture where it runs and as long as it runs. Lectures running at
 * the same time share their day's width; when there are more than it can
 * show, the rest are listed where they run — time, course and room — each
 * still picked or dragged from the list.
 *
 * A lecture is dragged anywhere on the day, on the grid's step: while it is
 * dragged every start in the week says what it would do (a clash, a time its
 * teacher closed, not open at all), and where it would land says so too.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  axisOf,
  breaksOf,
  closedOf as closedBands,
  heatOf as heatBands,
  hoursOf,
  layoutDay,
  snapStart,
} from '@/features/coordinator-schedule/lib/boardLayout'
import {
  courseHue,
  sessionMinutes,
  sessionSpan,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import BoardBlock from '@/features/coordinator-schedule/ui/components/board/BoardBlock.vue'
import { revealInBoard } from '@/features/coordinator-schedule/lib/revealInBoard'
import { countKey } from '@/lib/countKey'
import { toMinutes, toTime } from '@/lib/clock'

const KEY = 'pages.coordinatorWeeklySchedule.grid'

const props = defineProps({
  /** [{ value, label }] — the days shown. */
  days: { type: Array, default: () => [] },
  /** '' for the whole week, else the one day shown. */
  focusDay: { type: String, default: '' },
  sessions: { type: Array, default: () => [] },
  /** The grid's steps: where a lecture may start, and the breaks. */
  slots: { type: Array, default: () => [] },
  dayWindows: { type: Object, default: () => ({}) },
  stepMinutes: { type: Number, default: 30 },
  compact: { type: Boolean, default: false },
  heatmap: { type: Boolean, default: false },
  today: { type: String, default: '' },
  conflictIds: { type: Object, default: () => new Set() },
  labIds: { type: Object, default: () => new Set() },
  freshIds: { type: Object, default: () => new Set() },
  highlightIds: { type: Object, default: null },
  noteCounts: { type: Object, default: () => new Map() },
  problemTitles: { type: Object, default: () => new Map() },
  selectedId: { type: String, default: '' },
  /** The lecture running now, in a person's own week. */
  currentId: { type: String, default: '' },
  /** Smart placement: the best places for the lecture picked, `{ day, start, end, roomName, rank, title }`. */
  suggestions: { type: Array, default: () => [] },
  /** The rank of the place pointed at in the list beside the board. */
  hotSuggestion: { type: Number, default: 0 },
  showTeacher: { type: Boolean, default: true },
  showRoom: { type: Boolean, default: true },
  movable: { type: Boolean, default: false },
  building: { type: Boolean, default: false },
  /** (id, day, start) → 'ok' | 'clash' | 'closed' | 'blocked' | 'self' */
  predict: { type: Function, default: () => 'ok' },
  /** A meeting still to place, dragged in from outside: `{ key, minutes }`. */
  incoming: { type: Object, default: null },
  /** (day, start) → the verdict for the meeting coming in. */
  predictIncoming: { type: Function, default: () => 'ok' },
})

const emit = defineEmits(['select', 'move', 'place', 'add', 'remove', 'focus'])

/** The suggested place pointed at in the panel's list, if any. */
const hotPlace = computed(() =>
  props.hotSuggestion
    ? (props.suggestions.find((place) => place.rank === props.hotSuggestion) ?? null)
    : null,
)

const { t } = useI18n()
const scrollEl = ref(null)

/* ---- The ruler -------------------------------------------------------------------- */

const ppm = computed(() => (props.compact ? 0.95 : 1.5))
const axis = computed(() => axisOf(props.slots, props.sessions))
const hours = computed(() => hoursOf(axis.value))
const bodyHeight = computed(() => Math.round((axis.value.end - axis.value.start) * ppm.value))
const breaks = computed(() => breaksOf(props.slots))
/** Starts are counted from the grid's first step, so a snapped start is always one it knows. */
const origin = computed(() => {
  const first = toMinutes(props.slots[0]?.start)
  return Number.isFinite(first) ? first : axis.value.start
})

const shownDays = computed(() =>
  props.focusDay ? props.days.filter((day) => day.value === props.focusDay) : props.days,
)

function bandStyle(band) {
  return {
    top: `${(band.start - axis.value.start) * ppm.value}px`,
    height: `${Math.max(1, (band.end - band.start) * ppm.value)}px`,
  }
}

function closedOf(day) {
  return closedBands(props.dayWindows, day, axis.value)
}

/* ---- The lectures of each day ------------------------------------------------------ */

const byDay = computed(() => {
  const map = new Map()
  for (const day of props.days) map.set(day.value, [])
  for (const session of props.sessions) map.get(session.day)?.push(session)
  return map
})

const sessionById = computed(() => new Map(props.sessions.map((item) => [item.id, item])))

/** How many lanes a day's width can show, measured from the columns themselves. */
const columnWidth = ref(240)
const maxLanes = computed(() =>
  Math.max(1, Math.floor(columnWidth.value / (props.compact ? 86 : 116))),
)

const layouts = computed(() => {
  const out = new Map()
  for (const day of shownDays.value) {
    out.set(day.value, layoutDay(byDay.value.get(day.value) ?? [], maxLanes.value))
  }
  return out
})

function placedOf(day) {
  const layout = layouts.value.get(day)
  if (!layout) return []
  return (byDay.value.get(day) ?? [])
    .filter((session) => layout.placed.has(session.id))
    .map((session) => {
      const span = sessionSpan(session)
      return { session, start: span.start, end: span.end, ...layout.placed.get(session.id) }
    })
}

function stacksOf(day) {
  return layouts.value.get(day)?.stacks ?? []
}

function slotStyle(item) {
  const gap = 2
  return {
    top: `${(item.start - axis.value.start) * ppm.value + 1}px`,
    height: `${Math.max(16, (item.end - item.start) * ppm.value - gap)}px`,
    insetInlineStart: `calc(${(100 * item.lane) / item.lanes}% + 2px)`,
    width: `calc(${100 / item.lanes}% - 4px)`,
  }
}

const totalsByDay = computed(() => {
  const out = new Map()
  for (const day of props.days) {
    const list = byDay.value.get(day.value) ?? []
    const minutes = list.reduce((sum, session) => sum + sessionMinutes(session), 0)
    out.set(day.value, { count: list.length, hours: Math.round((minutes / 60) * 10) / 10 })
  }
  return out
})

function totals(day) {
  return totalsByDay.value.get(day) ?? { count: 0, hours: 0 }
}

/* ---- The stacks ------------------------------------------------------------------- */

function stackSessions(stack) {
  return stack.ids
    .map((id) => sessionById.value.get(id))
    .filter(Boolean)
    .sort((a, b) => sessionSpan(a).start - sessionSpan(b).start)
}

/** The part of the course a lecture is: its lectures, a lab group or a tutorial. */
function kindOf(session) {
  const value = `${session.section_component || ''}`
  if (['theory', 'lab', 'tutorial'].includes(value)) return value
  return session.is_lab ? 'lab' : 'theory'
}

function hueOf(session) {
  return courseHue(session.course_code || session.course_id || session.id)
}

/** A listed lecture said in full on hover: its course, time, group, room and teacher. */
function stackTitle(session) {
  return [
    session.course_name || session.course_code,
    `${session.start}–${session.end}`,
    session.section_name,
    props.showRoom ? session.room_name : '',
    props.showTeacher ? session.instructor_name : '',
    props.conflictIds.has(session.id)
      ? props.problemTitles.get(session.id) || t(`${KEY}.marks.clash`)
      : '',
  ]
    .filter(Boolean)
    .join(' · ')
}

/* ---- Heat ------------------------------------------------------------------------- */

const heatByDay = computed(() => {
  const out = new Map()
  if (!props.heatmap) return out
  for (const day of shownDays.value) {
    out.set(day.value, heatBands(byDay.value.get(day.value) ?? [], axis.value, props.stepMinutes))
  }
  return out
})

const busiest = computed(() =>
  Math.max(1, ...[...heatByDay.value.values()].flat().map((cell) => cell.count)),
)

function heatOf(day) {
  return heatByDay.value.get(day) ?? []
}

/* ---- Dragging ---------------------------------------------------------------------- */

const dragId = ref('')
/** Where in the lecture it was taken hold of, in minutes from its start. */
const grabMinutes = ref(0)
const ghost = ref(null)

const dragged = computed(() => (dragId.value ? sessionById.value.get(dragId.value) : null))
const dragging = computed(() => Boolean(dragId.value) || Boolean(props.incoming))
const dragMinutes = computed(() =>
  dragged.value
    ? sessionMinutes(dragged.value) || props.stepMinutes
    : Number(props.incoming?.minutes) || props.stepMinutes,
)

function verdictAt(day, start) {
  const at = toTime(start)
  const verdict = dragId.value
    ? props.predict(dragId.value, day, at)
    : props.predictIncoming(day, at)
  return verdict || 'blocked'
}

/** Every start of a day, with what it would do; only the ones that are not plain. */
function verdictsOf(day) {
  const out = []
  for (const slot of props.slots) {
    if (slot.blocked) continue
    const start = toMinutes(slot.start)
    const verdict = verdictAt(day, start)
    if (verdict === 'ok' || verdict === 'self') continue
    out.push({ start, end: toMinutes(slot.end), verdict })
  }
  return out
}

let liftTimer = 0

function onDragStart(session, event, fromList = false) {
  if (!props.movable || session.is_locked) {
    event.preventDefault()
    return
  }
  // The board is marked as dragging a moment later. Right after this event
  // the browser looks again for the lecture under the pointer and gives the
  // drag up if it is not there — and a board marked as dragging lets the
  // pointer through its lectures, so marking it now ended every drag at once.
  clearTimeout(liftTimer)
  liftTimer = setTimeout(() => {
    dragId.value = session.id
    hover.value = null
  })
  if (fromList) {
    grabMinutes.value = 0
  } else {
    const rect = event.currentTarget.getBoundingClientRect()
    grabMinutes.value = Math.max(0, (event.clientY - rect.top) / ppm.value)
  }
  event.dataTransfer.effectAllowed = 'move'
  // Firefox only starts a drag when some data is set.
  event.dataTransfer.setData('text/plain', `${session.id}`)
}

function startUnder(event) {
  const rect = event.currentTarget.getBoundingClientRect()
  const pointer = axis.value.start + (event.clientY - rect.top) / ppm.value
  return snapStart(
    pointer - (dragId.value ? grabMinutes.value : 0),
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    dragMinutes.value,
  )
}

function onDragOver(day, event) {
  if (!dragging.value) return
  const start = startUnder(event)
  const verdict = verdictAt(day, start)
  ghost.value = { day, start, minutes: dragMinutes.value, verdict }
  // Only a start the lecture can actually take accepts the drop.
  if (verdict === 'blocked' || verdict === 'self') return
  event.preventDefault()
  event.dataTransfer.dropEffect = dragId.value ? 'move' : 'copy'
}

function onDragLeave(day, event) {
  // Moving over the lectures inside the day is not leaving it.
  if (event.relatedTarget && event.currentTarget.contains(event.relatedTarget)) return
  if (ghost.value?.day === day) ghost.value = null
}

function onDrop(day) {
  const landing = ghost.value
  const id = dragId.value
  const incoming = props.incoming
  onDragEnd()
  if (!landing || landing.day !== day || ['blocked', 'self'].includes(landing.verdict)) return
  const at = { day, start: toTime(landing.start) }
  if (id) emit('move', { id, ...at })
  else if (incoming) emit('place', at)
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

function onHover(day, event) {
  if (!props.building || dragging.value) {
    hover.value = null
    return
  }
  if (event.target?.closest?.('.bw__slot, .bw__stack')) {
    hover.value = null
    return
  }
  const rect = event.currentTarget.getBoundingClientRect()
  const pointer = axis.value.start + (event.clientY - rect.top) / ppm.value
  const start = snapStart(
    pointer,
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    props.stepMinutes,
  )
  hover.value = { day, start }
}

function onColumnClick(day, event) {
  if (!props.building || event.target?.closest?.('.bw__slot, .bw__stack')) return
  const rect = event.currentTarget.getBoundingClientRect()
  const pointer = axis.value.start + (event.clientY - rect.top) / ppm.value
  const start = snapStart(
    pointer,
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    props.stepMinutes,
  )
  emit('add', { day, start: toTime(start) })
}

/* ---- Now ---------------------------------------------------------------------------- */

const nowMinute = ref(null)
let clock = null

function tick() {
  const now = new Date()
  const minute = now.getHours() * 60 + now.getMinutes()
  nowMinute.value = minute >= axis.value.start && minute <= axis.value.end ? minute : null
}

/* ---- Measuring ----------------------------------------------------------------------- */

let observer = null

function measure() {
  const column = scrollEl.value?.querySelector('.bw__col')
  if (column) columnWidth.value = column.clientWidth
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

watch(shownDays, () => nextTick(measure))
watch(
  () => props.compact,
  () => nextTick(measure),
)

/* ---- Bringing one lecture into view --------------------------------------------------- */

/**
 * Shows a lecture wherever it is, on its own or in a list: the calendar, then
 * the page, moved only as far as they must.
 */
async function reveal(id) {
  if (!sessionById.value.has(id)) return
  await nextTick()
  const target = scrollEl.value?.querySelector(`[data-sid="${CSS.escape(`${id}`)}"]`)
  revealInBoard(scrollEl.value, target, {
    top: scrollEl.value?.querySelector('.bw__head')?.offsetHeight ?? 0,
    start: scrollEl.value?.querySelector('.bw__axis')?.offsetWidth ?? 0,
  })
}

defineExpose({ reveal })
</script>

<style scoped>
.bw {
  --axis-w: 58px;
  --head-h: 54px;
  --line: color-mix(in srgb, var(--ot-text) 9%, transparent);
  --line-soft: color-mix(in srgb, var(--ot-text) 4%, transparent);

  position: relative;
  min-width: 0;
}

.bw__scroll {
  position: relative;
  max-height: min(78vh, calc(var(--body-h) + var(--head-h) + 6px));
  overflow: auto;
  /* Sideways the board keeps its scroll to itself (no swipe back a page);
     downwards, a wheel at its end goes on to scroll the page. */
  overscroll-behavior-x: contain;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.bw__grid {
  display: grid;
  grid-template-columns: var(--axis-w) repeat(var(--days), minmax(150px, 1fr));
  grid-template-rows: var(--head-h) var(--body-h);
  min-width: 100%;
}

.bw.is-single .bw__grid {
  grid-template-columns: var(--axis-w) minmax(0, 1fr);
}

/* Nothing on it yet: the days share the width, none pushed out of sight. */
.bw.is-empty .bw__grid {
  grid-template-columns: var(--axis-w) repeat(var(--days), minmax(0, 1fr));
}

/* ---- Heads --------------------------------------------------------------------------- */

.bw__corner,
.bw__head {
  position: sticky;
  top: 0;
  z-index: 6;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
}

.bw__corner {
  inset-inline-start: 0;
  z-index: 7;
  display: grid;
  place-items: center;
  color: var(--ot-text-faint);
  border-inline-end: 1px solid var(--ot-border);
}

.bw__head {
  display: grid;
  align-content: center;
  gap: 2px;
  min-width: 0;
  padding: 6px 10px;
  border-top: 0;
  border-inline-start: 0;
  border-inline-end: 1px solid var(--line);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.bw__head:hover {
  background: var(--ot-surface-2);
}

.bw__head:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.bw__head.is-today {
  background: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
}

.bw__head.is-focus {
  box-shadow: inset 0 -3px 0 var(--ot-brand-500);
}

.bw__day {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.9rem;
  font-weight: 700;
}

.bw__today {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
  color: #fff;
  font-size: 0.6rem;
  font-style: normal;
  font-weight: 600;
}

.bw__sum {
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ---- The ruler ------------------------------------------------------------------------ */

.bw__axis {
  position: sticky;
  inset-inline-start: 0;
  z-index: 5;
  height: var(--body-h);
  background: var(--ot-surface);
  border-inline-end: 1px solid var(--ot-border);
}

.bw__hour {
  position: absolute;
  inset-inline: 0;
  transform: translateY(-50%);
  padding-inline: 6px;
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-faint);
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.bw__hour:first-child {
  transform: none;
}

/* The day's last hour sits inside the ruler, so nothing hangs below the grid. */
.bw__hour:last-child {
  transform: translateY(-100%);
}

/* ---- A day ------------------------------------------------------------------------------ */

.bw__col {
  position: relative;
  height: var(--body-h);
  min-width: 0;
  border-inline-end: 1px solid var(--line);
  background-image:
    repeating-linear-gradient(
      to bottom,
      var(--line) 0,
      var(--line) 1px,
      transparent 1px,
      transparent calc(60px * var(--ppm))
    ),
    repeating-linear-gradient(
      to bottom,
      transparent 0,
      transparent calc(30px * var(--ppm)),
      var(--line-soft) calc(30px * var(--ppm)),
      var(--line-soft) calc(30px * var(--ppm) + 1px),
      transparent calc(30px * var(--ppm) + 1px),
      transparent calc(60px * var(--ppm))
    );
}

.bw__col.is-today {
  background-color: color-mix(in srgb, var(--ot-brand-500) 3%, transparent);
}

.bw.is-building .bw__col {
  cursor: copy;
}

.bw__break,
.bw__closed,
.bw__heat,
.bw__verdict {
  position: absolute;
  inset-inline: 0;
  pointer-events: none;
}

.bw__break {
  display: grid;
  place-items: center;
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, var(--ot-text) 5%, transparent) 0 6px,
    transparent 6px 12px
  );
  border-block: 1px dashed color-mix(in srgb, var(--ot-text) 14%, transparent);
}

.bw__break span {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: 0.62rem;
  font-weight: 600;
  color: var(--ot-text-faint);
}

.bw__closed {
  background: repeating-linear-gradient(
    45deg,
    color-mix(in srgb, var(--ot-text) 7%, transparent) 0 4px,
    transparent 4px 10px
  );
}

.bw__heat {
  background: color-mix(in srgb, #f97316 calc(var(--heat) * 28%), transparent);
}

.bw__verdict.is-clash,
.bw__verdict.is-closed {
  background: color-mix(in srgb, #f59e0b 13%, transparent);
}

.bw__verdict.is-closed {
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, #f59e0b 22%, transparent) 0 5px,
    transparent 5px 10px
  );
}

.bw__verdict.is-blocked {
  background: color-mix(in srgb, var(--ot-text) 6%, transparent);
}

.bw__slot {
  position: absolute;
  z-index: 1;
}

.bw.is-dragging .bw__slot {
  pointer-events: none;
}

/* ---- Stacks: more at once than the width shows, listed --------------------------------- */

.bw__stack {
  position: absolute;
  z-index: 1;
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-height: 0;
  padding: 5px;
  overflow: hidden;
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 30%, var(--ot-border));
  border-radius: 9px;
  background: color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface));
}

.bw__stack-head {
  display: flex;
  flex: none;
  align-items: center;
  gap: 5px;
  margin: 0;
  padding-inline: 3px;
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
}

.bw__stack-list {
  display: grid;
  flex: 1 1 auto;
  align-content: start;
  gap: 3px;
  min-height: 0;
  margin: 0;
  padding: 0;
  overflow: auto;
  list-style: none;
  scrollbar-width: thin;
}

.bw__stack-item {
  display: flex;
  align-items: center;
  gap: 6px;
  width: 100%;
  min-height: 22px;
  padding: 2px 6px;
  border: 1px solid hsl(var(--h) 60% 86%);
  border-inline-start: 3px solid hsl(var(--h) 70% 52%);
  border-radius: 6px;
  background: hsl(var(--h) 90% 97%);
  font: inherit;
  font-size: 0.66rem;
  color: hsl(var(--h) 55% 22%);
  text-align: start;
  cursor: pointer;
  transition:
    box-shadow var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.bw__stack-item:hover {
  box-shadow: 0 4px 10px -6px hsl(var(--h) 60% 30% / 0.5);
}

.bw__stack-item:focus-visible {
  outline: none;
  box-shadow: 0 0 0 2px hsl(var(--h) 80% 58% / 0.5);
}

.bw__stack-item[draggable='true'] {
  cursor: grab;
}

.bw__stack-item.is-conflict {
  border-color: #fb7185;
  background: #fff1f2;
}

.bw__stack-item.is-selected {
  box-shadow: 0 0 0 2px hsl(var(--h) 72% 52% / 0.55);
}

.bw__stack-item.is-now {
  border-color: #e11d48;
}

.bw__stack-item.is-dimmed {
  opacity: 0.3;
}

.bw__stack-kind {
  flex: none;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-brand-500);
}

.bw__stack-kind.is-lab {
  background: #14b8a6;
}

.bw__stack-kind.is-tutorial {
  background: #f59e0b;
}

.bw__stack-time {
  flex: none;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  opacity: 0.8;
}

.bw__stack-code {
  flex: none;
  font-weight: 700;
}

.bw__stack-room {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
  opacity: 0.85;
}

.bw__stack-lock {
  flex: none;
  color: #6d28d9;
}

.bw__stack-clash {
  flex: none;
  color: #e11d48;
}

.bw.is-dragging .bw__stack {
  pointer-events: none;
}

/* ---- Landing, adding, now ------------------------------------------------------------------- */

/* Over the lectures, under the hours and the days' heads that scroll past it. */
.bw__spot {
  position: absolute;
  inset-inline: 2px;
  z-index: 3;
  border: 2px solid color-mix(in srgb, var(--ot-brand-500) 80%, transparent);
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-brand-500) 9%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 16%, transparent);
  pointer-events: none;
  animation: ot-fade 160ms var(--ot-ease-out) both;
}

.bw__spot-tag {
  position: absolute;
  top: -2px;
  inset-inline-start: -2px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: calc(100% + 4px);
  padding: 3px 8px 3px 4px;
  overflow: hidden;
  border-start-start-radius: 10px;
  border-end-end-radius: 10px;
  background: var(--ot-brand-500);
  color: #fff;
  font-size: 0.66rem;
  font-weight: 600;
  white-space: nowrap;
}

html[dir='rtl'] .bw__spot-tag {
  padding: 3px 4px 3px 8px;
}

.bw__spot-tag b {
  display: grid;
  place-items: center;
  min-width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #fff;
  color: var(--ot-brand-600, #5b3df5);
  font-size: 0.62rem;
}

.bw__spot-tag small {
  min-width: 0;
  overflow: hidden;
  font-weight: 600;
  opacity: 0.9;
  text-overflow: ellipsis;
}

.bw.is-dragging .bw__spot {
  display: none;
}

.bw__ghost {
  position: absolute;
  inset-inline: 3px;
  z-index: 4;
  display: flex;
  flex-wrap: wrap;
  align-content: flex-start;
  gap: 2px 8px;
  padding: 5px 8px;
  border: 2px dashed #10b981;
  border-radius: 9px;
  background: color-mix(in srgb, #10b981 12%, transparent);
  color: #047857;
  font-size: 0.7rem;
  font-weight: 600;
  pointer-events: none;
}

.bw__ghost.is-clash,
.bw__ghost.is-closed {
  border-color: #f59e0b;
  background: color-mix(in srgb, #f59e0b 14%, transparent);
  color: #92400e;
}

.bw__ghost.is-blocked,
.bw__ghost.is-self {
  border-color: #f43f5e;
  background: color-mix(in srgb, #f43f5e 10%, transparent);
  color: #be123c;
}

.bw__add {
  position: absolute;
  inset-inline: 3px;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 6px;
  height: 0;
  border-top: 2px dashed var(--ot-brand-500);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.68rem;
  font-weight: 600;
  pointer-events: none;
}

.bw__add i,
.bw__add span {
  transform: translateY(-100%);
  padding: 1px 6px;
  border-radius: 6px;
  background: var(--ot-surface);
}

.bw__now {
  position: absolute;
  inset-inline: 0;
  z-index: 4;
  height: 0;
  border-top: 2px solid #e11d48;
  pointer-events: none;
}

.bw__now::before {
  content: '';
  position: absolute;
  inset-inline-start: -4px;
  top: -5px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #e11d48;
}

@media (max-width: 640px) {
  .bw {
    --axis-w: 48px;
  }

  .bw__scroll {
    max-height: 74vh;
  }
}
</style>

<template>
  <div
    class="bd"
    :class="{
      'is-dragging': dragging,
      'is-building': building,
      'is-compact': compact,
      'is-empty': empty,
    }"
    :style="{
      '--label-w': `${labelWidth}px`,
      '--track-w': `${trackWidth}px`,
    }"
  >
    <div ref="scrollEl" class="bd__scroll">
      <div class="bd__grid">
        <!-- The corner, split the way a printed timetable's is: the hours run
             along the top, the days down the side. -->
        <div class="bd__corner">
          <span class="bd__corner-time">{{ t(`${KEY}.cornerTime`) }}</span>
          <span class="bd__corner-day">{{ t(`${KEY}.daysCorner`) }}</span>
        </div>
        <!-- A head cell for each hour of the day, from it to the next. -->
        <div class="bd__ruler" aria-hidden="true">
          <span
            v-for="cell in hourCells"
            :key="cell.start"
            class="bd__hcell"
            :style="{ insetInlineStart: `${cell.x}px`, width: `${cell.w}px` }"
          >
            <b dir="ltr">{{ cell.from }}</b>
            <small v-if="cell.w >= 54" dir="ltr">{{ cell.to }}</small>
          </span>
        </div>

        <template v-for="(day, row) in shownDays" :key="day.value">
          <!-- A day's name, what it holds, and how busy it is. -->
          <button
            type="button"
            class="bd__label"
            :class="{
              'is-today': day.value === today,
              'is-focus': focusDay === day.value,
              'is-alt': row % 2 === 1,
            }"
            :style="{ height: `${rowHeight(day.value)}px` }"
            :title="focusDay === day.value ? t(`${KEY}.showWeek`) : t(`${KEY}.showDay`)"
            @click="$emit('focus', focusDay === day.value ? '' : day.value)"
          >
            <span class="bd__label-in">
              <span class="bd__day">
                {{ day.label }}
                <em v-if="day.value === today" class="bd__today">{{ t(`${KEY}.today`) }}</em>
              </span>
              <small v-if="!empty" class="bd__sum">
                {{
                  t(countKey(`${KEY}.lectures`, totals(day.value).count, { zero: true }), {
                    count: totals(day.value).count,
                  })
                }}
                <template v-if="totals(day.value).hours">
                  · {{ t(`${KEY}.hours`, { count: totals(day.value).hours }) }}
                </template>
              </small>
              <span v-if="!empty" class="bd__load" aria-hidden="true"
                ><span :style="{ width: `${Math.round(loadOf(day.value) * 100)}%` }"></span
              ></span>
            </span>
          </button>

          <div
            class="bd__track"
            :class="{
              'is-today': day.value === today,
              'is-over': ghost?.day === day.value,
              'is-alt': row % 2 === 1,
            }"
            :style="{ height: `${rowHeight(day.value)}px` }"
            :data-day="day.value"
            @dragover="onDragOver(day.value, $event)"
            @dragleave="onDragLeave(day.value, $event)"
            @drop.prevent="onDrop(day.value)"
            @mousemove="onHover(day.value, $event)"
            @mouseleave="hover = null"
            @click="onTrackClick(day.value, $event)"
          >
            <span
              v-for="cell in hourCells"
              :key="`cell-${cell.start}`"
              class="bd__cell"
              :style="{ insetInlineStart: `${cell.x}px`, width: `${cell.w}px` }"
              aria-hidden="true"
            ></span>
            <div
              v-for="band in breaks"
              :key="`break-${band.start}`"
              class="bd__break"
              :style="bandStyle(band)"
            >
              <span v-if="band.end - band.start >= 45">{{ t(`${KEY}.break`) }}</span>
            </div>
            <div
              v-for="band in closedOf(day.value)"
              :key="`closed-${band.start}`"
              class="bd__closed"
              :style="bandStyle(band)"
            ></div>

            <!-- While a lecture is dragged: what starting at each step would do. -->
            <template v-if="dragging">
              <div
                v-for="cell in verdictsOf(day.value)"
                :key="`v-${cell.start}`"
                class="bd__verdict"
                :class="`is-${cell.verdict}`"
                :style="bandStyle(cell)"
              ></div>
            </template>

            <div
              v-for="item in barsOf(day.value)"
              :key="item.session.id"
              class="bd__bar"
              :style="barStyle(day.value, item)"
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
                :removable="building"
                :selected="item.session.id === selectedId"
                :session="item.session"
                shape="wide"
                :show-teacher="showTeacher"
                @remove="$emit('remove', $event)"
                @select="$emit('select', $event)"
              />
            </div>

            <!-- The suggested place pointed at in the panel: its stretch of the
                 day marked over the lectures, named, and never in a click's
                 way. A day's row holds many lectures at once, so the others
                 stay in the panel's list rather than over the day. -->
            <div
              v-if="hotPlace?.day === day.value"
              class="bd__spot"
              :style="{
                insetInlineStart: `${(toMinutes(hotPlace.start) - axis.start) * ppx}px`,
                width: `${Math.max(26, (toMinutes(hotPlace.end) - toMinutes(hotPlace.start)) * ppx)}px`,
              }"
              aria-hidden="true"
            >
              <span class="bd__spot-tag">
                <b>{{ hotPlace.rank }}</b>
                <span dir="ltr">{{ hotPlace.start }}–{{ hotPlace.end }}</span>
                <small>{{ hotPlace.roomName }}</small>
              </span>
            </div>

            <!-- Where the lecture dragged would land, and what that would do. -->
            <div
              v-if="ghost && ghost.day === day.value"
              class="bd__ghost"
              :class="`is-${ghost.verdict}`"
              :style="{
                insetInlineStart: `${(ghost.start - axis.start) * ppx}px`,
                width: `${Math.max(30, ghost.minutes * ppx)}px`,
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
              class="bd__add"
              :style="{ insetInlineStart: `${(hover.start - axis.start) * ppx}px` }"
              aria-hidden="true"
            >
              <span><i class="bi bi-plus-lg"></i>{{ toTime(hover.start) }}</span>
            </div>

            <div
              v-if="day.value === today && nowMinute !== null && !empty"
              class="bd__now"
              :style="{ insetInlineStart: `${(nowMinute - axis.start) * ppx}px` }"
              aria-hidden="true"
            ></div>

            <button
              v-if="hiddenOf(day.value) || expanded.has(day.value)"
              type="button"
              class="bd__more"
              @click.stop="toggleDay(day.value)"
            >
              <i
                :class="expanded.has(day.value) ? 'bi bi-chevron-up' : 'bi bi-chevron-down'"
                aria-hidden="true"
              ></i>
              {{
                expanded.has(day.value)
                  ? t(`${KEY}.showFewer`)
                  : t(countKey(`${KEY}.moreThatDay`, hiddenOf(day.value)), {
                      count: hiddenOf(day.value),
                    })
              }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * The week the way a timetable is printed: a row for each day, the day's
 * hours across, and every lecture where it runs and as long as it runs, with
 * its course, time, group, room and teacher. Lectures running together
 * share their day in lanes, so a busy morning grows taller instead of
 * hiding anything.
 *
 * A lecture is dragged to another time or day on the grid's step; while it
 * is dragged every start says what it would do, and where it would land says
 * so too. The best places for a lecture picked are drawn on the week,
 * numbered, ready to be clicked.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  axisOf,
  breaksOf,
  closedOf as closedBands,
  snapStart,
} from '@/features/coordinator-schedule/lib/boardLayout'
import {
  laneLayout,
  sessionMinutes,
  sessionSpan,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import BoardBlock from '@/features/coordinator-schedule/ui/components/board/BoardBlock.vue'
import { revealInBoard } from '@/features/coordinator-schedule/lib/revealInBoard'
import { countKey } from '@/lib/countKey'
import { toMinutes, toTime } from '@/lib/clock'

const KEY = 'pages.coordinatorWeeklySchedule.grid'

const props = defineProps({
  /** [{ value, label }] — the study days. */
  days: { type: Array, default: () => [] },
  /** '' for the whole week, else the one day shown. */
  focusDay: { type: String, default: '' },
  sessions: { type: Array, default: () => [] },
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
  showTeacher: { type: Boolean, default: true },
  movable: { type: Boolean, default: false },
  building: { type: Boolean, default: false },
  /** (id, day, start) → 'ok' | 'clash' | 'closed' | 'blocked' | 'self' */
  predict: { type: Function, default: () => 'ok' },
  incoming: { type: Object, default: null },
  predictIncoming: { type: Function, default: () => 'ok' },
  suggestions: { type: Array, default: () => [] },
  hotSuggestion: { type: Number, default: 0 },
})

const emit = defineEmits(['select', 'move', 'place', 'add', 'remove', 'focus'])

const { t } = useI18n()
const scrollEl = ref(null)

/* ---- The scale: the day fills the board's width ------------------------------------- */

const boardWidth = ref(1000)
/** A week with nothing on it yet: drawn to the board's width, every hour named. */
const empty = computed(() => props.sessions.length === 0)
const axis = computed(() => axisOf(props.slots, props.sessions))
const axisMinutes = computed(() => Math.max(60, axis.value.end - axis.value.start))
const labelWidth = computed(() => (boardWidth.value < 640 ? 92 : 128))
const trackWidth = computed(() =>
  empty.value
    ? Math.max(240, boardWidth.value - labelWidth.value - 2)
    : Math.max(props.compact ? 460 : 620, boardWidth.value - labelWidth.value - 2),
)
const ppx = computed(() => trackWidth.value / axisMinutes.value)
// Tall enough for a lecture's course and kind, its name, and when, where and
// who on one line; compact keeps the course and that line.
const laneHeight = computed(() => (props.compact ? 46 : 74))
/** Lanes a day shows until it is opened whole: a crowded day is not drawn six hundred deep. */
const LANE_CAP = 12
/** Room under a crowded day's last lane for the button that opens it. */
const MORE_H = 34
const expanded = ref(new Set())

function toggleDay(day) {
  const next = new Set(expanded.value)
  if (next.has(day)) next.delete(day)
  else next.add(day)
  expanded.value = next
}

/**
 * The hours as the table's columns: each from its hour to the next, the
 * first and the last cut to the day, at whole pixels so that every border
 * is drawn as crisply as the next.
 */
const hourCells = computed(() => {
  const cells = []
  const { start: dayStart, end: dayEnd } = axis.value
  for (let from = Math.floor(dayStart / 60) * 60; from < dayEnd; from += 60) {
    const start = Math.max(from, dayStart)
    const end = Math.min(from + 60, dayEnd)
    if (end <= start) continue
    const x = Math.round((start - dayStart) * ppx.value)
    const w = Math.max(1, Math.round((end - dayStart) * ppx.value) - x)
    cells.push({ start, end, x, w, from: toTime(start), to: toTime(end) })
  }
  return cells
})

const breaks = computed(() => breaksOf(props.slots))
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

const shownDays = computed(() =>
  props.focusDay ? props.days.filter((day) => day.value === props.focusDay) : props.days,
)

/* ---- The lectures of each day, in lanes --------------------------------------------- */

const byDay = computed(() => {
  const map = new Map()
  for (const day of props.days) map.set(day.value, [])
  for (const session of props.sessions) map.get(session.day)?.push(session)
  return map
})

const lanesByDay = computed(() => {
  const out = new Map()
  for (const [day, list] of byDay.value) {
    const layout = laneLayout(list)
    const lanes = Math.max(1, ...[...layout.values()].map((entry) => entry.lanes))
    out.set(day, { layout, lanes })
  }
  return out
})

/** The lanes a day draws: all of them once opened, else no more than the cap. */
function shownLanes(day) {
  const lanes = lanesByDay.value.get(day)?.lanes ?? 1
  return expanded.value.has(day) ? lanes : Math.min(lanes, LANE_CAP)
}

/** Lectures a crowded day keeps folded away until it is opened. */
function hiddenOf(day) {
  if (expanded.value.has(day)) return 0
  const layout = lanesByDay.value.get(day)?.layout ?? new Map()
  let hidden = 0
  for (const entry of layout.values()) if (entry.lane >= LANE_CAP) hidden += 1
  return hidden
}

function rowHeight(day) {
  if (empty.value) return props.compact ? 56 : 80
  const lanes = shownLanes(day)
  const more = hiddenOf(day) || expanded.value.has(day) ? MORE_H : 0
  return Math.max(props.compact ? 56 : 92, lanes * laneHeight.value + 12 + more)
}

function barsOf(day) {
  const layout = lanesByDay.value.get(day)?.layout ?? new Map()
  const lanes = shownLanes(day)
  const bars = []
  for (const session of byDay.value.get(day) ?? []) {
    const lane = layout.get(session.id)?.lane ?? 0
    if (lane >= lanes) continue
    const span = sessionSpan(session)
    bars.push({ session, start: span.start, end: span.end, lane })
  }
  return bars
}

function barStyle(day, item) {
  const lanes = shownLanes(day)
  const more = hiddenOf(day) || expanded.value.has(day) ? MORE_H : 0
  const top = Math.max(6, (rowHeight(day) - more - lanes * laneHeight.value) / 2)
  return {
    insetInlineStart: `${(item.start - axis.value.start) * ppx.value + 1}px`,
    width: `${Math.max(18, (item.end - item.start) * ppx.value - 2)}px`,
    top: `${top + item.lane * laneHeight.value + 1}px`,
    height: `${laneHeight.value - 4}px`,
  }
}

const totalsByDay = computed(() => {
  const out = new Map()
  for (const [day, list] of byDay.value) {
    const minutes = list.reduce((sum, session) => sum + sessionMinutes(session), 0)
    out.set(day, { count: list.length, hours: Math.round((minutes / 60) * 10) / 10, minutes })
  }
  return out
})

function totals(day) {
  return totalsByDay.value.get(day) ?? { count: 0, hours: 0, minutes: 0 }
}

/** How full a day is beside the busiest day of the week. */
function loadOf(day) {
  const busiest = Math.max(1, ...[...totalsByDay.value.values()].map((entry) => entry.minutes))
  return totals(day).minutes / busiest
}

/** The suggested place pointed at in the panel's list, if any. */
const hotPlace = computed(() =>
  props.hotSuggestion
    ? (props.suggestions.find((place) => place.rank === props.hotSuggestion) ?? null)
    : null,
)

/* ---- Dragging ------------------------------------------------------------------------- */

const dragId = ref('')
const grabMinutes = ref(0)
const ghost = ref(null)
const sessionById = computed(() => new Map(props.sessions.map((item) => [item.id, item])))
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

function offsetMinutes(event) {
  const rect = event.currentTarget.getBoundingClientRect()
  const offset = isRtl(event.currentTarget) ? rect.right - event.clientX : event.clientX - rect.left
  return offset / ppx.value
}

function verdictAt(day, start) {
  const at = toTime(start)
  return (
    (dragId.value ? props.predict(dragId.value, day, at) : props.predictIncoming(day, at)) ||
    'blocked'
  )
}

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

function onDragStart(session, event) {
  if (!props.movable || session.is_locked) {
    event.preventDefault()
    return
  }
  grabMinutes.value = Math.max(0, offsetMinutes(event))
  event.dataTransfer.effectAllowed = 'move'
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

function onDragOver(day, event) {
  if (!dragging.value) return
  const start = snapStart(
    axis.value.start + offsetMinutes(event) - (dragId.value ? grabMinutes.value : 0),
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    dragMinutes.value,
  )
  const verdict = verdictAt(day, start)
  ghost.value = { day, start, minutes: dragMinutes.value, verdict }
  if (verdict === 'blocked' || verdict === 'self') return
  event.preventDefault()
  event.dataTransfer.dropEffect = dragId.value ? 'move' : 'copy'
}

function onDragLeave(day, event) {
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

watch(
  () => props.incoming,
  (meeting) => {
    if (!meeting && !dragId.value) ghost.value = null
  },
)

/* ---- Building by hand ------------------------------------------------------------------ */

const hover = ref(null)

function startAt(event) {
  return snapStart(
    axis.value.start + offsetMinutes(event),
    { start: origin.value, end: axis.value.end },
    props.stepMinutes,
    props.stepMinutes,
  )
}

function onHover(day, event) {
  if (!props.building || dragging.value || event.target?.closest?.('.bd__bar')) {
    hover.value = null
    return
  }
  hover.value = { day, start: startAt(event) }
}

function onTrackClick(day, event) {
  if (!props.building || event.target?.closest?.('.bd__bar')) return
  emit('add', { day, start: toTime(startAt(event)) })
}

/* ---- Now ------------------------------------------------------------------------------- */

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

/** Shows a lecture: the board, then the page, moved only as far as they must. */
async function reveal(id) {
  await nextTick()
  const target = scrollEl.value?.querySelector(`[data-sid="${CSS.escape(`${id}`)}"]`)
  revealInBoard(scrollEl.value, target, {
    top: scrollEl.value?.querySelector('.bd__ruler')?.offsetHeight ?? 0,
    start: labelWidth.value,
  })
}

defineExpose({ reveal })
</script>

<style scoped>
.bd {
  --ruler-h: 48px;
  --line: color-mix(in srgb, var(--ot-text) 10%, transparent);
  --line-soft: color-mix(in srgb, var(--ot-text) 6%, transparent);
  --head-bg: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
  --side-bg: color-mix(in srgb, var(--ot-brand-500) 3%, var(--ot-surface));
  --alt-bg: color-mix(in srgb, var(--ot-text) 2.2%, transparent);

  position: relative;
  min-width: 0;
}

.bd__scroll {
  max-height: min(76vh, 1100px);
  overflow: auto;
  /* Sideways the board keeps its scroll to itself (no swipe back a page);
     downwards, a wheel at its end goes on to scroll the page. */
  overscroll-behavior-x: contain;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  scrollbar-width: thin;
}

.bd__grid {
  display: grid;
  grid-template-columns: var(--label-w) var(--track-w);
  width: max-content;
  min-width: 100%;
}

/* ---- Corner and ruler ------------------------------------------------------------------ */

.bd__corner,
.bd__ruler {
  position: sticky;
  top: 0;
  z-index: 6;
  height: var(--ruler-h);
  background: var(--head-bg);
  border-bottom: 1px solid color-mix(in srgb, var(--ot-brand-500) 22%, var(--ot-border));
}

/* Split corner to corner: the hours' word towards the hours, the days' towards the days. */
.bd__corner {
  inset-inline-start: 0;
  z-index: 7;
  border-inline-end: 1px solid color-mix(in srgb, var(--ot-brand-500) 22%, var(--ot-border));
  background:
    linear-gradient(
      to bottom left,
      transparent calc(50% - 0.6px),
      color-mix(in srgb, var(--ot-brand-500) 28%, var(--ot-border)) 50%,
      transparent calc(50% + 0.6px)
    ),
    var(--head-bg);
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
}

html[dir='rtl'] .bd__corner {
  background:
    linear-gradient(
      to bottom right,
      transparent calc(50% - 0.6px),
      color-mix(in srgb, var(--ot-brand-500) 28%, var(--ot-border)) 50%,
      transparent calc(50% + 0.6px)
    ),
    var(--head-bg);
}

.bd__corner-time,
.bd__corner-day {
  position: absolute;
  line-height: 1;
}

.bd__corner-time {
  top: 9px;
  inset-inline-end: 10px;
}

.bd__corner-day {
  bottom: 9px;
  inset-inline-start: 12px;
}

.bd__ruler {
  position: sticky;
}

/* An hour's head: from it, and to the next. */
.bd__hcell {
  position: absolute;
  inset-block: 0;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 1px;
  min-width: 0;
  overflow: hidden;
  border-inline-end: 1px solid color-mix(in srgb, var(--ot-brand-500) 16%, var(--ot-border));
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.bd__hcell b {
  font-size: 0.74rem;
  font-weight: 700;
  color: var(--ot-text);
}

.bd__hcell small {
  font-size: 0.6rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.bd__hcell small::before {
  content: '→ ';
  opacity: 0.6;
}

html[dir='rtl'] .bd__hcell small::before {
  content: '← ';
}

/* ---- A day's name ------------------------------------------------------------------------ */

.bd__label {
  position: sticky;
  inset-inline-start: 0;
  z-index: 4;
  /* A button centres what it holds; the day's name belongs at the top. */
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  align-items: stretch;
  min-width: 0;
  padding: 0;
  border: 0;
  border-bottom: 1px solid var(--line);
  border-inline-end: 1px solid color-mix(in srgb, var(--ot-brand-500) 16%, var(--ot-border));
  background: var(--side-bg);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.bd__label.is-alt {
  background: color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface));
}

.bd__label:hover {
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
}

/* A week with nothing on it: each day's name in the middle of its cell. */
.bd.is-empty .bd__label {
  justify-content: center;
}

.bd.is-empty .bd__label-in {
  position: static;
}

/* The day's name and figures: at the top of its row, and kept in view while
   a tall row scrolls past. */
.bd__label-in {
  position: sticky;
  top: calc(var(--ruler-h) + 6px);
  display: grid;
  gap: 4px;
  padding: 12px;
}

.bd__label:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.bd__label.is-today {
  background: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
}

.bd__label.is-focus {
  box-shadow: inset -3px 0 0 var(--ot-brand-500);
}

html[dir='rtl'] .bd__label.is-focus {
  box-shadow: inset 3px 0 0 var(--ot-brand-500);
}

.bd__day {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.92rem;
  font-weight: 700;
}

.bd__today {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
  color: #fff;
  font-size: 0.58rem;
  font-style: normal;
  font-weight: 600;
}

.bd__sum {
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.bd__load {
  display: block;
  height: 4px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--ot-brand-50);
}

.bd__load span {
  display: block;
  height: 100%;
  border-radius: 2px;
  background: var(--ot-brand-400);
}

/* ---- A day's track ------------------------------------------------------------------------ */

.bd__track {
  position: relative;
  min-width: 0;
  border-bottom: 1px solid var(--line);
}

.bd__track.is-alt {
  background-color: var(--alt-bg);
}

/* An hour of a day: a cell of the table, its half hour marked faintly. */
.bd__cell {
  position: absolute;
  inset-block: 0;
  border-inline-end: 1px solid var(--line);
  pointer-events: none;
}

.bd__cell::after {
  content: '';
  position: absolute;
  inset-block: 8px;
  inset-inline-start: 50%;
  border-inline-start: 1px dashed var(--line-soft);
}

.bd__track.is-today {
  background-color: color-mix(in srgb, var(--ot-brand-500) 3%, transparent);
}

.bd__track.is-over {
  background-color: color-mix(in srgb, var(--ot-brand-500) 6%, transparent);
}

.bd.is-building .bd__track {
  cursor: copy;
}

.bd__break,
.bd__closed,
.bd__verdict {
  position: absolute;
  inset-block: 0;
  pointer-events: none;
}

.bd__break {
  display: grid;
  place-items: center;
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, var(--ot-text) 6%, transparent) 0 5px,
    transparent 5px 10px
  );
}

.bd__break span {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: 0.6rem;
  font-weight: 600;
  color: var(--ot-text-faint);
  writing-mode: horizontal-tb;
}

.bd__closed {
  background: repeating-linear-gradient(
    45deg,
    color-mix(in srgb, var(--ot-text) 8%, transparent) 0 3px,
    transparent 3px 8px
  );
}

.bd__verdict.is-clash {
  background: color-mix(in srgb, #f59e0b 14%, transparent);
}

.bd__verdict.is-closed {
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, #f59e0b 24%, transparent) 0 5px,
    transparent 5px 10px
  );
}

.bd__verdict.is-blocked {
  background: color-mix(in srgb, var(--ot-text) 7%, transparent);
}

.bd__bar {
  position: absolute;
  z-index: 1;
}

.bd.is-dragging .bd__bar {
  pointer-events: none;
}

/* ---- Suggestions, landing, adding, now ------------------------------------------------------ */

/* Over the lectures, under the names of the days that scroll past it. */
.bd__spot {
  position: absolute;
  inset-block: 2px;
  z-index: 3;
  border: 2px solid color-mix(in srgb, var(--ot-brand-500) 80%, transparent);
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-brand-500) 9%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 16%, transparent);
  pointer-events: none;
  animation: ot-fade 160ms var(--ot-ease-out) both;
}

.bd__spot-tag {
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

html[dir='rtl'] .bd__spot-tag {
  padding: 3px 4px 3px 8px;
}

.bd__spot-tag b {
  display: grid;
  place-items: center;
  min-width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #fff;
  color: var(--ot-brand-600, #5b3df5);
  font-size: 0.62rem;
}

.bd__spot-tag small {
  min-width: 0;
  overflow: hidden;
  font-weight: 600;
  opacity: 0.9;
  text-overflow: ellipsis;
}

.bd.is-dragging .bd__spot {
  display: none;
}

.bd__ghost {
  position: absolute;
  inset-block: 4px;
  z-index: 4;
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 1px;
  min-width: 0;
  padding: 0 8px;
  overflow: hidden;
  border: 2px dashed #10b981;
  border-radius: 10px;
  background: color-mix(in srgb, #10b981 12%, transparent);
  color: #047857;
  font-size: 0.68rem;
  font-weight: 600;
  white-space: nowrap;
  pointer-events: none;
}

.bd__ghost.is-clash,
.bd__ghost.is-closed {
  border-color: #f59e0b;
  background: color-mix(in srgb, #f59e0b 14%, transparent);
  color: #92400e;
}

.bd__ghost.is-blocked,
.bd__ghost.is-self {
  border-color: #f43f5e;
  background: color-mix(in srgb, #f43f5e 10%, transparent);
  color: #be123c;
}

.bd__add {
  position: absolute;
  inset-block: 0;
  z-index: 2;
  width: 0;
  border-inline-start: 2px dashed var(--ot-brand-500);
  pointer-events: none;
}

.bd__add span {
  position: absolute;
  top: 6px;
  inset-inline-start: 4px;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 1px 6px;
  border-radius: 6px;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.66rem;
  font-weight: 600;
  white-space: nowrap;
}

.bd__more {
  position: absolute;
  inset-inline-start: 50%;
  bottom: 6px;
  z-index: 3;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 26px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  font: inherit;
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
  white-space: nowrap;
  cursor: pointer;
  transform: translateX(-50%);
}

html[dir='rtl'] .bd__more {
  transform: translateX(50%);
}

.bd__more:hover {
  border-color: var(--ot-brand-300);
}

.bd__more:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.bd__now {
  position: absolute;
  inset-block: 0;
  z-index: 2;
  width: 0;
  border-inline-start: 2px solid #e11d48;
  pointer-events: none;
}

.bd__now::before {
  content: '';
  position: absolute;
  top: -4px;
  inset-inline-start: -5px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #e11d48;
}

@media (max-width: 640px) {
  .bd__scroll {
    max-height: 72vh;
  }

  .bd__label {
    padding-inline: 8px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bd__spot {
    animation: none;
  }

  .bd__label {
    transition: none;
  }
}
</style>

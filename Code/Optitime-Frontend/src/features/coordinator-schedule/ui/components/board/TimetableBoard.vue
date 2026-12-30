<template>
  <section class="tb2" :aria-label="t(`${KEY}.label`)">
    <!-- How the week is read: room by room, teacher by teacher, or as a
         calendar; which day; how dense; how full each hour is. -->
    <div class="tb2__bar">
      <div
        v-if="lensList.length > 1"
        class="tb2__seg"
        role="tablist"
        :aria-label="t(`${KEY}.lens`)"
      >
        <button
          v-for="item in lensList"
          :key="item.value"
          type="button"
          role="tab"
          class="tb2__seg-btn"
          :class="{ 'is-on': lens === item.value }"
          :aria-selected="lens === item.value ? 'true' : 'false'"
          @click="lens = item.value"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.lenses.${item.value}`) }}</span>
        </button>
      </div>

      <div ref="daysEl" class="tb2__days" role="group" :aria-label="t(`${KEY}.dayView`)">
        <button
          v-if="!narrow"
          type="button"
          class="tb2__day"
          :class="{ 'is-on': !shownDay }"
          :aria-pressed="!shownDay ? 'true' : 'false'"
          @click="day = ''"
        >
          <i class="bi bi-calendar-week" aria-hidden="true"></i>
          {{ t(`${KEY}.wholeWeek`) }}
        </button>
        <button
          v-for="item in days"
          :key="item.value"
          type="button"
          class="tb2__day"
          :class="{ 'is-on': shownDay === item.value, 'is-today': item.value === today }"
          :aria-pressed="shownDay === item.value ? 'true' : 'false'"
          @click="pickDay(item.value)"
        >
          {{ item.label }}
          <small>{{ countOf(item.value) }}</small>
        </button>
      </div>

      <span class="tb2__spacer"></span>

      <div v-if="!narrow" class="tb2__tools">
        <button
          v-if="lens === 'week'"
          type="button"
          class="tb2__tool"
          :class="{ 'is-on': heat }"
          :aria-pressed="heat ? 'true' : 'false'"
          :title="t(`${KEY}.heatHint`)"
          @click="heat = !heat"
        >
          <i class="bi bi-fire" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.heat`) }}</span>
        </button>
        <button
          type="button"
          class="tb2__tool"
          :class="{ 'is-on': compact }"
          :aria-pressed="compact ? 'true' : 'false'"
          :title="t(`${KEY}.compactHint`)"
          @click="compact = !compact"
        >
          <i
            :class="compact ? 'bi bi-arrows-expand' : 'bi bi-arrows-collapse'"
            aria-hidden="true"
          ></i>
          <span>{{ t(`${KEY}.compact`) }}</span>
        </button>
      </div>
    </div>

    <!-- The calendar of a whole unit is crowded: whose week it shows. -->
    <div v-if="picking" class="tb2__whose">
      <label class="tb2__subject">
        <i class="bi bi-funnel" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.subject.label`) }}</span>
        <select v-model="subject">
          <option value="">{{ t(`${KEY}.subject.all`) }}</option>
          <optgroup v-if="subjects.teachers.length" :label="t(`${KEY}.subject.teachers`)">
            <option v-for="item in subjects.teachers" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </optgroup>
          <optgroup v-if="subjects.rooms.length" :label="t(`${KEY}.subject.rooms`)">
            <option v-for="item in subjects.rooms" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </optgroup>
          <optgroup v-if="cohorts.length" :label="t(`${KEY}.subject.cohorts`)">
            <option v-for="item in cohorts" :key="item.value" :value="item.value">
              {{ item.label }}
            </option>
          </optgroup>
        </select>
      </label>
      <p v-if="!subject && crowded" class="tb2__hint">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{ t(`${KEY}.subject.hint`) }}
      </p>
    </div>

    <p v-if="lens === 'week' && !narrow && weekCrowded" class="tb2__note">
      <i class="bi bi-layers" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.crowdedWeek`) }}</span>
      <button type="button" @click="lens = 'days'">
        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
        {{ t(`${KEY}.readByDay`) }}
      </button>
    </p>

    <div class="tb2__body">
      <!-- A phone reads one day as a list: hour by hour, or room by room,
           or teacher by teacher. -->
      <BoardAgenda
        v-if="narrow"
        ref="viewRef"
        :conflict-ids="conflictIds"
        :current-id="currentId"
        :fresh-ids="freshIds"
        :group-by="lens === 'rooms' ? 'room' : lens === 'teachers' ? 'teacher' : 'time'"
        :highlight-ids="shownHighlight"
        :is-today="shownDay === today"
        :lab-ids="labIds"
        :note-counts="noteCounts"
        :problem-titles="problemTitles"
        :removable="building"
        :selected-id="selectedId"
        :sessions="agendaSessions"
        :show-teacher="showTeacher"
        @remove="$emit('remove', $event)"
        @select="$emit('select', $event)"
      />
      <BoardDays
        v-else-if="lens === 'days'"
        ref="viewRef"
        :building="building"
        :compact="compact"
        :conflict-ids="conflictIds"
        :current-id="currentId"
        :day-windows="dayWindows"
        :days="days"
        :focus-day="shownDay"
        :fresh-ids="freshIds"
        :highlight-ids="shownHighlight"
        :hot-suggestion="hotSuggestion"
        :incoming="incoming"
        :lab-ids="labIds"
        :movable="movable"
        :note-counts="noteCounts"
        :predict="predict"
        :predict-incoming="predictIncoming"
        :problem-titles="problemTitles"
        :selected-id="selectedId"
        :sessions="sessions"
        :show-teacher="showTeacher"
        :slots="slots"
        :step-minutes="stepMinutes"
        :suggestions="suggestions"
        :today="today"
        @add="$emit('add', $event)"
        @focus="pickDay($event, true)"
        @move="$emit('move', $event)"
        @place="$emit('place', $event)"
        @remove="$emit('remove', $event)"
        @select="$emit('select', $event)"
      />
      <BoardWeek
        v-else-if="lens === 'week'"
        ref="viewRef"
        :building="building"
        :compact="compact"
        :conflict-ids="conflictIds"
        :current-id="currentId"
        :day-windows="dayWindows"
        :days="days"
        :focus-day="shownDay"
        :fresh-ids="freshIds"
        :heatmap="heat"
        :highlight-ids="shownHighlight"
        :hot-suggestion="hotSuggestion"
        :incoming="incoming"
        :lab-ids="labIds"
        :movable="movable"
        :note-counts="noteCounts"
        :predict="predict"
        :predict-incoming="predictIncoming"
        :problem-titles="problemTitles"
        :selected-id="selectedId"
        :sessions="calendarSessions"
        :show-room="!subject.startsWith('r:')"
        :show-teacher="showTeacher && !subject.startsWith('t:')"
        :slots="slots"
        :step-minutes="stepMinutes"
        :today="today"
        :suggestions="suggestions"
        @add="$emit('add', $event)"
        @focus="pickDay($event, true)"
        @move="$emit('move', $event)"
        @place="$emit('place', $event)"
        @remove="$emit('remove', $event)"
        @select="$emit('select', $event)"
      />
      <BoardTimeline
        v-else
        ref="viewRef"
        :building="building"
        :by="lens === 'rooms' ? 'room' : 'teacher'"
        :compact="compact"
        :conflict-ids="conflictIds"
        :current-id="currentId"
        :day-windows="dayWindows"
        :days="shownDays"
        :fresh-ids="freshIds"
        :highlight-ids="shownHighlight"
        :hot-suggestion="hotSuggestion"
        :incoming="incoming"
        :lab-ids="labIds"
        :movable="movable"
        :note-counts="noteCounts"
        :predict="predict"
        :predict-incoming="predictIncoming"
        :predict-room="predictRoom"
        :problem-titles="problemTitles"
        :rooms="rooms"
        :selected-id="selectedId"
        :sessions="sessions"
        :show-teacher="showTeacher"
        :slots="slots"
        :step-minutes="stepMinutes"
        :suggestions="suggestions"
        :today="today"
        @add="$emit('add', $event)"
        @focus="pickDay($event, true)"
        @move="$emit('move', $event)"
        @place="$emit('place', $event)"
        @remove="$emit('remove', $event)"
        @select="$emit('select', $event)"
        @suggest="$emit('suggest', $event)"
      />
      <slot></slot>
    </div>

    <!-- What the marks on the lectures shown mean; only the ones there are. -->
    <ul v-if="legend.length" class="tb2__legend" :aria-label="t(`${KEY}.legend`)">
      <li v-for="item in legend" :key="item">
        <span v-if="item === 'clash'" class="tb2__key is-clash"></span>
        <span v-else-if="item === 'locked'" class="tb2__key is-locked"></span>
        <span v-else-if="item === 'alternate'" class="tb2__key is-alt"></span>
        <i v-else-if="item === 'lab'" class="bi bi-pc-display" aria-hidden="true"></i>
        <i v-else-if="item === 'notes'" class="bi bi-chat-left-text-fill" aria-hidden="true"></i>
        <span v-else-if="item === 'break'" class="tb2__key is-break"></span>
        <span v-else-if="item === 'now'" class="tb2__key is-now"></span>
        <span v-else-if="item === 'fresh'" class="tb2__chip">{{ t(`${KEY}.marks.newShort`) }}</span>
        {{ t(`${KEY}.marks.${item}`) }}
      </li>
    </ul>
  </section>
</template>

<script setup>
/**
 * The timetable board: the week read room by room or teacher by teacher —
 * a row each, the days across, every lecture at its hour and as long as it
 * runs — or as a calendar of one teacher's or one room's week. Every reading
 * shows the whole week or one day, moves lectures by dragging them on the
 * grid's step, and says what a move would do before it is made.
 *
 * A person's own timetable offers the calendar alone.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { laneLayout } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import BoardAgenda from '@/features/coordinator-schedule/ui/components/board/BoardAgenda.vue'
import BoardDays from '@/features/coordinator-schedule/ui/components/board/BoardDays.vue'
import BoardTimeline from '@/features/coordinator-schedule/ui/components/board/BoardTimeline.vue'
import BoardWeek from '@/features/coordinator-schedule/ui/components/board/BoardWeek.vue'
import { collatorFor } from '@/lib/formats'

const KEY = 'pages.coordinatorWeeklySchedule.grid'
const LENSES = {
  days: { value: 'days', icon: 'bi bi-layout-three-columns' },
  rooms: { value: 'rooms', icon: 'bi bi-door-open' },
  teachers: { value: 'teachers', icon: 'bi bi-person-video3' },
  week: { value: 'week', icon: 'bi bi-calendar3' },
}
const STORE = 'optitime.board.view'
/** More lectures at once than this in the calendar, and it suggests one teacher's or room's week. */
const CROWDED = 3

const props = defineProps({
  /** [{ value, label }] — the study days, in the week's own order. */
  days: { type: Array, default: () => [] },
  sessions: { type: Array, default: () => [] },
  slots: { type: Array, default: () => [] },
  dayWindows: { type: Object, default: () => ({}) },
  stepMinutes: { type: Number, default: 30 },
  rooms: { type: Array, default: () => [] },
  /** The readings offered, the first one opening unless another was chosen before. */
  lenses: { type: Array, default: () => ['days', 'rooms', 'teachers', 'week'] },
  /** Whether the calendar offers its own "whose week" picker (off where the page narrows the week itself). */
  picker: { type: Boolean, default: true },
  conflictIds: { type: Object, default: () => new Set() },
  labIds: { type: Object, default: () => new Set() },
  freshIds: { type: Object, default: () => new Set() },
  highlightIds: { type: Object, default: null },
  noteCounts: { type: Object, default: () => new Map() },
  problemTitles: { type: Object, default: () => new Map() },
  selectedId: { type: String, default: '' },
  /** The lecture running now, in a person's own week. */
  currentId: { type: String, default: '' },
  /** Smart placement: the best places for the lecture picked. */
  suggestions: { type: Array, default: () => [] },
  hotSuggestion: { type: Number, default: 0 },
  /** What is pointed at outside the board (a teacher, a room, a cohort): lit, the rest dimmed. */
  hoverIds: { type: Object, default: null },
  /** A year of a department: `{ value: 'c:<department>|<level>', label, courseIds: Set }`. */
  cohorts: { type: Array, default: () => [] },
  /** Off in a teacher's own week: every lecture there is theirs. */
  showTeacher: { type: Boolean, default: true },
  movable: { type: Boolean, default: false },
  building: { type: Boolean, default: false },
  predict: { type: Function, default: () => 'ok' },
  predictRoom: { type: Function, default: () => 'ok' },
  incoming: { type: Object, default: null },
  /** (day, start, roomId?) → the verdict for a meeting coming in. */
  predictIncoming: { type: Function, default: () => 'ok' },
  today: { type: String, default: '' },
})

defineEmits(['select', 'move', 'place', 'add', 'remove', 'suggest'])

const { t, locale } = useI18n()
const viewRef = ref(null)
const daysEl = ref(null)

const lensList = computed(() => props.lenses.map((value) => LENSES[value]).filter(Boolean))

/* ---- The reading, remembered in this browser -------------------------------------- */

function readSaved() {
  try {
    return JSON.parse(window.localStorage.getItem(STORE) || '{}') || {}
  } catch {
    return {}
  }
}

const saved = readSaved()
const lens = ref(
  props.lenses.includes(saved.lens) && props.lenses.length > 1 ? saved.lens : props.lenses[0],
)
const compact = ref(Boolean(saved.compact))
const heat = ref(false)
/** '' for the whole week. */
const day = ref('')
/** Whose week the calendar shows: '' everyone's, `t:<id>` a teacher's, `r:<id>` a room's. */
const subject = ref('')

watch([lens, compact], () => {
  if (props.lenses.length < 2) return
  try {
    window.localStorage.setItem(STORE, JSON.stringify({ lens: lens.value, compact: compact.value }))
  } catch {
    // A private window keeps the choice for this visit only.
  }
})

/* ---- A phone shows one day ----------------------------------------------------------- */

const narrow = ref(false)
let media = null

function readNarrow() {
  narrow.value = Boolean(media?.matches)
}

onMounted(() => {
  try {
    media = window.matchMedia('(max-width: 760px)')
    readNarrow()
    media.addEventListener?.('change', readNarrow)
  } catch {
    narrow.value = false
  }
})

onBeforeUnmount(() => media?.removeEventListener?.('change', readNarrow))

function firstDay() {
  return (props.days.find((item) => item.value === props.today) ?? props.days[0])?.value ?? ''
}

/** The day on screen: the one chosen, or (on a phone) today or the first; '' for the week. */
const shownDay = computed(() => day.value || (narrow.value ? firstDay() : ''))
const shownDays = computed(() =>
  shownDay.value ? props.days.filter((item) => item.value === shownDay.value) : props.days,
)

/** A day chosen again goes back to the whole week; from a head, it always opens. */
function pickDay(value, fromHead = false) {
  if (!value) {
    day.value = ''
    return
  }
  day.value = !fromHead && day.value === value && !narrow.value ? '' : value
}

// A day no longer studied stops being the one on screen.
watch(
  () => props.days.map((item) => item.value).join(','),
  () => {
    if (day.value && !props.days.some((item) => item.value === day.value)) day.value = ''
  },
)

const counts = computed(() => {
  const map = new Map()
  const shown = lens.value === 'week' ? calendarSessions.value : props.sessions
  for (const session of shown) map.set(session.day, (map.get(session.day) ?? 0) + 1)
  return map
})

function countOf(value) {
  return counts.value.get(value) ?? 0
}

/* ---- Whose week the calendar shows ---------------------------------------------------- */

const picking = computed(() => props.picker && lens.value === 'week' && props.lenses.length > 1)

const collator = computed(() => collatorFor(locale.value))

const subjects = computed(() => {
  const teachers = new Map()
  const rooms = new Map()
  for (const session of props.sessions) {
    if (session.instructor_id && !teachers.has(session.instructor_id)) {
      teachers.set(session.instructor_id, session.instructor_name || '—')
    }
    if (session.room_id && !rooms.has(session.room_id)) {
      rooms.set(session.room_id, session.room_name || '—')
    }
  }
  const list = (map, prefix) =>
    [...map.entries()]
      .map(([id, label]) => ({ value: `${prefix}:${id}`, label }))
      .sort((a, b) => collator.value.compare(a.label, b.label))
  return { teachers: list(teachers, 't'), rooms: list(rooms, 'r') }
})

// A teacher or a room no longer in the week stops being the one shown.
watch(subjects, (now) => {
  if (!subject.value) return
  const known = [...now.teachers, ...now.rooms, ...props.cohorts].some(
    (item) => item.value === subject.value,
  )
  if (!known) subject.value = ''
})

const calendarSessions = computed(() => {
  if (!picking.value || !subject.value) return props.sessions
  const [kind, id] = [subject.value.slice(0, 1), subject.value.slice(2)]
  if (kind === 'c') {
    const cohort = props.cohorts.find((item) => item.value === subject.value)
    return cohort ? props.sessions.filter((session) => cohort.courseIds.has(session.course_id)) : []
  }
  return props.sessions.filter((session) =>
    kind === 't' ? `${session.instructor_id}` === id : `${session.room_id}` === id,
  )
})

/** A phone's list: the day on screen, from the calendar's narrowed week when it is the calendar. */
const agendaSessions = computed(() => {
  const source = lens.value === 'week' ? calendarSessions.value : props.sessions
  return shownDay.value ? source.filter((session) => session.day === shownDay.value) : source
})

// The day chosen stays in view in a phone's row of days.
watch([shownDay, narrow], async () => {
  if (!narrow.value) return
  await nextTick()
  daysEl.value
    ?.querySelector('.tb2__day.is-on')
    ?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' })
})

/** What the board lights: what is pointed at outside it, else the page's own filters. */
const shownHighlight = computed(() => props.hoverIds ?? props.highlightIds)

/** Whether the calendar's week runs more lectures at once than a day's column holds side by side. */
const weekCrowded = computed(() => {
  if (lens.value !== 'week') return false
  const byDay = new Map()
  for (const session of calendarSessions.value) {
    byDay.set(session.day, [...(byDay.get(session.day) ?? []), session])
  }
  for (const list of byDay.values()) {
    for (const entry of laneLayout(list).values()) {
      if (entry.lanes > 1) return true
    }
  }
  return false
})

/** Whether some hour of the calendar holds more lectures than read well side by side. */
const crowded = computed(() => {
  if (!picking.value) return false
  const byDay = new Map()
  for (const session of props.sessions) {
    byDay.set(session.day, [...(byDay.get(session.day) ?? []), session])
  }
  for (const list of byDay.values()) {
    for (const entry of laneLayout(list).values()) {
      if (entry.lanes > CROWDED) return true
    }
  }
  return false
})

/* ---- The legend ------------------------------------------------------------------------- */

const legend = computed(() => {
  const shown = lens.value === 'week' ? calendarSessions.value : props.sessions
  const has = (test) => shown.some(test)
  return [
    has((session) => props.conflictIds.has(session.id)) && 'clash',
    has((session) => session.is_locked) && 'locked',
    has((session) => normalizeWeeks(session.week_pattern) !== 'every') && 'alternate',
    has((session) => props.labIds.has(session.id)) && 'lab',
    has((session) => props.noteCounts.get(session.id)) && 'notes',
    has((session) => props.freshIds.has(session.id)) && 'fresh',
    props.currentId && has((session) => session.id === props.currentId) && 'now',
    props.slots.some((slot) => slot.blocked) && 'break',
  ].filter(Boolean)
})

/* ---- Bringing one lecture into view ---------------------------------------------------- */

/** Shows a lecture wherever it is: its day, its reading, scrolled into view. */
async function reveal(id) {
  const session = props.sessions.find((item) => item.id === id)
  if (!session) return
  if (shownDay.value && shownDay.value !== session.day) day.value = session.day
  if (picking.value && subject.value && !calendarSessions.value.some((item) => item.id === id)) {
    subject.value = ''
  }
  await nextTick()
  await viewRef.value?.reveal?.(id)
}

/** Opens one teacher's, room's or cohort's week in the calendar (`t:`, `r:` or `c:` and its id). */
function showWeekOf(value) {
  if (!props.lenses.includes('week')) return
  lens.value = 'week'
  subject.value = value || ''
}

/** Switches the reading: 'rooms', 'teachers' or 'week'. */
function showLens(value) {
  if (props.lenses.includes(value)) lens.value = value
}

defineExpose({ reveal, showWeekOf, showLens, lens, subject })
</script>

<style scoped>
.tb2 {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
  min-width: 0;
}

/* ---- The bar ---------------------------------------------------------------------------- */

.tb2__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
}

.tb2__spacer {
  flex: 1 1 auto;
}

.tb2__seg,
.tb2__days,
.tb2__tools {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 4px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.tb2__seg-btn,
.tb2__day,
.tb2__tool {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 0 12px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ot-text-soft);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.tb2__seg-btn:hover,
.tb2__day:hover,
.tb2__tool:hover {
  color: var(--ot-text);
}

.tb2__seg-btn.is-on,
.tb2__day.is-on,
.tb2__tool.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 8px -3px rgba(40, 30, 120, 0.3);
}

.tb2__seg-btn:focus-visible,
.tb2__day:focus-visible,
.tb2__tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tb2__day small {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.64rem;
  text-align: center;
}

.tb2__day.is-today::after {
  content: '';
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--ot-brand-500);
}

/* ---- Whose week ----------------------------------------------------------------------------- */

.tb2__whose {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
}

.tb2__subject {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  max-width: 100%;
  min-height: 38px;
  padding-inline: 12px 6px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ot-text-soft);
}

.tb2__subject select {
  min-width: 0;
  max-width: 260px;
  min-height: 30px;
  padding: 0 10px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font: inherit;
  color: var(--ot-text);
  cursor: pointer;
}

.tb2__subject select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tb2__hint {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.74rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- A crowded calendar's note ----------------------------------------------------------- */

.tb2__note {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  margin: 0;
  padding: 8px 12px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 22%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface));
  font-size: 0.76rem;
  font-weight: 600;
  color: var(--ot-text-soft);
}

.tb2__note > i {
  color: var(--ot-brand-500);
}

.tb2__note span {
  flex: 1 1 220px;
  min-width: 0;
}

.tb2__note button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 30px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: 0.74rem;
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
  cursor: pointer;
}

.tb2__note button:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The board and what is laid over it ---------------------------------------------------- */

.tb2__body {
  position: relative;
  min-width: 0;
  min-height: 360px;
}

/* While a week is being generated, room for the whole of its panel, bar and all. */
.tb2__body:has(.so) {
  min-height: 540px;
}

/* ---- The legend ------------------------------------------------------------------------------- */

.tb2__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.tb2__legend li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.tb2__key {
  width: 16px;
  height: 12px;
  border-radius: 4px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
}

.tb2__key.is-clash {
  border-color: #fb7185;
  background: #fff1f2;
}

.tb2__key.is-locked {
  border: 1.5px dashed #7c3aed;
}

.tb2__key.is-alt {
  border-color: #93c5fd;
  background: repeating-linear-gradient(-45deg, #dbeafe 0 3px, #eff6ff 3px 6px);
}

.tb2__key.is-break {
  background: repeating-linear-gradient(
    -45deg,
    color-mix(in srgb, var(--ot-text) 12%, transparent) 0 3px,
    transparent 3px 6px
  );
}

.tb2__key.is-now {
  border: 2px solid #e11d48;
}

.tb2__chip {
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: 0.6rem;
  font-weight: 600;
}

@media (max-width: 760px) {
  .tb2__seg,
  .tb2__days,
  .tb2__tools {
    flex: 1 1 100%;
  }

  .tb2__seg {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    border-radius: 16px;
  }

  .tb2__seg-btn {
    flex-direction: column;
    justify-content: center;
    gap: 2px;
    min-height: 46px;
    padding: 4px 2px;
    border-radius: 12px;
    font-size: 0.68rem;
  }

  .tb2__seg-btn span {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .tb2__days {
    border-radius: 16px;
    scroll-snap-type: x proximity;
  }

  .tb2__day {
    scroll-snap-align: center;
    min-height: 38px;
  }

  .tb2__days {
    flex-wrap: nowrap;
    overflow-x: auto;
    scrollbar-width: none;
  }

  .tb2__days::-webkit-scrollbar {
    display: none;
  }

  .tb2__day {
    flex: none;
  }

  .tb2__tool {
    flex: 1 1 0;
    justify-content: center;
  }

  .tb2__spacer {
    display: none;
  }

  .tb2__subject {
    flex: 1 1 100%;
  }

  .tb2__subject select {
    flex: 1 1 auto;
    max-width: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tb2__seg-btn,
  .tb2__day,
  .tb2__tool {
    transition: none;
  }
}
</style>

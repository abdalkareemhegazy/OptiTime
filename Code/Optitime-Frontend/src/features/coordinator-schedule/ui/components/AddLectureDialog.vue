<template>
  <Teleport to="body">
    <transition name="modal" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="open"
        class="al"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc.stop="$emit('cancel')"
        @keydown.tab="trapTab"
      >
        <div class="al__scrim" aria-hidden="true" @click="$emit('cancel')"></div>

        <div ref="cardEl" class="al__card" tabindex="-1">
          <header class="al__head">
            <span class="al__art" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>
            <div class="al__lead">
              <h2 :id="titleId" class="al__title">{{ t(`${KEY}.title`) }}</h2>
              <p class="al__when">
                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                {{ chosenDayLabel }}
                <span dir="ltr">{{ start }}–{{ endsAt }}</span>
                <b class="al__span">{{ spanLabel }}</b>
              </p>
            </div>
          </header>

          <div class="al__body">
            <!-- When it is taught. The table has no ruler to click on, so the
                 day and the start are chosen here, and a lecture can go at
                 any time the day allows — not only at the times already used. -->
            <div class="al__when-row">
              <label class="al__field">
                <span class="al__label">{{ t(`${KEY}.day`) }}</span>
                <select v-model="day" class="al__select">
                  <option v-for="option in days" :key="option.value" :value="option.value">
                    {{ option.label }}
                  </option>
                </select>
              </label>
              <label class="al__field">
                <span class="al__label">{{ t(`${KEY}.startsAt`) }}</span>
                <select v-model="start" class="al__select" dir="ltr">
                  <option v-for="option in startOptions" :key="option" :value="option">
                    {{ option }}
                  </option>
                </select>
              </label>
            </div>

            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.course`) }}</span>
              <select v-model="courseId" class="al__select">
                <option value="">{{ t(`${KEY}.choose`) }}</option>
                <GroupedOptions :groups="courseGroups" />
              </select>
            </label>

            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.section`) }}</span>
              <select v-model="sectionId" class="al__select" :disabled="!sectionOptions.length">
                <option value="">{{ t(`${KEY}.choose`) }}</option>
                <option v-for="section in sectionOptions" :key="section.id" :value="section.id">
                  {{ section.label }}
                </option>
              </select>
            </label>

            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.instructor`) }}</span>
              <select v-model="assignmentId" class="al__select" :disabled="!teacherOptions.length">
                <option value="">{{ t(`${KEY}.choose`) }}</option>
                <option v-for="teacher in teacherOptions" :key="teacher.id" :value="teacher.id">
                  {{ teacher.label }}
                </option>
              </select>
              <small v-if="sectionId && !teacherOptions.length" class="al__warn">
                {{ t(`${KEY}.noInstructor`) }}
              </small>
            </label>

            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.length`) }}</span>
              <select v-model.number="minutes" class="al__select">
                <option v-for="option in lengthOptions" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
              <small class="al__hint">{{ t(`${KEY}.lengthHint`) }}</small>
            </label>

            <!-- Every week, or every other week (Phase 6, step 6). -->
            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.weeks`) }}</span>
              <select v-model="weeks" class="al__select">
                <option v-for="pattern in WEEK_PATTERNS" :key="pattern" :value="pattern">
                  {{ t(`pages.coordinatorWeeklySchedule.inspector.weeks.${pattern}`) }}
                </option>
              </select>
            </label>

            <label class="al__field">
              <span class="al__label">{{ t(`${KEY}.room`) }}</span>
              <select v-model="roomId" class="al__select" :disabled="!roomOptions.length">
                <option value="">{{ t(`${KEY}.choose`) }}</option>
                <GroupedOptions :groups="roomGroups" />
              </select>
              <small v-if="sectionId && !roomOptions.length" class="al__warn">
                {{ t(`${KEY}.noRoom`) }}
              </small>
            </label>
          </div>

          <!-- Said before it is placed, not after: the board would flag these
               anyway, but a clash you are warned about is a choice. -->
          <ul v-if="warnings.length" class="al__warnings">
            <li v-for="warning in warnings" :key="warning">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ warning }}
            </li>
          </ul>

          <footer class="al__foot">
            <button type="button" class="al__btn" @click="$emit('cancel')">
              {{ t(`${KEY}.cancel`) }}
            </button>
            <button type="button" class="al__btn al__btn--go" :disabled="!ready" @click="confirm">
              <i class="bi bi-plus-lg" aria-hidden="true"></i>
              {{ t(`${KEY}.place`) }}
            </button>
          </footer>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { isLabRoom, isUsableRoom } from '@/features/rooms/lib/roomDirectory'
/**
 * Placing one lecture by hand.
 *
 * The slot is already decided — it is the cell that was clicked — so all this
 * asks for is what goes in it: which course, which group of it, who teaches
 * that group, and where. The instructor list comes from the groups' own
 * assignments rather than the whole staff, because a lecture can only be given
 * by somebody already assigned to that group.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { collatorFor } from '@/lib/formats'
import { useOptionGroups } from '@/lib/useOptionGroups'
import {
  dayIsOpen,
  durationLabel,
  sessionsMeet,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks, WEEK_PATTERNS } from '@/features/coordinator-schedule/lib/weekPattern'
import { localName } from '@/lib/names'
import { toMinutes, toTime } from '@/lib/clock'
import { usePanelFocus } from '@/lib/usePanelFocus'

const KEY = 'pages.coordinatorWeeklySchedule.addLecture'

const props = defineProps({
  open: { type: Boolean, default: false },
  /**
   * { day, start, end, minutes, maxMinutes } of the step that was clicked:
   * where the lecture begins, and how much room there is before the next
   * break or the end of the day. A meeting still to be placed (Phase 6,
   * step 6) also brings its { courseId, sectionId, assignmentId, minutes }.
   */
  target: { type: Object, default: () => ({ day: '', start: '', end: '' }) },
  /** How far apart the grid's start times are. */
  stepMinutes: { type: Number, default: 30 },
  /** How long a lecture lasts when nothing else says otherwise. */
  defaultMinutes: { type: Number, default: 60 },
  /** [{ value, label }] — the days a lecture may be put on. */
  days: { type: Array, default: () => [] },
  /** The grid's start times, each with whether a break closes it. */
  slots: { type: Array, default: () => [] },
  /** Open stretches per day; a day with none is open all day. */
  dayWindows: { type: Object, default: () => ({}) },
  /** Courses offered this term, already decorated by the courses store. */
  courses: { type: Array, default: () => [] },
  rooms: { type: Array, default: () => [] },
  instructors: { type: Array, default: () => [] },
  /** Sessions already on the board, to warn about clashes before placing. */
  sessions: { type: Array, default: () => [] },
})

const emit = defineEmits(['cancel', 'place'])

const { t, locale } = useI18n()
const cardEl = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(cardEl, () => props.open, {
  first: ':is(select, input):not(:disabled)',
})
const titleId = `add-lecture-${Math.random().toString(36).slice(2, 8)}`

const courseId = ref('')
const sectionId = ref('')
const assignmentId = ref('')
const roomId = ref('')
/** The room the dialog was opened on (a room's row), chosen once a group it suits is. */
const presetRoom = ref('')
const minutes = ref(60)
const day = ref('')
const start = ref('')
const weeks = ref('every')

const chosenDayLabel = computed(
  () => props.days.find((option) => option.value === day.value)?.label ?? '',
)

/** Every time of the chosen day a lecture may begin at. */
const startOptions = computed(() =>
  props.slots
    .filter((slot) => !slot.blocked)
    .map((slot) => slot.start)
    .filter((value) => {
      const from = toMinutes(value)
      return dayIsOpen(props.dayWindows, day.value, from, from + Math.max(5, props.stepMinutes))
    }),
)

// A start that the newly chosen day does not have moves to its first one.
watch(startOptions, (options) => {
  if (options.length && !options.includes(start.value)) start.value = options[0]
})

const courseOptions = computed(() =>
  props.courses
    .map((course) => ({
      id: course.id,
      label: [course.code, localName(course)].filter(Boolean).join(' — '),
      departmentId: course.department_id,
    }))
    .sort((a, b) => a.label.localeCompare(b.label, locale.value)),
)

/** Courses under their department, rooms under their building: as every list shows them. */
const { groupChoices, departmentName } = useOptionGroups()
const courseGroups = computed(() =>
  groupChoices(courseOptions.value, {
    value: (course) => course.id,
    label: (course) => course.label,
    heading: (course) => departmentName(course.departmentId),
  }),
)

const selectedCourse = computed(() => props.courses.find((item) => item.id === courseId.value))

const sectionOptions = computed(() =>
  (selectedCourse.value?.sections ?? []).map((section) => ({
    id: section.id,
    label: `${section.section_name} · ${t(`${KEY}.seats`, { count: section.capacity })}`,
    raw: section,
  })),
)

const selectedSection = computed(
  () => sectionOptions.value.find((item) => item.id === sectionId.value)?.raw,
)

const teacherOptions = computed(() =>
  (selectedSection.value?.assignments ?? [])
    .filter((item) => item.id)
    .map((item) => {
      const person = props.instructors.find((who) => who.id === item.instructor_id)
      return {
        id: item.id,
        instructorId: item.instructor_id,
        label: person?.name || item.instructor_id,
      }
    }),
)

/** A practical needs a lab; a lecture needs anything but. */
const roomOptions = computed(() => {
  const wantsLab = selectedSection.value?.section_type === 'lab'
  const needed = Number(selectedSection.value?.capacity) || 0
  return (
    props.rooms
      // In service, in a building that is open, and on the weekly timetable.
      .filter((room) => isUsableRoom(room))
      .filter((room) => (wantsLab ? isLabRoom(room) : !isLabRoom(room)))
      .map((room) => ({
        id: room.id,
        label: `${localName(room)} · ${t(`${KEY}.seats`, { count: room.capacity })}`,
        building: localName(room.building),
        tooSmall: needed > 0 && Number(room.capacity) < needed,
      }))
      .sort(
        (a, b) =>
          Number(a.tooSmall) - Number(b.tooSmall) ||
          collatorFor(locale.value).compare(a.label, b.label),
      )
  )
})

const roomGroups = computed(() =>
  groupChoices(roomOptions.value, {
    value: (room) => room.id,
    label: (room) => room.label,
    heading: (room) => room.building,
    // The rooms the group fits in come first under each building, as before.
    keepOrder: true,
  }),
)

const chosenTeacher = computed(() =>
  teacherOptions.value.find((item) => item.id === assignmentId.value),
)

/* ---- How long the lecture runs -------------------------------------------------- */

/**
 * Room between the chosen start and the next break, the end of the day or the
 * end of the day's open stretch: the longest this lecture can run from there.
 */
const roomForLecture = computed(() => {
  const from = toMinutes(start.value)
  if (!Number.isFinite(from)) return props.stepMinutes
  const ordered = [...props.slots]
    .map((slot) => ({ ...slot, at: toMinutes(slot.start), until: toMinutes(slot.end) }))
    .sort((a, b) => a.at - b.at)

  let reach = from
  for (const slot of ordered) {
    if (slot.at < reach) continue
    if (slot.at > reach || slot.blocked) break
    if (!dayIsOpen(props.dayWindows, day.value, from, slot.until)) break
    reach = slot.until
  }
  return Math.max(props.stepMinutes, reach - from)
})

/**
 * How long this group is taught for in one sitting: its own stated length, or
 * else the whole of the contact time its course carries a week — one lecture
 * of its own length, which is what the generator would make of it too.
 */
const sectionMinutes = computed(() => {
  const stated = Number(selectedSection.value?.meeting_minutes) || 0
  if (stated) return stated
  const course = selectedCourse.value
  if (!course || !selectedSection.value) return 0
  const hours =
    selectedSection.value.section_type === 'lab'
      ? (course.lab_consumed_hours ?? course.required_hours)
      : (course.room_consumed_hours ?? course.required_hours)
  return Math.max(0, Number(hours) || 0) * 60
})

function endAt(value) {
  return toTime(toMinutes(start.value) + value)
}

const lengthOptions = computed(() => {
  const step = Math.max(5, props.stepMinutes)
  const values = []
  for (let value = step; value <= roomForLecture.value; value += step) values.push(value)
  // A group taught in ninety minutes on a one-hour grid still gets its length.
  for (const extra of [
    sectionMinutes.value,
    props.defaultMinutes,
    Number(props.target?.minutes) || 0,
  ]) {
    if (extra > 0 && extra <= roomForLecture.value && !values.includes(extra)) values.push(extra)
  }
  values.sort((a, b) => a - b)

  return values.map((value) => ({
    value,
    label: `${durationLabel(value, t)} · ${start.value}–${endAt(value)}`,
  }))
})

const endsAt = computed(() => endAt(minutes.value))
const spanLabel = computed(() => durationLabel(minutes.value, t))

/** The length to start from: the group's own, else the default, capped by the room. */
function preferredMinutes() {
  const wanted = sectionMinutes.value || props.defaultMinutes
  return Math.max(
    Math.min(props.stepMinutes, roomForLecture.value),
    Math.min(wanted, roomForLecture.value),
  )
}

const warnings = computed(() => {
  const out = []
  if (!day.value || !start.value) return out
  // Anything running while this lecture runs is in its way, whether or not it
  // starts at the same time.
  const planned = {
    id: '',
    day: day.value,
    start: start.value,
    end: endsAt.value,
    week_pattern: weeks.value,
  }
  // Only in a week both are held.
  const here = props.sessions.filter((item) => sessionsMeet(planned, item))
  if (roomId.value && here.some((item) => item.room_id === roomId.value)) {
    out.push(t(`${KEY}.warnRoom`))
  }
  const instructorId = chosenTeacher.value?.instructorId
  if (instructorId && here.some((item) => item.instructor_id === instructorId)) {
    out.push(t(`${KEY}.warnInstructor`))
  }
  const room = props.rooms.find((item) => item.id === roomId.value)
  const needed = Number(selectedSection.value?.capacity) || 0
  if (room && needed > 0 && Number(room.capacity) < needed) {
    out.push(t(`${KEY}.warnCapacity`, { seats: room.capacity, needed }))
  }
  return out
})

const ready = computed(() =>
  Boolean(
    day.value &&
    start.value &&
    courseId.value &&
    sectionId.value &&
    assignmentId.value &&
    roomId.value,
  ),
)

// Choosing further up the chain invalidates what was chosen below it.
watch(courseId, () => {
  sectionId.value = ''
  assignmentId.value = ''
  roomId.value = ''
})
watch(sectionId, () => {
  assignmentId.value = teacherOptions.value.length === 1 ? teacherOptions.value[0].id : ''
  roomId.value =
    presetRoom.value && roomOptions.value.some((room) => room.id === presetRoom.value)
      ? presetRoom.value
      : ''
  minutes.value = preferredMinutes()
})
watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) return
    // Where it was asked for, or the first place the week has.
    day.value = props.target?.day || props.days[0]?.value || ''
    start.value = props.target?.start || ''
    if (!startOptions.value.includes(start.value)) start.value = startOptions.value[0] ?? ''
    courseId.value = ''
    sectionId.value = ''
    assignmentId.value = ''
    roomId.value = ''
    presetRoom.value = `${props.target?.roomId || ''}`
    weeks.value = normalizeWeeks(props.target?.weeks)
    minutes.value = preferredMinutes()

    // A meeting still to be placed arrives with its course, group, teacher and
    // length chosen; each choice clears the ones below it, so they are made in turn.
    const asked = props.target ?? {}
    if (!asked.courseId) return
    await nextTick()
    courseId.value = asked.courseId
    await nextTick()
    sectionId.value = asked.sectionId || ''
    await nextTick()
    if (asked.assignmentId && teacherOptions.value.some((item) => item.id === asked.assignmentId)) {
      assignmentId.value = asked.assignmentId
    }
    const length = Number(asked.minutes) || 0
    if (length > 0) minutes.value = Math.min(length, roomForLecture.value)
  },
)

watch(roomForLecture, (room) => {
  if (minutes.value > room) minutes.value = room
})

function confirm() {
  if (!ready.value) return
  emit('place', {
    sectionInstructorId: assignmentId.value,
    sectionId: sectionId.value,
    courseId: courseId.value,
    instructorId: chosenTeacher.value?.instructorId ?? '',
    roomId: roomId.value,
    day: day.value,
    start: start.value,
    minutes: minutes.value,
    end: endsAt.value,
    weeks: weeks.value,
  })
}
</script>

<style scoped>
.al__when-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 10px;
}

.al {
  position: fixed;
  inset: 0;
  z-index: 70;
  display: grid;
  place-items: center;
  padding: var(--ot-s-4, 16px);
}

.al__scrim {
  position: absolute;
  inset: 0;
  background: rgba(10, 12, 35, 0.44);
  backdrop-filter: blur(3px);
}

.al__card {
  position: relative;
  inline-size: min(100%, 30rem);
  max-block-size: 88vh;
  overflow: auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4, 16px);
  padding: var(--ot-s-6, 24px);
  border-radius: var(--ot-r-lg, 22px);
  background: var(--ot-surface, #fff);
  box-shadow: var(--ot-shadow-xl);
}

.al__head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3, 12px);
}

.al__art {
  display: grid;
  place-items: center;
  inline-size: 2.6rem;
  block-size: 2.6rem;
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-brand-50, #eef0ff);
  color: var(--ot-brand-600, #5a43f0);
  font-size: var(--ot-t-md);
}

.al__lead {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.15rem;
  min-width: 0;
}

.al__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text, #14162e);
}

.al__when {
  margin: 0;
  display: flex;
  align-items: center;
  gap: 0.35rem;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted, #5b6081);
  overflow-wrap: anywhere;
}

.al__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3, 12px);
}

.al__field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.3rem;
}

.al__label {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted, #5b6081);
}

.al__select {
  inline-size: 100%;
  padding: 0.6rem 0.8rem;
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface, #fff);
  color: var(--ot-text, #14162e);
  font: inherit;
  font-size: var(--ot-t-base);
}

.al__select:focus-visible {
  outline: none;
  border-color: var(--ot-brand-400, #837dfc);
  box-shadow: var(--ot-ring);
}

.al__select:disabled {
  opacity: 0.6;
}

.al__warn {
  font-size: var(--ot-t-xs);
  color: #b45309;
}

/* The stretch the lecture will occupy, beside the hours it runs between. */
.al__span {
  padding: 0.05rem 0.45rem;
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-brand-50, #eef0ff);
  color: var(--ot-brand-700, #4a32cf);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.al__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint, #8a8fae);
}

.al__warnings {
  margin: 0;
  padding: 0.7rem 0.9rem;
  list-style: none;
  display: grid;
  gap: 0.3rem;
  border: 1px solid color-mix(in srgb, #d97706 30%, transparent);
  border-radius: var(--ot-r-sm, 12px);
  background: color-mix(in srgb, #d97706 7%, transparent);
  font-size: var(--ot-t-sm);
  color: #92400e;
}

.al__foot {
  display: flex;
  justify-content: flex-end;
  gap: var(--ot-s-2, 8px);
}

.al__btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.55rem 1.1rem;
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-surface, #fff);
  color: var(--ot-text-muted, #5b6081);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.al__btn--go {
  border-color: transparent;
  background: var(--ot-brand-600, #5a43f0);
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.al__btn--go:disabled {
  opacity: 0.5;
  cursor: not-allowed;
  box-shadow: none;
}

.modal-enter-active,
.modal-leave-active {
  transition: opacity 0.2s ease;
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .modal-enter-active,
  .modal-leave-active {
    transition: none;
  }
}
</style>

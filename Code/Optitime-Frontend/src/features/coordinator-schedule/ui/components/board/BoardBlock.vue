<template>
  <article
    class="blk"
    :class="[
      `blk--${shape}`,
      `is-${component}`,
      {
        'is-conflict': conflict,
        'is-bent': Boolean(session.bends),
        'is-selected': selected,
        'is-dimmed': dimmed,
        'is-lensed': lensed,
        'is-fresh': fresh,
        'is-locked': Boolean(session.is_locked),
        'is-lifted': lifted,
        'is-movable': movable && !session.is_locked,
        'is-now': now,
        'is-alt': weeks !== 'every',
      },
    ]"
    :style="{ '--h': hue }"
    :data-sid="session.id"
    role="button"
    tabindex="0"
    :draggable="movable && !session.is_locked ? 'true' : 'false'"
    :aria-label="aria"
    :aria-pressed="selected ? 'true' : 'false'"
    :title="shape === 'chip' ? aria : problemTitle || undefined"
    @click="$emit('select', session)"
    @keydown.enter.prevent="$emit('select', session)"
    @keydown.space.prevent="$emit('select', session)"
  >
    <span class="blk__edge" aria-hidden="true"></span>

    <!-- On a phone the time stands on its own, the way an agenda is read. -->
    <span v-if="shape === 'agenda'" class="blk__clock" aria-hidden="true">
      <b dir="ltr">{{ session.start }}</b>
      <span dir="ltr">{{ session.end }}</span>
      <small>{{ duration }}</small>
    </span>

    <span class="blk__body">
      <span class="blk__top">
        <bdi class="blk__code">{{ session.course_code || '—' }}</bdi>
        <span class="blk__type" :title="t(`${KEY}.types.${component}`)">
          <i :class="TYPE_ICONS[component]" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.types.${component}`) }}</span>
        </span>
        <span v-if="shape !== 'agenda'" class="blk__time" dir="ltr"
          >{{ session.start }}–{{ session.end }}</span
        >
        <span class="blk__marks">
          <i
            v-if="lab"
            class="bi bi-pc-display"
            :title="t(`${KEY}.marks.lab`)"
            aria-hidden="true"
          ></i>
          <span v-if="weeks !== 'every'" class="blk__weeks" :title="t(`${KEY}.marks.${weeks}`)">{{
            t(`${KEY}.weeksShort.${weeks}`)
          }}</span>
          <i
            v-if="session.is_locked"
            class="bi bi-lock-fill blk__lock"
            :title="t(`${KEY}.marks.locked`)"
            aria-hidden="true"
          ></i>
          <span v-if="note" class="blk__note" :title="t(`${KEY}.marks.notes`)">
            <i class="bi bi-chat-left-text-fill" aria-hidden="true"></i>{{ note }}
          </span>
          <i
            v-if="conflict"
            class="bi bi-exclamation-triangle-fill blk__clash"
            :title="problemTitle || t(`${KEY}.marks.clash`)"
            aria-hidden="true"
          ></i>
          <!-- Placed only by bending the rule its run let bend (Phase 6, step 7). -->
          <i
            v-if="session.bends"
            class="bi bi-exclamation-diamond-fill blk__bend"
            :title="bendText"
            aria-hidden="true"
          ></i>
          <span v-if="fresh" class="blk__new">{{ t(`${KEY}.marks.newShort`) }}</span>
          <span v-if="now" class="blk__nowtag">{{ t(`${KEY}.marks.nowShort`) }}</span>
        </span>
        <button
          v-if="removable"
          type="button"
          class="blk__remove"
          :aria-label="t(`${KEY}.remove`)"
          :title="t(`${KEY}.remove`)"
          @click.stop="$emit('remove', session)"
          @keydown.enter.stop
          @keydown.space.stop
        >
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </span>

      <template v-if="shape !== 'chip'">
        <b class="blk__name">{{ session.course_name || session.course_code || '—' }}</b>

        <!-- One line when the block is short: when, where, who. -->
        <span class="blk__meta">
          <span dir="ltr" class="blk__meta-time">{{ session.start }}–{{ session.end }}</span>
          <span v-if="showRoom" class="blk__meta-part">{{ roomLabel }}</span>
          <span v-if="showTeacher" class="blk__meta-part">{{ teacher }}</span>
        </span>

        <span class="blk__line blk__when">
          <i class="bi bi-clock" aria-hidden="true"></i>
          <span dir="ltr">{{ session.start }}–{{ session.end }}</span>
          <small>{{ duration }}</small>
        </span>
        <span v-if="showRoom" class="blk__line blk__room">
          <i class="bi bi-door-open" aria-hidden="true"></i>
          <span>{{ session.room_name || '—' }}</span>
          <small v-if="session.room_code" dir="ltr">{{ session.room_code }}</small>
        </span>
        <span v-if="session.section_name || seats" class="blk__line blk__group">
          <i class="bi bi-people" aria-hidden="true"></i>
          <span>{{ session.section_name || '—' }}</span>
          <small v-if="seats" class="blk__seats">{{ seats }}</small>
        </span>
        <span v-if="showTeacher" class="blk__line blk__teacher">
          <i class="bi bi-person-video3" aria-hidden="true"></i>
          <span>{{ teacher }}</span>
        </span>
      </template>
    </span>
  </article>
</template>

<script setup>
/**
 * One lecture on the board: its course and the part of it this is (its
 * lectures, a lab group, a tutorial), when and for how long, the room and its
 * code, the group and how many it seats, who teaches it, and its marks — a
 * lab room, every other week, locked, comments, a clash, new in a generated
 * week, running now.
 *
 * It says less as it gets smaller, the least important line first, so a
 * half-hour lecture still names its course, its kind and its time: a block
 * in the calendar (`tall`) drops lines from the bottom; a bar in a day's row
 * (`wide`) folds its lines into one; a chip in a room's or teacher's whole
 * week is the course alone; and a card in a phone's agenda (`agenda`) says
 * everything, its time in a column of its own.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  courseHue,
  durationLabel,
  sessionMinutes,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { countKey } from '@/lib/countKey'

const KEY = 'pages.coordinatorWeeklySchedule.grid'
const TYPE_ICONS = {
  theory: 'bi bi-easel2',
  lab: 'bi bi-tools',
  tutorial: 'bi bi-pencil-square',
}

const props = defineProps({
  session: { type: Object, required: true },
  /**
   * 'tall' in the calendar (time runs down), 'wide' in a day's or a room's
   * row (time runs across), 'chip' in a room's or teacher's whole week,
   * 'agenda' in a phone's list of the day.
   */
  shape: { type: String, default: 'tall' },
  /** Running now (a person's own week). */
  now: { type: Boolean, default: false },
  conflict: { type: Boolean, default: false },
  problemTitle: { type: String, default: '' },
  lab: { type: Boolean, default: false },
  fresh: { type: Boolean, default: false },
  note: { type: Number, default: 0 },
  selected: { type: Boolean, default: false },
  dimmed: { type: Boolean, default: false },
  lensed: { type: Boolean, default: false },
  movable: { type: Boolean, default: false },
  lifted: { type: Boolean, default: false },
  removable: { type: Boolean, default: false },
  showRoom: { type: Boolean, default: true },
  showTeacher: { type: Boolean, default: true },
})

defineEmits(['select', 'remove'])

const { t } = useI18n()

const hue = computed(() =>
  courseHue(props.session.course_code || props.session.course_id || props.session.id),
)
const weeks = computed(() => normalizeWeeks(props.session.week_pattern))

/** The part of the course this lecture is: its lectures, a lab group or a tutorial. */
const component = computed(() => {
  const value = `${props.session.section_component || ''}`
  if (['theory', 'lab', 'tutorial'].includes(value)) return value
  return props.session.is_lab ? 'lab' : 'theory'
})

const duration = computed(() => durationLabel(sessionMinutes(props.session), t))
const teacher = computed(() => props.session.instructor_name || '—')
const roomLabel = computed(() => props.session.room_name || '—')

/** Seated over the seats when anyone is seated; the seats alone otherwise. */
const seats = computed(() => {
  const capacity = Number(props.session.section_capacity) || 0
  const seated = Number(props.session.students_count) || 0
  if (seated > 0 && capacity > 0) return `${seated}/${capacity}`
  if (capacity > 0) {
    return t(countKey(`${KEY}.seats`, capacity, { hundred: true }), { count: capacity })
  }
  return ''
})

/** What the lecture bends, when its run let a rule bend to place it. */
const bendText = computed(() =>
  props.session.bends
    ? t(`${KEY}.marks.bends`, {
        rule: t(`pages.timetableStudio.lab.relax.short.${props.session.bends}`),
      })
    : '',
)

const aria = computed(() =>
  [
    props.session.course_code,
    props.session.course_name,
    t(`${KEY}.types.${component.value}`),
    props.session.section_name,
    `${props.session.start}–${props.session.end}`,
    duration.value,
    weeks.value !== 'every' ? t(`${KEY}.marks.${weeks.value}`) : '',
    props.session.room_name,
    props.session.instructor_name,
    seats.value,
    props.session.is_locked ? t(`${KEY}.marks.locked`) : '',
    props.now ? t(`${KEY}.marks.now`) : '',
    props.conflict ? props.problemTitle || t(`${KEY}.marks.clash`) : '',
    bendText.value,
  ]
    .filter(Boolean)
    .join(' · '),
)
</script>

<style scoped>
.blk {
  --tint: hsl(var(--h) 92% 97%);
  --tint-2: hsl(var(--h) 85% 93%);
  --edge-c: hsl(var(--h) 55% 84%);
  --accent: hsl(var(--h) 70% 50%);
  --ink: hsl(var(--h) 55% 20%);
  --soft: hsl(var(--h) 30% 34%);

  position: relative;
  container-type: size;
  display: flex;
  gap: 8px;
  width: 100%;
  height: 100%;
  min-width: 0;
  padding: 6px 8px;
  padding-inline-start: 11px;
  overflow: hidden;
  border: 1px solid var(--edge-c);
  border-radius: 10px;
  background: linear-gradient(160deg, var(--tint), var(--tint-2));
  color: var(--ink);
  cursor: pointer;
  outline: none;
  user-select: none;
  box-shadow:
    0 1px 2px hsl(var(--h) 40% 30% / 0.08),
    inset 0 1px 0 rgba(255, 255, 255, 0.7);
  transition:
    box-shadow var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease),
    filter var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.blk:hover {
  z-index: 2;
  border-color: hsl(var(--h) 60% 66%);
  box-shadow: 0 10px 22px -12px hsl(var(--h) 60% 30% / 0.6);
  transform: translateY(-1px);
}

.blk:focus-visible {
  z-index: 2;
  box-shadow: 0 0 0 3px hsl(var(--h) 80% 58% / 0.5);
}

.blk.is-movable {
  cursor: grab;
}

.blk.is-movable:active {
  cursor: grabbing;
}

.blk__edge {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 4px;
  background: var(--accent);
}

/* A lab group's edge is dashed: the kind of a lecture reads at a glance. */
.blk.is-lab .blk__edge {
  background: repeating-linear-gradient(180deg, var(--accent) 0 6px, transparent 6px 9px);
}

.blk.is-tutorial .blk__edge {
  background: repeating-linear-gradient(180deg, var(--accent) 0 2px, transparent 2px 5px);
}

.blk__body {
  display: flex;
  flex: 1 1 auto;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.blk__top {
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
  font-size: 0.68rem;
  line-height: 1.35;
}

.blk__code {
  flex: none;
  font-weight: 700;
  letter-spacing: var(--ot-track-wide);
}

.blk__type {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  font-size: 0.6rem;
  font-weight: 600;
  white-space: nowrap;
}

.blk__type i {
  font-size: 0.62rem;
}

.blk.is-theory .blk__type {
  background: color-mix(in srgb, var(--ot-brand-500) 13%, #fff);
  color: var(--ot-brand-700, #4a32cf);
}

.blk.is-lab .blk__type {
  background: #ccfbf1;
  color: #0f766e;
}

.blk.is-tutorial .blk__type {
  background: #fef3c7;
  color: #92400e;
}

.blk__time {
  flex: none;
  font-weight: 600;
  color: var(--soft);
  font-variant-numeric: tabular-nums;
}

.blk__marks {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
  margin-inline-start: auto;
  overflow: hidden;
}

.blk__marks i {
  font-size: 0.72rem;
}

.blk__weeks {
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #0ea5e9 18%, var(--ot-surface));
  color: #075985;
  font-size: 0.6rem;
  font-weight: 600;
  white-space: nowrap;
}

.blk__lock {
  color: #6d28d9;
}

.blk__note {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: #fef3c7;
  color: #92400e;
  font-size: 0.6rem;
  font-weight: 600;
}

.blk__clash {
  color: #e11d48;
}

.blk__new {
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: 0.58rem;
  font-weight: 600;
}

.blk__remove {
  display: grid;
  flex: none;
  place-items: center;
  width: 18px;
  height: 18px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: hsl(var(--h) 60% 88%);
  color: var(--ink);
  font-size: 8px;
  cursor: pointer;
}

.blk__remove:hover {
  background: #fecdd3;
  color: #9f1239;
}

.blk__name {
  display: -webkit-box;
  min-width: 0;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  font-size: 0.8rem;
  font-weight: 600;
  line-height: 1.32;
}

.blk__line,
.blk__meta {
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
  font-size: 0.68rem;
  font-weight: 600;
  line-height: 1.35;
  color: var(--soft);
}

.blk__line > span,
.blk__meta-part {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.blk__line i {
  flex: none;
  font-size: 0.66rem;
  opacity: 0.75;
}

.blk__line small {
  flex: none;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 60% 90% / 0.9);
  font-size: 0.6rem;
  font-weight: 600;
  color: var(--ink);
  white-space: nowrap;
}

.blk__when > span {
  flex: none;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.blk__room > span {
  font-weight: 600;
  color: var(--ink);
}

.blk__seats {
  font-variant-numeric: tabular-nums;
}

/* The one-line summary is for short bars only. */
.blk__meta {
  display: none;
}

.blk__meta-time {
  flex: none;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.blk__meta-part::before {
  content: '·';
  margin-inline-end: 5px;
  opacity: 0.6;
}

/* ---- States --------------------------------------------------------------------- */

/* Placed only by bending a rule: dashed, in the warning's colour, until it is settled. */
.blk.is-bent {
  border: 1.5px dashed var(--ot-warning);
}

.blk__bend {
  color: var(--ot-warning);
}

.blk.is-conflict {
  border-color: #fb7185;
  background: linear-gradient(180deg, #fff1f2, var(--tint));
  box-shadow: inset 0 0 0 1px #fda4af;
}

.blk.is-locked {
  border-style: dashed;
  border-color: color-mix(in srgb, #7c3aed 55%, var(--edge-c));
}

.blk.is-selected {
  z-index: 3;
  border-color: var(--accent);
  box-shadow:
    0 0 0 2px hsl(var(--h) 72% 52% / 0.55),
    0 12px 24px -12px hsl(var(--h) 60% 30% / 0.6);
}

.blk.is-dimmed {
  opacity: 0.28;
  filter: saturate(0.4);
}

.blk.is-lensed {
  box-shadow: 0 0 0 2px hsl(var(--h) 80% 58% / 0.55);
}

.blk.is-lifted {
  opacity: 0.4;
}

.blk.is-fresh:not(.is-conflict) {
  border-color: color-mix(in srgb, var(--ot-violet) 50%, var(--edge-c));
}

.blk.is-now {
  border-color: #e11d48;
  box-shadow:
    0 0 0 2px rgba(225, 29, 72, 0.22),
    0 8px 18px -12px rgba(225, 29, 72, 0.6);
}

.blk__nowtag {
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: #e11d48;
  color: #fff;
  font-size: 0.58rem;
  font-weight: 600;
  white-space: nowrap;
}

/* Every other week: striped, so a pair sharing a time reads as a pair. */
.blk.is-alt:not(.is-conflict) {
  background:
    repeating-linear-gradient(-45deg, hsl(var(--h) 70% 90% / 0.55) 0 5px, transparent 5px 10px),
    var(--tint);
}

/* ---- A block in the calendar (time runs down) --------------------------------------- */

/* The time is on its own line; the top keeps the course and its kind. */
.blk--tall .blk__top .blk__time {
  display: none;
}

/* Lines go from the bottom up as the block gets shorter: who teaches it,
   then the group, then where; the course, its kind and its time stay. */
@container (max-height: 132px) {
  .blk--tall .blk__teacher {
    display: none;
  }
}

@container (max-height: 112px) {
  .blk--tall .blk__group {
    display: none;
  }
}

@container (max-height: 92px) {
  .blk--tall .blk__name {
    -webkit-line-clamp: 1;
    line-clamp: 1;
  }
}

@container (max-height: 72px) {
  .blk--tall .blk__room {
    display: none;
  }
}

@container (max-height: 52px) {
  .blk--tall .blk__name {
    display: none;
  }
}

@container (max-height: 34px) {
  .blk--tall .blk__when {
    display: none;
  }
}

@container (max-width: 120px) {
  .blk--tall .blk__type span,
  .blk--tall .blk__line small {
    display: none;
  }
}

@container (max-width: 92px) {
  .blk__marks .blk__weeks,
  .blk__marks .blk__note,
  .blk__marks .blk__new {
    display: none;
  }
}

/* ---- A bar in a day's or a room's row (time runs across) ------------------------------ */

.blk--wide .blk__body {
  justify-content: center;
}

.blk--wide .blk__name {
  -webkit-line-clamp: 1;
  line-clamp: 1;
}

/* A bar folds its lines into one: when, where, who. */
.blk--wide .blk__line {
  display: none;
}

.blk--wide .blk__meta {
  display: flex;
}

.blk--wide .blk__top .blk__time {
  display: none;
}

@container (max-height: 46px) {
  .blk--wide .blk__name {
    display: none;
  }
}

@container (max-height: 26px) {
  .blk--wide .blk__meta {
    display: none;
  }
}

@container (max-width: 210px) {
  .blk--wide .blk__meta-part:last-child {
    display: none;
  }
}

@container (max-width: 150px) {
  .blk--wide .blk__type span,
  .blk--wide .blk__meta-part {
    display: none;
  }
}

@container (max-width: 96px) {
  .blk--wide .blk__name {
    display: none;
  }
}

/* ---- A chip (a room's or a teacher's whole week): the course alone ----------------------- */

.blk--chip {
  flex-direction: row;
  align-items: center;
  gap: 0;
  padding: 0 2px;
  padding-inline-start: 6px;
  border-width: 0;
  border-radius: 6px;
  box-shadow: inset 0 0 0 1px var(--edge-c);
}

.blk--chip:hover {
  transform: none;
  box-shadow:
    inset 0 0 0 1px hsl(var(--h) 60% 68%),
    0 6px 14px -8px hsl(var(--h) 60% 30% / 0.55);
}

.blk--chip .blk__edge {
  width: 3px;
}

.blk--chip .blk__body {
  justify-content: center;
}

.blk--chip .blk__top {
  flex: 1 1 auto;
  gap: 3px;
  font-size: 0.6rem;
}

.blk--chip.is-conflict {
  box-shadow: inset 0 0 0 1.5px #fb7185;
}

.blk--chip.is-locked {
  outline: 1.5px dashed color-mix(in srgb, #7c3aed 60%, var(--edge-c));
  outline-offset: -1.5px;
}

.blk--chip.is-selected {
  box-shadow:
    inset 0 0 0 1.5px var(--accent),
    0 0 0 2px hsl(var(--h) 72% 52% / 0.45);
}

.blk--chip.is-fresh:not(.is-conflict, .is-selected, .is-now) {
  box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--ot-violet) 70%, var(--edge-c));
}

.blk--chip.is-now {
  box-shadow:
    inset 0 0 0 1.5px #e11d48,
    0 0 0 2px rgba(225, 29, 72, 0.22);
}

.blk--chip .blk__code {
  flex: 0 1 auto;
  min-width: 0;
  overflow: hidden;
  text-overflow: clip;
  white-space: nowrap;
  letter-spacing: 0;
}

.blk--chip .blk__time,
.blk--chip .blk__remove,
.blk--chip .blk__marks .bi-pc-display {
  display: none;
}

/* In a chip the kind is a dot, not a word. */
.blk--chip .blk__type {
  width: 7px;
  height: 7px;
  padding: 0;
}

.blk--chip .blk__type i,
.blk--chip .blk__type span {
  display: none;
}

.blk--chip.is-theory .blk__type {
  background: var(--ot-brand-500);
}

.blk--chip.is-lab .blk__type {
  background: #14b8a6;
}

.blk--chip.is-tutorial .blk__type {
  background: #f59e0b;
}

.blk--chip .blk__marks {
  flex: none;
  gap: 2px;
}

.blk--chip .blk__marks i {
  font-size: 0.6rem;
}

.blk--chip .blk__weeks,
.blk--chip .blk__note,
.blk--chip .blk__new {
  padding: 0 3px;
  font-size: 0.54rem;
}

@container (max-width: 74px) {
  .blk--chip .blk__marks .blk__weeks,
  .blk--chip .blk__marks .blk__note,
  .blk--chip .blk__marks .blk__new {
    display: none;
  }
}

@container (max-width: 46px) {
  .blk--chip {
    padding-inline-start: 4px;
  }

  .blk--chip .blk__code {
    font-size: 0.55rem;
    letter-spacing: var(--ot-track-tight);
  }

  .blk--chip .blk__marks .blk__lock,
  .blk--chip .blk__type {
    display: none;
  }
}

/* ---- A card in a phone's agenda: everything, the time in a column -------------------------- */

.blk--agenda {
  container-type: inline-size;
  height: auto;
  align-items: stretch;
  gap: 12px;
  padding: 10px 12px;
  padding-inline-start: 14px;
  border-radius: 14px;
}

.blk--agenda .blk__edge {
  width: 5px;
}

.blk__clock {
  display: grid;
  flex: none;
  align-content: start;
  justify-items: center;
  gap: 1px;
  min-width: 54px;
  padding-inline-end: 10px;
  border-inline-end: 1px dashed var(--edge-c);
  font-variant-numeric: tabular-nums;
}

.blk__clock b {
  font-size: 0.92rem;
  font-weight: 700;
}

.blk__clock span {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--soft);
}

.blk__clock small {
  margin-top: 4px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 60% 90% / 0.9);
  font-size: 0.6rem;
  font-weight: 600;
  white-space: nowrap;
}

.blk--agenda .blk__body {
  gap: 4px;
}

.blk--agenda .blk__name {
  font-size: 0.9rem;
}

.blk--agenda .blk__when,
.blk--agenda .blk__meta {
  display: none;
}

.blk--agenda .blk__line {
  font-size: 0.74rem;
}

@container (max-width: 300px) {
  .blk--agenda .blk__clock {
    min-width: 46px;
    padding-inline-end: 8px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .blk {
    transition: none;
  }

  .blk:hover {
    transform: none;
  }
}
</style>

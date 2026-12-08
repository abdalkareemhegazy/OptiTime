<template>
  <Teleport to="body">
    <transition name="scrim">
      <div v-if="session" class="ins-scrim" aria-hidden="true" @click="$emit('close')"></div>
    </transition>

    <transition name="drawer">
      <aside
        v-if="session"
        :key="session.id"
        class="ins"
        role="dialog"
        aria-modal="false"
        :aria-label="session.course_code"
        :style="{ '--h': details.hue }"
      >
        <!-- Header -->
        <header class="ins__head">
          <span class="ins__band" aria-hidden="true"></span>
          <div class="ins__title">
            <span class="ins__code">
              {{ session.course_code || '—' }}
              <span v-if="details.sectionType === 'lab'" class="ins__chip">
                {{ t('pages.coordinatorWeeklySchedule.board.lab') }}
              </span>
            </span>
            <h2 class="ins__name">{{ session.course_name || '—' }}</h2>
          </div>
          <button
            type="button"
            class="ins__close"
            :aria-label="t('pages.coordinatorWeeklySchedule.actions.close')"
            @click="$emit('close')"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>

        <div class="ins__body">
          <!-- Facts -->
          <dl class="ins__facts">
            <div class="fact" style="--f: 0">
              <dt>
                <i class="bi bi-calendar-week" aria-hidden="true"></i
                >{{ t('pages.coordinatorWeeklySchedule.inspector.when') }}
              </dt>
              <dd>{{ details.dayLabel }} · {{ session.start }}–{{ session.end }}</dd>
            </div>
            <div class="fact" style="--f: 1">
              <dt>
                <i class="bi bi-collection" aria-hidden="true"></i
                >{{ t('pages.coordinatorWeeklySchedule.details.section') }}
              </dt>
              <dd>
                {{ details.sectionName || '—' }}
                <small v-if="details.sectionCapacity">
                  {{
                    t('pages.coordinatorWeeklySchedule.inspector.capacity', {
                      count: details.sectionCapacity,
                    })
                  }}
                </small>
              </dd>
            </div>
            <div class="fact" style="--f: 2">
              <dt>
                <i class="bi bi-door-open" aria-hidden="true"></i
                >{{ t('pages.coordinatorWeeklySchedule.details.room') }}
              </dt>
              <dd>
                {{ session.room_name || '—' }}
                <small v-if="details.roomCapacity">
                  {{
                    t('pages.coordinatorWeeklySchedule.inspector.capacity', {
                      count: details.roomCapacity,
                    })
                  }}
                </small>
              </dd>
            </div>
            <div class="fact" style="--f: 3">
              <dt>
                <i class="bi bi-person-video3" aria-hidden="true"></i
                >{{ t('pages.coordinatorWeeklySchedule.details.instructor') }}
              </dt>
              <dd>{{ session.instructor_name || '—' }}</dd>
            </div>
          </dl>

          <!-- Conflicts -->
          <section class="ins__section">
            <h3 class="ins__h">
              <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.inspector.conflicts') }}
            </h3>
            <ul v-if="clashes.length || inConflict" class="ins__clashes">
              <li
                v-for="(clash, index) in clashes"
                :key="`${clash.type}-${clash.other.id}-${index}`"
                class="clash"
              >
                <i
                  :class="clash.type === 'room' ? 'bi bi-door-closed' : 'bi bi-person-exclamation'"
                  aria-hidden="true"
                ></i>
                <span>
                  {{
                    t(
                      clash.type === 'room'
                        ? 'pages.coordinatorWeeklySchedule.inspector.roomClash'
                        : 'pages.coordinatorWeeklySchedule.inspector.instructorClash',
                      { course: clash.other.course_code || clash.other.course_name },
                    )
                  }}
                </span>
              </li>
              <li v-if="inConflict && !clashes.length" class="clash">
                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                <span>{{ t('pages.coordinatorWeeklySchedule.inspector.otherConflict') }}</span>
              </li>
            </ul>
            <p v-else class="ins__ok">
              <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.inspector.noConflicts') }}
            </p>
          </section>

          <!-- Move -->
          <section v-if="editable" class="ins__section">
            <h3 class="ins__h">
              <i class="bi bi-arrows-move" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.inspector.moveTitle') }}
            </h3>
            <div class="move">
              <label class="move__field">
                <span>{{ t('pages.coordinatorWeeklySchedule.details.day') }}</span>
                <select v-model="moveDay" class="move__select">
                  <option v-for="day in days" :key="day.value" :value="day.value">
                    {{ day.label }}
                  </option>
                </select>
              </label>
              <label class="move__field">
                <span>{{ t('pages.coordinatorWeeklySchedule.details.time') }}</span>
                <select v-model="moveStart" class="move__select">
                  <option v-for="slot in openSlots" :key="slot.start" :value="slot.start">
                    {{ slot.start }}–{{ endIfMovedTo(slot.start) }}
                  </option>
                </select>
              </label>
              <AppActionButton
                class="move__go"
                :disabled="moveVerdict === 'self' || moveVerdict === 'blocked'"
                icon="bi bi-arrow-right-circle"
                :variant="moveVerdict === 'clash' ? 'danger' : 'primary'"
                @click="$emit('move', { day: moveDay, start: moveStart })"
              >
                {{ t('pages.coordinatorWeeklySchedule.actions.move') }}
              </AppActionButton>
            </div>
            <transition name="fade">
              <p
                v-if="moveVerdict === 'ok' || moveVerdict === 'clash'"
                class="move__verdict"
                :class="`is-${moveVerdict}`"
              >
                <i
                  :class="moveVerdict === 'ok' ? 'bi bi-check-circle-fill' : 'bi bi-x-octagon-fill'"
                  aria-hidden="true"
                ></i>
                {{
                  moveVerdict === 'ok'
                    ? t('pages.coordinatorWeeklySchedule.board.dropOk')
                    : t('pages.coordinatorWeeklySchedule.board.dropClash')
                }}
              </p>
            </transition>
          </section>

          <!-- Focus -->
          <section class="ins__section">
            <h3 class="ins__h">
              <i class="bi bi-bullseye" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.inspector.focus') }}
            </h3>
            <div class="focus">
              <button type="button" class="focus__btn" @click="$emit('focus', 'instructor')">
                <i class="bi bi-person-video3" aria-hidden="true"></i>
                {{ t('pages.coordinatorWeeklySchedule.actions.focusInstructor') }}
              </button>
              <button type="button" class="focus__btn" @click="$emit('focus', 'room')">
                <i class="bi bi-door-open" aria-hidden="true"></i>
                {{ t('pages.coordinatorWeeklySchedule.actions.focusRoom') }}
              </button>
              <button type="button" class="focus__btn" @click="$emit('focus', 'course')">
                <i class="bi bi-journal-bookmark" aria-hidden="true"></i>
                {{ t('pages.coordinatorWeeklySchedule.actions.focusCourse') }}
              </button>
            </div>
          </section>

          <!-- Students -->
          <section class="ins__section">
            <h3 class="ins__h">
              <i class="bi bi-people" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.inspector.students') }}
              <span class="ins__count">{{ students.length }}</span>
            </h3>
            <template v-if="students.length">
              <label class="search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input
                  v-model="query"
                  type="search"
                  :placeholder="t('pages.coordinatorWeeklySchedule.inspector.searchStudents')"
                />
              </label>
              <ul class="students">
                <li
                  v-for="(student, index) in filteredStudents"
                  :key="student.id || index"
                  class="student"
                >
                  <span class="student__avatar" aria-hidden="true">{{
                    initials(student.name)
                  }}</span>
                  <span class="student__text">
                    <b>{{ student.name || '—' }}</b>
                    <small>{{ student.university_number }}</small>
                  </span>
                  <span v-if="student.year_level" class="student__year">{{
                    student.year_level
                  }}</span>
                </li>
              </ul>
            </template>
            <p v-else class="ins__muted">
              {{ t('pages.coordinatorWeeklySchedule.inspector.noStudents') }}
            </p>
          </section>
        </div>
      </aside>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import { initials, toMinutes, toTime } from '@/features/coordinator-schedule/lib/scheduleBoard'

const props = defineProps({
  session: { type: Object, default: null },
  /** { hue, dayLabel, sectionName, sectionType, sectionCapacity, roomCapacity } */
  details: { type: Object, default: () => ({}) },
  clashes: { type: Array, default: () => [] },
  inConflict: { type: Boolean, default: false },
  students: { type: Array, default: () => [] },
  days: { type: Array, default: () => [] },
  slots: { type: Array, default: () => [] },
  editable: { type: Boolean, default: false },
  /** (day, start) => 'ok' | 'clash' | 'blocked' | 'self' */
  predict: { type: Function, default: () => 'ok' },
})

defineEmits(['close', 'move', 'focus'])

const { t } = useI18n()

const openSlots = computed(() => props.slots.filter((slot) => !slot.blocked))

/** How long the lecture being inspected lasts. */
const lectureMinutes = computed(() => {
  const span = toMinutes(props.session?.end) - toMinutes(props.session?.start)
  return Number.isFinite(span) && span > 0 ? span : 0
})

/**
 * Where the lecture would end if it started here. It keeps its length when it
 * moves, so a three-hour lecture offered at 13:00 ends at 16:00 — not at the
 * end of the half-hour step.
 */
function endIfMovedTo(start) {
  const from = toMinutes(start)
  if (!Number.isFinite(from) || !lectureMinutes.value) return start
  return toTime(from + lectureMinutes.value)
}

const moveDay = ref('')
const moveStart = ref('')
const query = ref('')

watch(
  () => props.session,
  (session) => {
    moveDay.value = session?.day ?? ''
    moveStart.value = session?.start ?? ''
    query.value = ''
  },
  { immediate: true },
)

const moveVerdict = computed(() =>
  props.session ? props.predict(moveDay.value, moveStart.value) : 'self',
)

const filteredStudents = computed(() => {
  const needle = query.value.trim().toLowerCase()
  if (!needle) return props.students
  return props.students.filter((student) =>
    [student.name, student.university_number].some((value) =>
      `${value || ''}`.toLowerCase().includes(needle),
    ),
  )
})
</script>

<style scoped>
.ins-scrim {
  display: none;
}

.ins {
  --tint: hsl(var(--h) 92% 97%);
  --accent: hsl(var(--h) 72% 56%);
  --ink: hsl(var(--h) 55% 26%);

  position: fixed;
  top: 12px;
  bottom: 12px;
  inset-inline-end: 12px;
  z-index: 75;
  display: flex;
  flex-direction: column;
  width: min(400px, calc(100vw - 24px));
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
  overflow: hidden;
}

/* ---- Header --------------------------------------------------------------------- */

.ins__head {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 22px 20px 18px;
  background:
    radial-gradient(circle at 90% 0%, hsl(var(--h) 90% 88% / 0.9), transparent 60%), var(--tint);
  border-bottom: 1px solid hsl(var(--h) 60% 88%);
}

.ins__band {
  position: absolute;
  inset-inline-start: 0;
  inset-block: 18px;
  width: 4px;
  border-radius: 0 4px 4px 0;
  background: var(--accent);
}

html[dir='rtl'] .ins__band {
  border-radius: 4px 0 0 4px;
}

.ins__title {
  flex: 1;
  min-width: 0;
}

.ins__code {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  letter-spacing: 0.06em;
  color: var(--ink);
}

.ins__chip {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 70% 90%);
  font-size: 0.6rem;
  text-transform: uppercase;
}

.ins__name {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  line-height: 1.25;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.ins__close {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  border: 1px solid hsl(var(--h) 50% 86%);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    color var(--ot-d-fast) var(--ot-ease);
}

.ins__close:hover {
  transform: rotate(90deg);
  color: var(--ot-text);
}

.ins__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Body ----------------------------------------------------------------------- */

.ins__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.ins__facts {
  display: grid;
  margin: 0;
}

.fact {
  display: grid;
  grid-template-columns: 120px minmax(0, 1fr);
  gap: 10px;
  align-items: baseline;
  padding: 12px 20px;
  border-bottom: 1px solid var(--ot-border-soft);
  animation: rise 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(120ms + var(--f) * 50ms);
}

@keyframes rise {
  0% {
    opacity: 0;
    transform: translateY(8px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.fact dt {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.fact dt i {
  color: var(--accent);
}

.fact dd {
  display: grid;
  gap: 1px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.fact dd small {
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--ot-text-faint);
}

.ins__section {
  display: grid;
  gap: 10px;
  padding: 16px 20px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.ins__h {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.ins__count {
  margin-inline-start: auto;
  min-width: 22px;
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  text-align: center;
  letter-spacing: 0;
}

.ins__clashes {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.clash {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 9px 11px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  color: #9f1239;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.ins__ok {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #047857;
}

.ins__muted {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- Move ---------------------------------------------------------------------- */

.move {
  display: grid;
  grid-template-columns: 1fr 1fr auto;
  align-items: end;
  gap: 8px;
}

.move__field {
  display: grid;
  gap: 4px;
  min-width: 0;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-muted);
}

.move__select {
  height: 40px;
  padding: 0 10px;
  border-radius: 10px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  cursor: pointer;
}

.move__select:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.move__verdict {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.move__verdict.is-ok {
  color: #047857;
}

.move__verdict.is-clash {
  color: #be123c;
}

/* ---- Focus --------------------------------------------------------------------- */

.focus {
  display: grid;
  gap: 6px;
}

.focus__btn {
  display: flex;
  align-items: center;
  gap: 10px;
  height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.focus__btn i {
  color: var(--accent);
}

.focus__btn:hover {
  border-color: hsl(var(--h) 60% 78%);
  background: var(--tint);
  transform: translateX(3px);
}

html[dir='rtl'] .focus__btn:hover {
  transform: translateX(-3px);
}

.focus__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Students ------------------------------------------------------------------- */

.search {
  display: flex;
  align-items: center;
  gap: 8px;
  height: 38px;
  padding: 0 12px;
  border-radius: 10px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.students {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.student {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 2px;
  border-top: 1px solid var(--ot-border-soft);
}

.student:first-child {
  border-top: none;
}

.student__avatar {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--tint);
  color: var(--ink);
  font-size: 0.64rem;
  font-weight: 800;
}

.student__text {
  display: grid;
  flex: 1;
  min-width: 0;
}

.student__text b {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.student__text small {
  font-size: 0.68rem;
  color: var(--ot-text-faint);
}

.student__year {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 7px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.7rem;
  font-weight: 800;
}

/* ---- Motion ---------------------------------------------------------------------- */

.drawer-enter-active {
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-leave-active {
  transition:
    transform var(--ot-d-base) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.drawer-enter-from,
.drawer-leave-to {
  opacity: 0;
  transform: translateX(40px) scale(0.98);
}

html[dir='rtl'] .drawer-enter-from,
html[dir='rtl'] .drawer-leave-to {
  transform: translateX(-40px) scale(0.98);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

.scrim-enter-active,
.scrim-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.scrim-enter-from,
.scrim-leave-to {
  opacity: 0;
}

/* Phones: the drawer becomes a bottom sheet over a scrim. */
@media (max-width: 640px) {
  .ins-scrim {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 74;
    background: rgba(12, 14, 38, 0.4);
  }

  .ins {
    top: auto;
    bottom: 0;
    inset-inline: 0;
    width: 100%;
    max-height: 86dvh;
    border-radius: var(--ot-r-xl) var(--ot-r-xl) 0 0;
  }

  .drawer-enter-from,
  .drawer-leave-to,
  html[dir='rtl'] .drawer-enter-from,
  html[dir='rtl'] .drawer-leave-to {
    transform: translateY(40px);
  }

  .move {
    grid-template-columns: 1fr 1fr;
  }

  .move__go {
    grid-column: 1 / -1;
  }
}
</style>

<template>
  <section class="up" :class="{ 'is-open': open, 'is-done': ready && !rows.length }">
    <button
      type="button"
      class="up__head"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="bodyId"
      @click="$emit('update:open', !open)"
    >
      <span class="up__icon" aria-hidden="true">
        <i :class="ready && !rows.length ? 'bi bi-check2-all' : 'bi bi-inboxes'"></i>
      </span>
      <span class="up__titles">
        <b>{{ t(`${KEY}.title`) }}</b>
        <small>{{ summary }}</small>
      </span>
      <span v-if="ready && meetingsLeft" class="up__count">{{ meetingsLeft }}</span>
      <i
        class="up__chev"
        :class="open ? 'bi bi-chevron-up' : 'bi bi-chevron-down'"
        aria-hidden="true"
      ></i>
    </button>

    <div v-show="open" :id="bodyId" class="up__body">
      <div v-if="ready && rows.length" class="up__tools">
        <label class="up__search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input v-model="query" type="search" :placeholder="t(`${KEY}.search`)" />
        </label>
        <div class="up__seg" role="group" :aria-label="t(`${KEY}.kind`)">
          <button
            v-for="kind in KINDS"
            :key="kind"
            type="button"
            class="up__seg-btn"
            :class="{ 'is-on': kindFilter === kind }"
            :aria-pressed="kindFilter === kind ? 'true' : 'false'"
            @click="kindFilter = kind"
          >
            {{ t(`${KEY}.kinds.${kind}`) }}
          </button>
        </div>
      </div>

      <p v-if="state === 'loading'" class="up__note" role="status">
        <span class="up__spinner" aria-hidden="true"></span>
        {{ t(`${KEY}.loading`) }}
      </p>
      <p v-else-if="state === 'failed'" class="up__note is-bad" role="alert">
        <i class="bi bi-cloud-slash" aria-hidden="true"></i>
        {{ t(`${KEY}.failed`) }}
        <button type="button" class="up__retry" @click="$emit('retry')">
          <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>{{ t(`${KEY}.retry`) }}
        </button>
      </p>
      <p v-else-if="ready && !rows.length" class="up__note is-good">
        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
        {{ t(`${KEY}.allPlaced`) }}
      </p>
      <p v-else-if="ready && !shown.length" class="up__note">{{ t(`${KEY}.noMatch`) }}</p>

      <ul v-if="ready && shown.length" class="up__list">
        <li
          v-for="(row, index) in shown"
          :key="row.section_instructor_id"
          class="sec"
          :style="{ '--h': hueOf(row), '--i': index }"
        >
          <div class="sec__head">
            <span class="sec__code" dir="ltr">{{ row.course_code }}</span>
            <b class="sec__name">{{ courseName(row) }}</b>
            <span v-if="kindOf(row) !== 'theory'" class="sec__chip">
              {{ t(`${KEY}.kinds.${kindOf(row)}`) }}
            </span>
          </div>
          <div class="sec__meta">
            <span>
              <i class="bi bi-people" aria-hidden="true"></i>
              {{ sectionLabel(row) }}
            </span>
            <span v-if="teachersOf(row)">
              <i class="bi bi-person-video3" aria-hidden="true"></i>
              {{ teachersOf(row) }}
            </span>
            <span v-if="row.capacity">
              <i class="bi bi-person-check" aria-hidden="true"></i>
              {{ t(countKey(`${KEY}.seats`, row.capacity), { count: row.capacity }) }}
            </span>
          </div>
          <div class="sec__meetings">
            <button
              v-for="(minutes, at) in row.missing"
              :key="`${row.section_instructor_id}-${at}`"
              type="button"
              class="meet"
              :draggable="canPlace ? 'true' : 'false'"
              :disabled="!canPlace"
              :title="t(`${KEY}.meetingHint`)"
              @click="$emit('place', meetingOf(row, minutes, at))"
              @dragstart="onDragStart(row, minutes, at, $event)"
              @dragend="$emit('drag', null)"
            >
              <i class="bi bi-grip-vertical meet__grip" aria-hidden="true"></i>
              <span>{{ durationLabel(minutes, t) }}</span>
              <i class="bi bi-box-arrow-in-down meet__go" aria-hidden="true"></i>
            </button>
          </div>
          <!-- Where a run that let a rule bend put it (Phase 6, step 7): there
               once whatever forced the bend is settled. -->
          <div
            v-for="(proposal, p) in proposalsOf(row)"
            :key="`proposal-${p}`"
            class="sec__proposal"
          >
            <i :class="RULE_ICONS[proposal.rule] || 'bi bi-sliders'" aria-hidden="true"></i>
            <span class="sec__proposal-text">
              <span
                >{{
                  t(`${KEY}.proposal`, {
                    day: dayName(proposal.day),
                    room: roomName(proposal.room_id),
                  })
                }}
                <bdi dir="ltr">{{ proposal.start }}–{{ proposal.end }}</bdi></span
              >
              <small>{{
                t(`${KEY}.proposalBends`, {
                  rule: t(`pages.timetableStudio.lab.relax.short.${proposal.rule}`),
                })
              }}</small>
            </span>
            <button
              type="button"
              class="sec__proposal-go"
              :disabled="!canPlace"
              @click="emit('place-proposal', proposal)"
            >
              {{ t(`${KEY}.placeThere`) }}
            </button>
          </div>
        </li>
      </ul>

      <p v-if="ready && rows.length && canPlace" class="up__hint">
        <i class="bi bi-hand-index" aria-hidden="true"></i>
        {{ t(`${KEY}.hint`) }}
      </p>
    </div>
  </section>
</template>

<script setup>
/**
 * What the week still lacks (Phase 6, step 6): the term's sections in the
 * board's scope whose meetings are not all on the board yet — each with the
 * length of every meeting still missing. A meeting is dragged onto the week
 * below, where it takes a free room that fits, or chosen to set its day, time
 * and room in the add-lecture dialog (the only way on a phone, where nothing
 * is dragged).
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { courseHue, durationLabel } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { RULE_ICONS } from '@/features/coordinator-schedule/lib/relaxRules'
import { countKey } from '@/lib/countKey'

const KEY = 'pages.coordinatorWeeklySchedule.unplaced'
const KINDS = ['all', 'theory', 'lab']

const props = defineProps({
  /** The sections with meetings still missing: requirements rows with `missing` minutes. */
  rows: { type: Array, default: () => [] },
  /** 'idle' | 'loading' | 'ready' | 'failed' */
  state: { type: String, default: 'idle' },
  open: { type: Boolean, default: false },
  /** Meetings can be placed: the week on the board can change. */
  canPlace: { type: Boolean, default: false },
  /**
   * Lectures an accepted run placed only by bending a rule (Phase 6, step 7),
   * with where it put them: [{ section_instructor_id, day, start, end, room_id, rule }]
   */
  proposals: { type: Array, default: () => [] },
  dayName: { type: Function, default: (day) => day },
  roomName: { type: Function, default: (id) => id },
})

const emit = defineEmits(['update:open', 'drag', 'place', 'retry', 'place-proposal'])

const { t, locale } = useI18n()
const bodyId = `unplaced-${Math.random().toString(36).slice(2, 8)}`
const query = ref('')
const kindFilter = ref('all')

const ready = computed(() => props.state === 'ready')
const meetingsLeft = computed(() =>
  props.rows.reduce((sum, row) => sum + (row.missing?.length ?? 0), 0),
)

const summary = computed(() => {
  if (props.state === 'loading') return t(`${KEY}.loading`)
  if (props.state === 'failed') return t(`${KEY}.failedShort`)
  if (!ready.value) return t(`${KEY}.closedHint`)
  if (!props.rows.length) return t(`${KEY}.allPlaced`)
  return t(`${KEY}.summary`, {
    meetings: t(countKey(`${KEY}.meetings`, meetingsLeft.value), { count: meetingsLeft.value }),
    sections: t(countKey(`${KEY}.sections`, props.rows.length), { count: props.rows.length }),
  })
})

function courseName(row) {
  const ar = `${row.course_name_ar || ''}`.trim()
  const en = `${row.course_name_en || ''}`.trim()
  return locale.value === 'ar' ? ar || en : en || ar
}

/** A lab, a tutorial, or the course's theory. */
function kindOf(row) {
  if (row.component === 'tutorial') return 'tutorial'
  return row.requires_lab || row.component === 'lab' ? 'lab' : 'theory'
}

function sectionLabel(row) {
  const name = `${row.section_number || row.section_name || ''}`.trim()
  return t(`${KEY}.section`, { name: name || '—' })
}

/** Who teaches it, its primary teacher first. */
function teachersOf(row) {
  const people = Array.isArray(row.teachers) ? [...row.teachers] : []
  people.sort((a, b) => Number(b.role === 'primary') - Number(a.role === 'primary'))
  return people
    .map((person) => {
      const ar = `${person.name || ''}`.trim()
      const en = `${person.name_en || ''}`.trim()
      return locale.value === 'ar' ? ar || en : en || ar
    })
    .filter(Boolean)
    .join(locale.value === 'ar' ? '، ' : ', ')
}

function hueOf(row) {
  return courseHue(row.course_code || row.course_id)
}

const shown = computed(() => {
  const needle = query.value.trim().toLowerCase()
  return props.rows.filter((row) => {
    const kind = kindOf(row)
    if (kindFilter.value === 'lab' && kind !== 'lab') return false
    if (kindFilter.value === 'theory' && kind === 'lab') return false
    if (!needle) return true
    return [row.course_code, courseName(row), sectionLabel(row), teachersOf(row)].some((value) =>
      `${value || ''}`.toLowerCase().includes(needle),
    )
  })
})

/** The places a relaxed run found for a section's missing meetings, as many as are missing. */
function proposalsOf(row) {
  return props.proposals
    .filter((proposal) => proposal.section_instructor_id === row.section_instructor_id)
    .slice(0, row.missing?.length ?? 0)
}

/** One missing meeting, as the board places it. */
function meetingOf(row, minutes, at) {
  return {
    key: `${row.section_instructor_id}|${at}`,
    sectionInstructorId: `${row.section_instructor_id}`,
    sectionId: `${row.section_id}`,
    courseId: `${row.course_id}`,
    offeringId: `${row.course_offering_id}`,
    instructorId: `${row.instructor_id}`,
    minutes: Number(minutes) || 0,
    requiresLab: kindOf(row) === 'lab',
    capacity: Number(row.capacity) || 0,
    courseCode: `${row.course_code || ''}`,
    courseName: courseName(row),
    sectionName: sectionLabel(row),
  }
}

function onDragStart(row, minutes, at, event) {
  if (!props.canPlace) {
    event.preventDefault()
    return
  }
  const meeting = meetingOf(row, minutes, at)
  event.dataTransfer.effectAllowed = 'copy'
  // Firefox only starts a drag when some data is set.
  event.dataTransfer.setData('text/plain', meeting.key)
  emit('drag', meeting)
}
</script>

<style scoped>
.up {
  display: grid;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background:
    linear-gradient(120deg, color-mix(in srgb, #0ea5e9 7%, transparent), transparent 55%),
    var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.up.is-done {
  background:
    linear-gradient(120deg, color-mix(in srgb, var(--ot-emerald) 8%, transparent), transparent 55%),
    var(--ot-surface);
}

.up__head {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 12px 14px;
  border: 0;
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.up__head:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.up__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: color-mix(in srgb, #0ea5e9 14%, var(--ot-surface));
  color: #0369a1;
  font-size: 17px;
}

.up.is-done .up__icon {
  background: color-mix(in srgb, var(--ot-emerald) 16%, var(--ot-surface));
  color: #047857;
}

.up__titles {
  display: grid;
  gap: 2px;
  flex: 1 1 auto;
  min-width: 0;
}

.up__titles b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.up__titles small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.up__count {
  flex: none;
  min-width: 26px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: #0ea5e9;
  color: #fff;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: center;
}

.up__chev {
  flex: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

.up__body {
  display: grid;
  gap: 10px;
  padding: 0 14px 14px;
}

.up__tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.up__search {
  display: flex;
  flex: 1 1 220px;
  align-items: center;
  gap: 8px;
  height: 36px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.up__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.up__search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.up__seg {
  display: flex;
  gap: 3px;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.up__seg-btn {
  height: 28px;
  padding: 0 12px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
  cursor: pointer;
}

.up__seg-btn.is-on {
  background: var(--ot-surface);
  color: #0369a1;
  box-shadow: 0 2px 8px -3px rgba(3, 105, 161, 0.35);
}

.up__seg-btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.up__note {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.up__note.is-bad {
  background: #fff1f2;
  color: #9f1239;
}

.up__note.is-good {
  background: color-mix(in srgb, var(--ot-emerald) 10%, var(--ot-surface));
  color: #065f46;
}

.up__retry {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 28px;
  padding: 0 10px;
  border: 1px solid currentColor;
  border-radius: 8px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: inherit;
  cursor: pointer;
}

.up__spinner {
  width: 14px;
  height: 14px;
  border: 2px solid color-mix(in srgb, #0ea5e9 30%, transparent);
  border-top-color: #0ea5e9;
  border-radius: 50%;
  animation: ot-spin 0.8s linear infinite;
}

.up__list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 8px;
  max-height: 360px;
  margin: 0;
  padding: 2px;
  overflow-y: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.sec {
  --tint: hsl(var(--h) 92% 97%);
  --edge: hsl(var(--h) 62% 86%);
  --ink: hsl(var(--h) 55% 24%);

  display: grid;
  gap: 6px;
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid var(--edge);
  border-radius: 13px;
  background: var(--tint);
  color: var(--ink);
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
  animation-delay: min(calc(var(--i) * 35ms), 350ms);
}

.sec__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 6px;
  min-width: 0;
}

.sec__code {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  letter-spacing: var(--ot-track-wide);
}

.sec__name {
  flex: 1 1 140px;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
  overflow-wrap: anywhere;
}

.sec__chip {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 70% 89%);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.sec__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: hsl(var(--h) 38% 34%);
}

.sec__meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.sec__proposal {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  gap: 8px;
  align-items: center;
  padding: 6px 8px;
  border: 1px dashed color-mix(in srgb, var(--ot-warning) 60%, var(--ot-border));
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-warning) 7%, var(--ot-surface));
}

.sec__proposal > i {
  color: var(--ot-warning);
}

.sec__proposal-text {
  display: grid;
  gap: 1px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.sec__proposal-text small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sec__proposal-go {
  min-height: 30px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.sec__proposal-go:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.sec__proposal-go:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sec__meetings {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.meet {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 10px;
  border: 1.5px dashed hsl(var(--h) 55% 70%);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ink);
  cursor: grab;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.meet:hover:not(:disabled) {
  transform: translateY(-1px);
  border-style: solid;
  box-shadow: 0 8px 16px -10px hsl(var(--h) 60% 35% / 0.6);
}

.meet:active:not(:disabled) {
  cursor: grabbing;
}

.meet:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px hsl(var(--h) 80% 60% / 0.45);
}

.meet:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.meet__grip {
  opacity: 0.55;
}

.meet__go {
  font-size: 12px;
  opacity: 0.7;
}

.up__hint {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

@media (max-width: 640px) {
  .up__list {
    grid-template-columns: minmax(0, 1fr);
    max-height: 420px;
  }

  .up__seg {
    flex: 1 1 100%;
  }

  .up__seg-btn {
    flex: 1 1 0;
  }

  .meet__grip {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sec {
    animation: none;
  }

  .up__spinner {
    animation-duration: 2s;
  }
}
</style>

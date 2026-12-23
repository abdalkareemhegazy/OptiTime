<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div v-if="event || day" class="cd" @keydown.esc.stop="$emit('close')" @keydown.tab="trapTab">
        <div class="cd__scrim" aria-hidden="true" @click="$emit('close')"></div>

        <aside
          ref="panelEl"
          class="cd__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
          :style="{ '--tone': tone }"
        >
          <header class="cd__head">
            <span class="cd__glow" aria-hidden="true"></span>
            <div class="cd__head-row">
              <span class="cd__badge" aria-hidden="true">
                <i :class="event ? event.look.icon : 'bi bi-calendar-day'"></i>
              </span>
              <div class="cd__titles">
                <p class="cd__eyebrow">
                  {{ event ? kindLabel(event, t, locale) : t(`${KEY}.day`) }}
                </p>
                <h2 :id="titleId" class="cd__title">
                  {{ event ? localText(event, 'title') : sayDay(day, locale) }}
                </h2>
                <p v-if="event" class="cd__when">
                  <i class="bi bi-clock" aria-hidden="true"></i>
                  {{ whenLong(event) }}
                </p>
              </div>
              <button
                type="button"
                class="cd__close"
                :aria-label="t(`${KEY}.close`)"
                @click="$emit('close')"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="cd__body">
            <!-- One event -->
            <template v-if="event">
              <p v-if="notice" class="cd__notice" :class="`is-${notice.tone}`">
                <i :class="notice.icon" aria-hidden="true"></i>
                {{ notice.text }}
              </p>

              <dl class="cd__facts">
                <div v-for="fact in facts" :key="fact.label" class="cd__fact">
                  <dt>{{ fact.label }}</dt>
                  <dd>{{ fact.value }}</dd>
                </div>
              </dl>

              <div v-if="links.length" class="cd__links">
                <RouterLink
                  v-for="link in links"
                  :key="link.label"
                  class="cd__link"
                  :to="link.to"
                  @click="$emit('close')"
                >
                  <i :class="link.icon" aria-hidden="true"></i>
                  {{ link.label }}
                  <i class="bi bi-arrow-left-short cd__arrow" aria-hidden="true"></i>
                </RouterLink>
              </div>
            </template>

            <!-- A day, and all it holds -->
            <template v-else>
              <div v-if="dayChips.length" class="cd__chips">
                <span
                  v-for="chip in dayChips"
                  :key="chip.text"
                  class="cd__chip"
                  :class="`is-${chip.tone}`"
                >
                  <i :class="chip.icon" aria-hidden="true"></i>
                  {{ chip.text }}
                </span>
              </div>
              <ul v-if="dayEvents.length" class="cd__list">
                <li v-for="item in dayEvents" :key="item.id">
                  <button
                    type="button"
                    class="cd__item"
                    :class="{ 'is-cancelled': item.details.cancelled }"
                    :style="{ '--tone': item.look.tone }"
                    @click="$emit('open', item)"
                  >
                    <span class="cd__item-icon" aria-hidden="true"
                      ><i :class="item.look.icon"></i
                    ></span>
                    <span class="cd__item-text">
                      <strong>{{ localText(item, 'title') }}</strong>
                      <small>{{ kindLabel(item, t, locale) }} · {{ sayWhen(item, locale) }}</small>
                    </span>
                    <i class="bi bi-chevron-left cd__item-chev" aria-hidden="true"></i>
                  </button>
                </li>
              </ul>
              <p v-else class="cd__empty">{{ t(`${KEY}.nothing`) }}</p>
            </template>
          </div>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  dayCountKey,
  daysFrom,
  kindLabel,
  sayDay,
  sayWhen,
  teachingWeek,
} from '@/features/academic-calendar/lib/calendarEvents'
import { describeCriteria } from '@/features/semesters/lib/priorityGroups'
import { sayMoment } from '@/features/semesters/lib/windows'
import { useAuthStore } from '@/store/auth.store'
import { usePanelFocus } from '@/lib/usePanelFocus'
import { localName, localText } from '@/lib/names'
import { toYmd } from '@/lib/clock'

const KEY = 'pages.academicCalendar.details'
const SM = 'pages.semestersManagement'

const props = defineProps({
  event: { type: Object, default: null },
  day: { type: String, default: '' },
  dayEvents: { type: Array, default: () => [] },
  terms: { type: Array, default: () => [] },
  viewer: { type: Object, required: true },
})

defineEmits(['close', 'open'])

const { t, locale } = useI18n()
const auth = useAuthStore()
const titleId = `cd-${Math.random().toString(36).slice(2, 8)}`
const panelEl = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.event || props.day)

const tone = computed(() => props.event?.look.tone ?? '#0f766e')

/** «Tuesday 20 October, 08:00–10:00» for where a lecture moved to or from. */
function placeOf(place) {
  // The range is isolated, so Arabic text does not show it end first.
  const time = place?.from && place?.to ? `⁦${place.from}–${place.to}⁩` : ''
  const day = sayDay(place?.date, locale.value)
  return time ? `${day}${locale.value === 'en' ? ',' : '،'} ${time}` : day
}

function termName(event) {
  return localName(event.semester)
}

/** Days, with how many; moments in full; a lecture's day and hours. */
function whenLong(event) {
  if (event.timing === 'clock') {
    return `${sayDay(event.first, locale.value)} · ${event.from}–${event.to}`
  }
  if (event.timing === 'moment') {
    return event.starts_at === event.ends_at
      ? sayMoment(event.starts_at, locale.value)
      : `${sayMoment(event.starts_at, locale.value)} — ${sayMoment(event.ends_at, locale.value)}`
  }
  const length = daysFrom(event.first, event.last) + 1
  const span =
    event.first === event.last
      ? sayDay(event.first, locale.value)
      : `${sayDay(event.first, locale.value)} — ${sayDay(event.last, locale.value)}`
  return length > 1 ? `${span} · ${t(dayCountKey(`${KEY}.days`, length), { count: length })}` : span
}

/** "…today", "…tomorrow" or "…in N days", each in its own words. */
function inDays(key, count) {
  if (count === 0) return t(`${KEY}.${key}Today`)
  if (count === 1) return t(`${KEY}.${key}Tomorrow`)
  return t(dayCountKey(`${KEY}.${key}`, count), { count })
}

/** A line about where the event stands relative to today. */
const notice = computed(() => {
  const event = props.event
  if (!event) return null
  const d = event.details
  const today = toYmd()
  // Moved to another date by the coordinator: where it went (Phase 6, step 9).
  if (event.kind === 'lecture' && d.rescheduled) {
    return {
      tone: 'info',
      icon: 'bi bi-calendar-event',
      text: d.moved_to
        ? t(`${KEY}.rescheduled`, { when: placeOf(d.moved_to) })
        : t(`${KEY}.rescheduledAway`),
    }
  }
  if (event.kind === 'lecture' && d.cancelled && d.by_coordinator) {
    return { tone: 'danger', icon: 'bi bi-x-octagon', text: t(`${KEY}.cancelledCoordinator`) }
  }
  if (event.kind === 'lecture' && d.cancelled) {
    // Called off by an approved apology, or because its room failed that day.
    return {
      tone: 'danger',
      icon: 'bi bi-x-octagon',
      text: t(`${KEY}.${d.room_problem ? 'cancelledRoom' : 'cancelled'}`),
    }
  }
  if (event.kind === 'lecture' && d.moved) {
    return {
      tone: 'info',
      icon: 'bi bi-arrow-left-right',
      text: t(`${KEY}.moved`, { room: locale.value === 'ar' ? d.moved_from_ar : d.moved_from_en }),
    }
  }
  if (event.kind === 'lecture' && d.makeup) {
    return { tone: 'info', icon: 'bi bi-arrow-repeat', text: t(`${KEY}.makeup`) }
  }
  // Moved here from another date: where it came from.
  if (event.kind === 'lecture' && d.moved_in) {
    return {
      tone: 'info',
      icon: 'bi bi-calendar-event',
      text: d.moved_from
        ? t(`${KEY}.movedIn`, { when: placeOf(d.moved_from) })
        : t(`${KEY}.movedInAway`),
    }
  }
  if (event.kind === 'booking') {
    return d.pending
      ? { tone: 'warn', icon: 'bi bi-hourglass-split', text: t(`${KEY}.bookingWaiting`) }
      : { tone: 'ok', icon: 'bi bi-check2-circle', text: t(`${KEY}.bookingHeld`) }
  }
  if (event.kind === 'window') {
    if (d.state === 'open') {
      const left = Math.max(0, daysFrom(today, event.last))
      return { tone: 'ok', icon: 'bi bi-unlock', text: inDays('openUntil', left) }
    }
    if (d.state === 'upcoming') {
      return {
        tone: 'info',
        icon: 'bi bi-hourglass-top',
        text: inDays('opensIn', Math.max(0, daysFrom(today, event.first))),
      }
    }
    if (d.state === 'suspended')
      return { tone: 'muted', icon: 'bi bi-pause-circle', text: t(`${KEY}.suspended`) }
    return { tone: 'muted', icon: 'bi bi-lock', text: t(`${KEY}.closed`) }
  }
  if (event.kind === 'exam_period') {
    return d.suspends_classes
      ? { tone: 'warn', icon: 'bi bi-pause-circle', text: t(`${KEY}.examsPause`) }
      : { tone: 'muted', icon: 'bi bi-easel', text: t(`${KEY}.examsGoOn`) }
  }
  if (event.kind === 'holiday') {
    return d.affects_classes
      ? { tone: 'warn', icon: 'bi bi-sun', text: t(`${KEY}.noClasses`) }
      : { tone: 'muted', icon: 'bi bi-easel', text: t(`${KEY}.classesGoOn`) }
  }
  if (event.kind === 'registration_turn' && event.type === 'mine' && d.fitted === false) {
    return { tone: 'info', icon: 'bi bi-info-circle', text: t(`${KEY}.lastTurn`) }
  }
  return null
})

const facts = computed(() => {
  const event = props.event
  if (!event) return []
  const d = event.details
  const rows = []
  const add = (label, value) => value && rows.push({ label: t(`${KEY}.facts.${label}`), value })
  add('term', termName(event))
  if (event.kind === 'exam_period') add('kind', t(`${SM}.editor.periods.types.${event.type}`))
  if (event.kind === 'holiday') {
    add('category', t(`${SM}.holidays.categories.${event.type}`))
    add(
      'stops',
      ['classes', 'exams', 'staff']
        .filter((what) => d[`affects_${what}`])
        .map((what) => t(`${KEY}.stops.${what}`))
        .join(locale.value === 'ar' ? '، ' : ', ') || t(`${KEY}.stops.nothing`),
    )
  }
  if (event.kind === 'window') {
    add('work', kindLabel(event, t, locale.value))
    add('state', t(`${SM}.windows.state.${d.state}`))
    if (d.holding) add('applied', t(`${SM}.windows.applied.${d.holding}`))
    add('notes', d.notes)
  }
  if (event.kind === 'registration_turn') {
    add('group', locale.value === 'ar' ? d.group_name_ar : d.group_name_en)
    if (event.type === 'group') {
      const c = d.criteria ?? {}
      add(
        'who',
        describeCriteria(
          {
            expected_graduation: c.expected_graduation === true,
            max_remaining_hours: c.max_remaining_hours ?? 18,
            levels: Array.isArray(c.levels) ? c.levels : [],
            min_completed_hours: c.min_completed_hours ?? '',
          },
          t,
          `${SM}.turns`,
          locale.value,
        ),
      )
    }
  }
  if (event.kind === 'lecture') {
    add('course', d.course_code)
    add('section', d.section)
    add('room', locale.value === 'ar' ? d.room_ar : d.room_en)
    add('teacher', d.teacher)
    // What an approved resource request brings: "Laptop × 10".
    add(
      'equipment',
      (d.equipment ?? [])
        .map((item) => {
          const name =
            locale.value === 'ar' ? item.name_ar || item.name_en : item.name_en || item.name_ar
          return item.count ? `${name} × ${item.count}` : name
        })
        .join(locale.value === 'ar' ? '، ' : ', '),
    )
  }
  if (event.kind === 'booking') {
    add('room', locale.value === 'ar' ? d.room_ar : d.room_en)
    add('purpose', t(`pages.roomBookings.purposes.${event.type}`))
    add('reference', d.reference)
  }
  return rows
})

function can(permission) {
  return auth.hasPermission?.(permission) === true
}

/** Where to act on the event, for whoever may. */
const links = computed(() => {
  const event = props.event
  if (!event) return []
  const semester = event.semester?.id
  const keeper = props.viewer.keeper
  const edit = props.viewer.can ?? {}
  const to = (panel) => ({
    name: 'semesters-management',
    query: { ...(semester ? { semester } : {}), panel },
  })
  const out = []
  if (keeper && semester && (event.kind === 'exam_period' || event.kind === 'milestone')) {
    out.push({
      to: to('edit'),
      icon: 'bi bi-calendar-range',
      label: t(`${KEY}.links.${edit.semesters ? 'editTerm' : 'viewTerm'}`),
    })
  }
  if (keeper && semester && event.kind === 'window') {
    out.push({
      to: to('windows'),
      icon: 'bi bi-clock-history',
      label: t(`${KEY}.links.${edit.windows ? 'editWindows' : 'viewWindows'}`),
    })
  }
  if (keeper && semester && event.kind === 'registration_turn' && event.type === 'group') {
    out.push({
      to: to('turns'),
      icon: 'bi bi-sort-numeric-down',
      label: t(`${KEY}.links.${edit.turns ? 'editTurns' : 'viewTurns'}`),
    })
  }
  if (keeper && event.kind === 'holiday') {
    out.push({
      to: to('holidays'),
      icon: 'bi bi-sun',
      label: t(`${KEY}.links.${edit.holidays ? 'editHolidays' : 'viewHolidays'}`),
    })
  }
  if (event.kind === 'lecture' || (event.kind === 'registration_turn' && event.type === 'mine')) {
    if (can('instructor.schedule.view') && event.kind === 'lecture') {
      out.push({
        to: { name: 'instructor-weekly-schedule' },
        icon: 'bi bi-calendar-week',
        label: t(`${KEY}.links.myWeek`),
      })
    } else if (can('student.schedule.view')) {
      out.push({
        to: { name: 'student-weekly-schedule' },
        icon: 'bi bi-calendar-check',
        label: t(`${KEY}.links.myWeek`),
      })
    }
  }
  // The calendar holds one's own bookings: they open on one's own page.
  if (event.kind === 'booking' && can('room_reservations.create')) {
    out.push({
      to: { name: 'my-room-bookings', query: { booking: event.details.booking_id } },
      icon: 'bi bi-door-open',
      label: t(`${KEY}.links.myBooking`),
    })
  }
  return out
})

/** What the day is in the term. */
const dayChips = computed(() => {
  if (!props.day) return []
  const chips = []
  const term = props.terms.find((row) => row.start_date <= props.day && row.end_date >= props.day)
  const week = term ? teachingWeek(props.day, term) : null
  if (term && week) {
    chips.push({
      tone: 'teal',
      icon: 'bi bi-easel',
      text: t(`${KEY}.teachingWeek`, {
        week,
        term: (locale.value === 'ar' ? term.name_ar : term.name_en) || term.code,
      }),
    })
  } else if (term) {
    chips.push({
      tone: 'muted',
      icon: 'bi bi-calendar-range',
      text: (locale.value === 'ar' ? term.name_ar : term.name_en) || term.code,
    })
  }
  const off = props.dayEvents.find((e) => e.kind === 'holiday' && e.details.affects_classes)
  if (off) chips.push({ tone: 'warn', icon: 'bi bi-sun', text: t(`${KEY}.noClassesShort`) })
  const pause = props.dayEvents.find((e) => e.kind === 'exam_period' && e.details.suspends_classes)
  if (pause && !off)
    chips.push({ tone: 'amber', icon: 'bi bi-pause-circle', text: t(`${KEY}.examsPauseShort`) })
  return chips
})
</script>

<style scoped>
.cd {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.cd__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 40%, transparent);
  backdrop-filter: blur(3px);
}

.cd__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(440px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

.cd__head {
  position: relative;
  flex: none;
  padding: 20px 20px 16px;
  overflow: hidden;
  background: linear-gradient(
    135deg,
    color-mix(in srgb, var(--tone) 8%, #fff),
    color-mix(in srgb, var(--tone) 20%, #fff)
  );
  border-bottom: 1px solid var(--ot-border-soft);
}

.cd__glow {
  position: absolute;
  inset-block-start: -80px;
  inset-inline-end: -50px;
  width: 220px;
  height: 220px;
  border-radius: 50%;
  background: radial-gradient(
    circle,
    color-mix(in srgb, var(--tone) 30%, transparent),
    transparent 68%
  );
  filter: blur(6px);
  animation: ot-drift 10s var(--ot-ease-in-out) infinite;
  pointer-events: none;
}

.cd__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.cd__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(145deg, color-mix(in srgb, var(--tone) 55%, #fff), var(--tone));
  box-shadow: 0 8px 18px color-mix(in srgb, var(--tone) 30%, transparent);
  color: #fff;
  font-size: 18px;
}

.cd__titles {
  flex: 1;
  min-width: 0;
}

.cd__eyebrow {
  margin: 0 0 2px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: color-mix(in srgb, var(--tone) 80%, #000);
}

.cd__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.cd__when {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 6px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.cd__when i {
  margin-top: 2px;
}

.cd__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 65%, transparent);
  color: var(--ot-text);
  cursor: pointer;
  transition: transform var(--ot-d-fast) var(--ot-ease-spring);
}

.cd__close:hover {
  transform: rotate(90deg);
}

.cd__close:focus-visible,
.cd__link:focus-visible,
.cd__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cd__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  display: grid;
  grid-auto-rows: max-content;
  gap: 12px;
  padding: 16px 20px 22px;
}

.cd__notice {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.cd__notice i {
  margin-top: 2px;
}

.cd__notice.is-ok {
  background: color-mix(in srgb, #059669 12%, transparent);
  color: #065f46;
}

.cd__notice.is-info {
  background: color-mix(in srgb, #0284c7 11%, transparent);
  color: #075985;
}

.cd__notice.is-warn {
  background: color-mix(in srgb, #d97706 13%, transparent);
  color: #92400e;
}

.cd__notice.is-danger {
  background: color-mix(in srgb, #e11d48 11%, transparent);
  color: #9f1239;
}

.cd__notice.is-muted {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.cd__facts {
  display: grid;
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
}

.cd__fact {
  display: grid;
  grid-template-columns: 120px minmax(0, 1fr);
  gap: 10px;
  padding: 9px 0;
  border-bottom: 1px solid var(--ot-border-soft);
}

.cd__fact dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cd__fact dd {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.cd__links {
  display: grid;
  gap: 6px;
}

.cd__link {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, var(--tone) 30%, var(--ot-border-soft));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 6%, var(--ot-surface));
  color: color-mix(in srgb, var(--tone) 80%, #000);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  text-decoration: none;
  transition: transform var(--ot-d-fast) var(--ot-ease-spring);
}

.cd__link:hover {
  transform: translateY(-1px);
}

.cd__arrow {
  margin-inline-start: auto;
  font-size: 16px;
}

html[dir='ltr'] .cd__arrow,
html[dir='ltr'] .cd__item-chev {
  transform: scaleX(-1);
}

.cd__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cd__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cd__chip.is-teal {
  background: color-mix(in srgb, #0d9488 13%, transparent);
  color: #115e59;
}

.cd__chip.is-warn {
  background: color-mix(in srgb, #ea580c 13%, transparent);
  color: #9a3412;
}

.cd__chip.is-amber {
  background: color-mix(in srgb, #d97706 13%, transparent);
  color: #92400e;
}

.cd__chip.is-muted {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.cd__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cd__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px 10px;
  border: 1px solid color-mix(in srgb, var(--tone) 22%, var(--ot-border-soft));
  border-inline-start: 3px solid var(--tone);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 5%, var(--ot-surface));
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.cd__item.is-cancelled strong {
  text-decoration: line-through;
}

.cd__item-icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  background: color-mix(in srgb, var(--tone) 15%, transparent);
  color: var(--tone);
  font-size: 12px;
}

.cd__item-text {
  flex: 1;
  display: grid;
  gap: 1px;
  min-width: 0;
}

.cd__item-text strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.cd__item-text small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.cd__item-chev {
  flex: none;
  color: var(--ot-text-faint);
}

.cd__empty {
  margin: 0;
  padding: 18px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  text-align: center;
}

@media (max-width: 560px) {
  .cd__head {
    padding: 16px 14px 14px;
  }

  .cd__body {
    padding: 14px 14px 18px;
  }

  .cd__fact {
    grid-template-columns: 96px minmax(0, 1fr);
  }
}

.drawer-enter-active .cd__panel,
.drawer-leave-active .cd__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .cd__scrim,
.drawer-leave-active .cd__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .cd__panel,
.drawer-leave-to .cd__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .cd__panel,
html[dir='rtl'] .drawer-leave-to .cd__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .cd__scrim,
.drawer-leave-to .cd__scrim {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .cd__glow {
    animation: none;
  }
}
</style>

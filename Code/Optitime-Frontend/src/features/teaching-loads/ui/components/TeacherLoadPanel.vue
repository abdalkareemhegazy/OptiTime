<template>
  <div class="tlp">
    <div v-if="loading" class="tlp__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" class="tlp__skel"></span>
    </div>
    <p v-else-if="error" class="tlp__error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ error }}
    </p>

    <template v-else-if="teacher">
      <!-- Who they are, and where their week stands -->
      <section class="tlp__who" :class="`is-${teacher.status}`">
        <p class="tlp__tags">
          <span v-if="teacher.department" class="tlp__tag"
            ><i class="bi bi-diagram-3" aria-hidden="true"></i
            >{{ localName(teacher.department) }}</span
          >
          <span v-if="teacher.rank" class="tlp__tag"
            ><i class="bi bi-mortarboard" aria-hidden="true"></i
            >{{ t(`pages.teachingProfile.ranks.${teacher.rank}`) }}</span
          >
          <span v-if="teacher.part_time" class="tlp__tag is-part">{{ t(`${KEY}.partTime`) }}</span>
          <span class="tlp__status"
            ><i :class="STATUS_ICONS[teacher.status]" aria-hidden="true"></i
            >{{ t(`${KEY}.statuses.${teacher.status}`) }}</span
          >
        </p>
        <LoadBar
          large
          :load="teacher.assigned_minutes"
          :max="teacher.limits?.max ?? null"
          :min="teacher.limits?.min ?? null"
          :scale="scale"
          :scheduled="teacher.scheduled_minutes ?? null"
          :status="teacher.status"
        />
        <dl class="tlp__figures">
          <div>
            <dt>{{ t(`${KEY}.panel.load`) }}</dt>
            <dd>{{ hoursText(teacher.assigned_minutes) }}</dd>
          </div>
          <div v-if="published">
            <dt>{{ t(`${KEY}.panel.scheduled`) }}</dt>
            <dd>{{ hoursText(teacher.scheduled_minutes) }}</dd>
          </div>
          <div>
            <dt>{{ t(`${KEY}.panel.sections`) }}</dt>
            <dd>{{ number(teacher.sections) }}</dd>
          </div>
          <div v-if="gapMinutes">
            <dt>{{ gapMinutes > 0 ? t(`${KEY}.panel.over`) : t(`${KEY}.panel.short`) }}</dt>
            <dd :class="gapMinutes > 0 ? 'is-over' : 'is-under'">
              {{ hoursText(Math.abs(gapMinutes)) }}
            </dd>
          </div>
        </dl>
      </section>

      <!-- Their sections this term -->
      <h3 class="tlp__title">{{ t(`${KEY}.panel.title`) }}</h3>
      <p v-if="!sections.length" class="tlp__none">
        <i class="bi bi-inbox" aria-hidden="true"></i>{{ t(`${KEY}.panel.none`) }}
      </p>
      <ol v-else class="tlp__list">
        <li
          v-for="(section, index) in sections"
          :key="section.id"
          class="tlp__sec"
          :style="{ '--i': index }"
        >
          <div class="tlp__sec-head">
            <bdi class="tlp__code">{{ section.course?.code }}</bdi>
            <span class="tlp__name">{{ localName(section.course) }}</span>
            <span class="tlp__comp" :class="`is-${section.component}`">{{
              t(`${KEY}.panel.components.${section.component}`)
            }}</span>
          </div>
          <p class="tlp__sec-meta">
            <span>{{ t(`${KEY}.panel.section`, { name: section.number || section.name }) }}</span>
            <span>{{ t(`${KEY}.panel.roles.${section.role}`) }}</span>
            <span v-if="section.share < 1">{{
              t(`${KEY}.panel.share`, { n: number(Math.round(section.share * 100)) })
            }}</span>
          </p>
          <p class="tlp__hours">
            <span
              ><i class="bi bi-hourglass-split" aria-hidden="true"></i
              >{{ t(`${KEY}.panel.counts`, { n: hoursText(section.assigned_minutes) }) }}</span
            >
            <span v-if="section.share < 1" class="is-quiet">{{
              t(`${KEY}.panel.ofSection`, { n: hoursText(section.planned_minutes) })
            }}</span>
            <span
              v-if="published"
              :class="section.scheduled_minutes < section.assigned_minutes ? 'is-warn' : 'is-ok'"
              ><i
                :class="
                  section.scheduled_minutes < section.assigned_minutes
                    ? 'bi bi-exclamation-circle'
                    : 'bi bi-check2-circle'
                "
                aria-hidden="true"
              ></i
              >{{ t(`${KEY}.panel.placed`, { n: hoursText(section.scheduled_minutes) }) }}</span
            >
          </p>
          <ul
            v-if="section.meetings.length"
            class="tlp__meets"
            :aria-label="t(`${KEY}.panel.meetings`)"
          >
            <li v-for="(meeting, m) in section.meetings" :key="m" class="tlp__meet">
              <b>{{ dayName(meeting.day_value || meeting.day_of_week, locale, 'short') }}</b>
              <bdi dir="ltr">{{ meeting.start }}–{{ meeting.end }}</bdi>
              <span v-if="meeting.room" class="tlp__room"
                ><i class="bi bi-door-open" aria-hidden="true"></i>{{ meeting.room.code }}</span
              >
              <span v-if="meeting.weeks && meeting.weeks !== 'every'" class="tlp__alt">{{
                t(`${KEY}.panel.weeks.${meeting.weeks}`)
              }}</span>
            </li>
          </ul>
          <p v-else-if="published" class="tlp__unplaced">
            <i class="bi bi-calendar-x" aria-hidden="true"></i>{{ t(`${KEY}.panel.notPlaced`) }}
          </p>
        </li>
      </ol>
    </template>
  </div>
</template>

<script setup>
/**
 * One teacher's load in the side panel: who they are, their week against
 * their limits, and each of their sections this term with their share of it,
 * the hours it counts for them, and its meetings in the published timetable
 * (or that it has none yet).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { KEY } from '@/features/teaching-loads/model/composables/useTeachingLoadsPage'
import LoadBar from '@/features/teaching-loads/ui/components/LoadBar.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { hoursOf } from '@/lib/clock'

const props = defineProps({
  data: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  /** The list's scale, so the large bar reads like the rows'. */
  scale: { type: Number, default: 60 },
})

const { t, locale } = useI18n()

const STATUS_ICONS = {
  over: 'bi bi-arrow-up-circle-fill',
  under: 'bi bi-arrow-down-circle-fill',
  within: 'bi bi-check-circle-fill',
  unset: 'bi bi-dash-circle',
}

const teacher = computed(() => props.data?.teacher ?? null)
const sections = computed(() => props.data?.sections ?? [])
const published = computed(() => Boolean(props.data?.published))

/** Minutes over the most (positive) or short of the least (negative); 0 within. */
const gapMinutes = computed(() => {
  const row = teacher.value
  if (!row) return 0
  const load = Number(row.assigned_minutes) || 0
  const max = (Number(row.limits?.max) || 0) * 60
  const min = (Number(row.limits?.min) || 0) * 60
  if (max && load > max) return load - max
  if (min && load < min) return load - min
  return 0
})

function hoursText(minutes) {
  return t(`${KEY}.units.hours`, { n: number(hoursOf(minutes)) })
}
</script>

<style scoped>
.tlp {
  display: grid;
  gap: 16px;
}

.tlp__wait {
  display: grid;
  gap: 10px;
}

.tlp__skel {
  height: 72px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(90deg, var(--ot-surface-3), var(--ot-surface-2), var(--ot-surface-3));
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
}

.tlp__error,
.tlp__none,
.tlp__unplaced {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.tlp__error {
  padding: 12px 14px;
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #e11d48 8%, var(--ot-surface));
  color: #be123c;
}

.tlp__none {
  padding: 14px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  color: var(--ot-text-muted);
}

.tlp__who {
  --tone: #64748b;
  display: grid;
  gap: 12px;
  padding: 14px;
  border: 1px solid color-mix(in srgb, var(--tone) 24%, var(--ot-border-soft));
  border-radius: var(--ot-r-lg);
  background: linear-gradient(
    160deg,
    color-mix(in srgb, var(--tone) 7%, var(--ot-surface)),
    var(--ot-surface) 70%
  );
}

.tlp__who.is-over {
  --tone: #e11d48;
}

.tlp__who.is-under {
  --tone: #d97706;
}

.tlp__who.is-within {
  --tone: #059669;
}

.tlp__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
}

.tlp__tag,
.tlp__status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.tlp__tag {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.tlp__tag.is-part {
  background: color-mix(in srgb, #0891b2 12%, transparent);
  color: #0e7490;
}

.tlp__status {
  margin-inline-start: auto;
  background: var(--tone);
  color: #fff;
}

.tlp__figures {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(96px, 1fr));
  gap: 8px;
  margin: 0;
}

.tlp__figures div {
  padding: 8px 10px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-soft);
}

.tlp__figures dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.tlp__figures dd {
  margin: 2px 0 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.tlp__figures .is-over {
  color: #be123c;
}

.tlp__figures .is-under {
  color: #b45309;
}

.tlp__title {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.tlp__list {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.tlp__sec {
  display: grid;
  gap: 6px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  animation: ot-settle 0.26s var(--ot-ease) both;
  animation-delay: calc(min(var(--i), 10) * 30ms);
}

.tlp__sec-head {
  display: flex;
  align-items: baseline;
  gap: 8px;
  min-width: 0;
}

.tlp__code {
  flex: none;
  padding: 1px 8px;
  border-radius: 6px;
  background: color-mix(in srgb, #4f46e5 9%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #4338ca;
}

.tlp__name {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tlp__comp {
  flex: none;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
}

.tlp__comp.is-lab {
  background: color-mix(in srgb, #0891b2 12%, transparent);
  color: #0e7490;
}

.tlp__sec-meta,
.tlp__hours {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.tlp__hours span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-weight: 600;
  color: var(--ot-text);
}

.tlp__hours .is-quiet {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.tlp__hours .is-ok {
  color: #047857;
}

.tlp__hours .is-warn {
  color: #b45309;
}

.tlp__meets {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 2px 0 0;
  padding: 0;
  list-style: none;
}

.tlp__meet {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-variant-numeric: tabular-nums;
}

.tlp__meet b {
  font-weight: 700;
}

.tlp__room {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: var(--ot-text-muted);
}

.tlp__alt {
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #7c3aed 12%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
}

.tlp__unplaced {
  font-size: var(--ot-t-xs);
  color: #b45309;
}

@media (prefers-reduced-motion: reduce) {
  .tlp__skel,
  .tlp__sec {
    animation: none;
  }
}
</style>

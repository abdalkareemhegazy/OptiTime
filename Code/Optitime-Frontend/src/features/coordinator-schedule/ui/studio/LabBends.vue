<template>
  <article class="bends" :class="{ 'is-clean': !count }">
    <h4>
      <i :class="RULE_ICONS[relaxed.rule] || 'bi bi-sliders'" aria-hidden="true"></i>
      {{
        count
          ? t(countKey(`${KEY}.title`, count), { count, rule: ruleName })
          : t(`${KEY}.none`, { rule: ruleName })
      }}
    </h4>
    <p class="bends__sub">{{ count ? t(`${KEY}.hint`) : t(`${KEY}.noneHint`) }}</p>
    <ul v-if="count" class="bends__list">
      <li v-for="(row, index) in shown" :key="index" class="bends__row">
        <span class="bends__course"
          ><bdi>{{ row.course_code }}</bdi> {{ courseName(row) }}</span
        >
        <span class="bends__where">
          {{ dayName(row.day) }} · <span dir="ltr">{{ row.start }}–{{ row.end }}</span> ·
          {{ roomName(row.room_id) }}
          <template v-if="teacherOf(row)"> · {{ teacherOf(row) }}</template>
        </span>
        <span class="bends__what">
          <i class="bi bi-exclamation-diamond" aria-hidden="true"></i>{{ say(row) }}
        </span>
      </li>
    </ul>
    <button v-if="count > LIMIT && !all" type="button" class="bends__more" @click="all = true">
      {{ t(countKey(`${KEY}.more`, count - LIMIT), { count: count - LIMIT }) }}
    </button>
  </article>
</template>

<script setup>
/**
 * Where a run that let a hard rule bend did bend it (Phase 6, step 7): each
 * lecture, where it went, and what it bent — whose closed hours, how many
 * seats short, which teacher's day past its limit. They are not saved with
 * the week: they wait to be placed, with the place the run found.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { RULE_ICONS } from '@/features/coordinator-schedule/lib/relaxRules'
import { numberFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.timetableStudio.lab.bends'
const LIMIT = 8

const props = defineProps({
  /** The server's account: { rule, count, lectures: [{ course_code, day, start, end, room_id, detail, … }] } */
  relaxed: { type: Object, required: true },
  dayName: { type: Function, default: (day) => day },
  roomName: { type: Function, default: (id) => id },
  /** The course's name in the reader's language; the server sends one language. */
  courseName: { type: Function, default: (row) => row.course_name },
})

const { t, locale } = useI18n()
const all = ref(false)

const lectures = computed(() =>
  Array.isArray(props.relaxed?.lectures) ? props.relaxed.lectures : [],
)
const count = computed(() => Number(props.relaxed?.count) || lectures.value.length)
const shown = computed(() => (all.value ? lectures.value : lectures.value.slice(0, LIMIT)))
const ruleName = computed(() => t(`pages.timetableStudio.lab.relax.short.${props.relaxed?.rule}`))

function teacherOf(row) {
  return (
    (locale.value === 'ar' ? row.instructor_name : row.instructor_name_en || row.instructor_name) ||
    ''
  )
}

function percent(value) {
  return numberFormat(locale.value, { style: 'percent', maximumFractionDigits: 0 }).format(
    Number(value) || 0,
  )
}

/** What one lecture bent, in words. */
function say(row) {
  const detail = row.detail ?? {}
  const sep = locale.value === 'ar' ? '، ' : ', '
  switch (props.relaxed?.rule) {
    case 'instructor_availability':
      return t(`${KEY}.what.instructor_availability`, {
        teachers:
          (detail.teachers ?? [])
            .map((one) => localName(one))
            .filter(Boolean)
            .join(sep) || '—',
      })
    case 'room_capacity':
      return t(`${KEY}.what.room_capacity`, {
        enrollment: detail.enrollment,
        capacity: detail.capacity,
        short: Math.max(0, (Number(detail.enrollment) || 0) - (Number(detail.capacity) || 0)),
      })
    case 'capacity_threshold':
      return t(`${KEY}.what.capacity_threshold`, {
        enrollment: detail.enrollment,
        capacity: detail.capacity,
        threshold: percent(detail.threshold),
      })
    case 'lab_for_lab':
      return t(`${KEY}.what.lab_for_lab`)
    case 'max_daily_lectures':
      return t(`${KEY}.what.max_daily_lectures`, {
        teacher: localName(detail.teacher) || '—',
        day: props.dayName(detail.day),
        count: detail.count,
        max: detail.max,
      })
    case 'room_turnaround':
      return t(`${KEY}.what.room_turnaround`, { gap: detail.gap, needed: detail.needed })
    default:
      return ''
  }
}
</script>

<style scoped>
.bends {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid color-mix(in srgb, var(--ot-warning) 55%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-warning) 7%, var(--ot-surface));
}

.bends.is-clean {
  border-color: color-mix(in srgb, var(--ot-success) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-success) 6%, var(--ot-surface));
}

.bends h4 {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.bends h4 i {
  color: var(--ot-warning);
}

.bends.is-clean h4 i {
  color: var(--ot-success);
}

.bends__sub {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.bends__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.bends__row {
  display: grid;
  gap: 3px;
  padding: 8px 10px;
  border: 1px dashed color-mix(in srgb, var(--ot-warning) 60%, var(--ot-border));
  border-radius: 10px;
  background: var(--ot-surface);
}

.bends__course {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.bends__course bdi {
  font-weight: 700;
}

.bends__where {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.bends__what {
  display: flex;
  align-items: flex-start;
  gap: 5px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.bends__what i {
  color: var(--ot-warning);
}

.bends__more {
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-brand-500);
  cursor: pointer;
}

.bends__more:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}
</style>

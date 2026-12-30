<template>
  <article class="pf">
    <h4>
      <i class="bi bi-clipboard2-pulse" aria-hidden="true"></i>
      {{ t(`${KEY}.lab.preflight`) }}
    </h4>
    <ul class="pf__list">
      <li
        v-for="(issue, index) in issues"
        :key="index"
        class="pf__item"
        :class="`is-${issue.code}`"
      >
        <i :class="ICONS[issue.code] || 'bi bi-exclamation-circle'" aria-hidden="true"></i>
        <span>{{ say(issue) }}</span>
      </li>
    </ul>
    <p class="pf__note">{{ t(`${KEY}.lab.preflightNote`) }}</p>
  </article>
</template>

<script setup>
/**
 * What the week asks for that it does not have, found before the search
 * ran: in words, with who and how much, so the coordinator knows what to
 * change — a teacher, a room, a length — and that no algorithm can do better.
 */
import { useI18n } from 'vue-i18n'
import { hoursOf } from '@/lib/clock'

const KEY = 'pages.timetableStudio'
const ICONS = {
  teacher_time: 'bi bi-hourglass-split',
  teacher_contract: 'bi bi-file-earmark-text',
  rooms_short: 'bi bi-door-closed',
  nowhere: 'bi bi-signpost-2',
  no_complete_week: 'bi bi-puzzle',
}

defineProps({
  /** The server's report: [{ code, need, have, teacher_name?, lab?, seats?, courses? }] */
  issues: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()

function say(issue) {
  const base = `${KEY}.lab.issues`
  const teacher =
    (locale.value === 'ar' ? issue.teacher_name : issue.teacher_name_en || issue.teacher_name) ||
    '—'
  const courses = (issue.courses ?? []).join(locale.value === 'ar' ? '، ' : ', ')
  switch (issue.code) {
    case 'teacher_time':
      return t(`${base}.teacher_time`, {
        teacher,
        need: hoursOf(issue.need),
        have: hoursOf(issue.have),
      })
    case 'teacher_contract':
      return t(`${base}.teacher_contract`, {
        teacher,
        need: hoursOf(issue.need),
        have: hoursOf(issue.have),
      })
    case 'rooms_short':
      return t(issue.lab ? `${base}.labs_short` : `${base}.halls_short`, {
        seats: issue.seats,
        need: hoursOf(issue.need),
        have: hoursOf(issue.have),
      })
    case 'nowhere':
      return t(`${base}.nowhere`, { count: issue.need, courses })
    case 'no_complete_week':
      return t(`${base}.no_complete_week`, { courses })
    default:
      return t(`${base}.other`)
  }
}
</script>

<style scoped>
.pf {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid color-mix(in srgb, #f59e0b 40%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #f59e0b 5%, var(--ot-surface));
}

.pf h4 {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.pf h4 i {
  color: #b45309;
}

.pf__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pf__item {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.pf__item i {
  flex: none;
  margin-top: 2px;
  color: #b45309;
}

.pf__item.is-no_complete_week {
  font-weight: 600;
}

.pf__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}
</style>

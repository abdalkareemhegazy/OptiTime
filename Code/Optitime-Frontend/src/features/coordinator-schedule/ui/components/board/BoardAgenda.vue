<template>
  <div ref="rootEl" class="ag" :class="`ag--${groupBy}`">
    <p v-if="!groups.length" class="ag__empty">
      <i class="bi bi-cup-hot" aria-hidden="true"></i>
      {{ t(`${KEY}.agenda.empty`) }}
    </p>

    <section
      v-for="group in groups"
      :key="group.key"
      class="ag__group"
      :class="{ 'is-now': group.now }"
      :aria-label="group.label"
    >
      <header class="ag__head">
        <span class="ag__label">
          <i :class="group.icon" aria-hidden="true"></i>
          <span :dir="groupBy === 'time' ? 'ltr' : undefined">{{ group.label }}</span>
        </span>
        <span class="ag__rule" aria-hidden="true"></span>
        <small class="ag__count">{{
          t(countKey(`${KEY}.lectures`, group.items.length), { count: group.items.length })
        }}</small>
        <span v-if="group.now" class="ag__now">{{ t(`${KEY}.marks.nowShort`) }}</span>
      </header>

      <ul class="ag__list">
        <li v-for="session in group.items" :key="session.id">
          <BoardBlock
            :conflict="conflictIds.has(session.id)"
            :dimmed="Boolean(highlightIds) && !highlightIds.has(session.id)"
            :fresh="freshIds.has(session.id)"
            :lab="labIds.has(session.id)"
            :lensed="Boolean(highlightIds) && highlightIds.has(session.id)"
            :note="noteCounts.get(session.id) || 0"
            :now="session.id === currentId"
            :problem-title="problemTitles.get(session.id) || ''"
            :removable="removable"
            :selected="session.id === selectedId"
            :session="session"
            shape="agenda"
            :show-room="groupBy !== 'room'"
            :show-teacher="showTeacher && groupBy !== 'teacher'"
            @remove="$emit('remove', $event)"
            @select="$emit('select', $event)"
          />
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
/**
 * One day of the week as a phone reads it: a list, not a grid. The lectures
 * are grouped by the hour they start (or, reading the rooms or the teachers,
 * by room or teacher, each in time order), and each is a full card that says
 * everything — the course and its kind, when and for how long, where, which
 * group and how many it seats, and who teaches it. Nothing is cut off at the
 * side and nothing scrolls sideways; a tap opens the lecture.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { sessionSpan } from '@/features/coordinator-schedule/lib/scheduleBoard'
import BoardBlock from '@/features/coordinator-schedule/ui/components/board/BoardBlock.vue'
import { countKey } from '@/lib/countKey'
import { collatorFor } from '@/lib/formats'
import { toMinutes } from '@/lib/clock'

const KEY = 'pages.coordinatorWeeklySchedule.grid'

const props = defineProps({
  /** The day's lectures. */
  sessions: { type: Array, default: () => [] },
  /** 'time' (the day, hour by hour), 'room' or 'teacher'. */
  groupBy: { type: String, default: 'time' },
  /** Whether the day shown is today, for the "now" mark. */
  isToday: { type: Boolean, default: false },
  conflictIds: { type: Object, default: () => new Set() },
  labIds: { type: Object, default: () => new Set() },
  freshIds: { type: Object, default: () => new Set() },
  highlightIds: { type: Object, default: null },
  noteCounts: { type: Object, default: () => new Map() },
  problemTitles: { type: Object, default: () => new Map() },
  selectedId: { type: String, default: '' },
  currentId: { type: String, default: '' },
  showTeacher: { type: Boolean, default: true },
  removable: { type: Boolean, default: false },
})

defineEmits(['select', 'remove'])

const { t, locale } = useI18n()
const rootEl = ref(null)

/** Brings a lecture's card into view. */
async function reveal(id) {
  await nextTick()
  rootEl.value
    ?.querySelector(`[data-sid="${CSS.escape(`${id}`)}"]`)
    ?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}

defineExpose({ reveal })

/* ---- Now ------------------------------------------------------------------------------ */

const nowMinute = ref(-1)
let clock = null

function tick() {
  const now = new Date()
  nowMinute.value = now.getHours() * 60 + now.getMinutes()
}

onMounted(() => {
  tick()
  clock = setInterval(tick, 60000)
})

onBeforeUnmount(() => clearInterval(clock))

/* ---- The groups ----------------------------------------------------------------------- */

const collator = computed(() => collatorFor(locale.value))

function byTime(a, b) {
  return (
    sessionSpan(a).start - sessionSpan(b).start ||
    sessionSpan(a).end - sessionSpan(b).end ||
    collator.value.compare(`${a.course_code}`, `${b.course_code}`)
  )
}

const groups = computed(() => {
  const sorted = [...props.sessions].sort(byTime)
  const map = new Map()
  for (const session of sorted) {
    let key
    let label
    let icon
    if (props.groupBy === 'room') {
      key = `r:${session.room_id || ''}`
      label = session.room_name || '—'
      icon = 'bi bi-door-open'
    } else if (props.groupBy === 'teacher') {
      key = `t:${session.instructor_id || ''}`
      label = session.instructor_name || '—'
      icon = 'bi bi-person-video3'
    } else {
      key = `h:${session.start}`
      label = session.start
      icon = 'bi bi-clock'
    }
    if (!map.has(key))
      map.set(key, { key, label, icon, items: [], start: toMinutes(session.start) })
    map.get(key).items.push(session)
  }

  const list = [...map.values()]
  if (props.groupBy !== 'time') {
    list.sort((a, b) => collator.value.compare(a.label, b.label))
  }
  // The hour a lecture runs now in, on today's list.
  return list.map((group) => ({
    ...group,
    now:
      props.isToday &&
      props.groupBy === 'time' &&
      group.items.some((session) => {
        const span = sessionSpan(session)
        return nowMinute.value >= span.start && nowMinute.value < span.end
      }),
  }))
})
</script>

<style scoped>
.ag {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}

.ag__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 36px 16px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--ot-text-muted);
  text-align: center;
}

.ag__group {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.ag__head {
  position: sticky;
  top: 0;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding: 6px 2px;
  background: color-mix(in srgb, var(--ot-surface) 88%, transparent);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
}

.ag__label {
  display: inline-flex;
  flex: 0 1 auto;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 0.86rem;
  font-weight: 700;
  color: var(--ot-text);
}

.ag__label span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ag--time .ag__label span {
  font-variant-numeric: tabular-nums;
}

.ag__label i {
  flex: none;
  color: var(--ot-brand-500);
}

.ag__rule {
  flex: 1 1 auto;
  min-width: 12px;
  height: 1px;
  background: var(--ot-border);
}

.ag__count {
  flex: none;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.66rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ag__now {
  flex: none;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: #e11d48;
  color: #fff;
  font-size: 0.64rem;
  font-weight: 600;
}

.ag__group.is-now .ag__rule {
  height: 2px;
  background: #e11d48;
}

.ag__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>

<template>
  <button
    type="button"
    class="sc"
    :class="{
      'is-off': !sitting.held,
      'is-now': current,
      'is-past': past,
      'is-dim': dim,
      'is-compact': compact,
      'is-lab': sitting.kind === 'lab',
    }"
    :style="{ '--hue': sitting.hue }"
    :aria-label="label"
    @click="emit('open', sitting)"
  >
    <span class="sc__top">
      <span class="sc__code" dir="ltr">{{ sitting.code }}</span>
      <span class="sc__kind">
        <i
          :class="sitting.kind === 'lab' ? 'bi bi-pc-display' : 'bi bi-easel2'"
          aria-hidden="true"
        ></i>
        {{ t(`${KEY}.kinds.${sitting.kind}`) }}
      </span>
      <span v-if="current" class="sc__now"
        ><span class="sc__pulse" aria-hidden="true"></span>{{ t(`${KEY}.card.now`) }}</span
      >
    </span>

    <span class="sc__name">{{ sitting.name }}</span>

    <span class="sc__line" dir="ltr">
      <i class="bi bi-clock" aria-hidden="true"></i>{{ sitting.start }}–{{ sitting.end }}
      <small>{{ duration }}</small>
    </span>
    <span v-if="sitting.room" class="sc__line">
      <i class="bi bi-geo-alt" aria-hidden="true"></i>
      <span class="sc__ellipsis">{{ sitting.room }}</span>
    </span>
    <span v-if="!compact && who" class="sc__line">
      <i :class="role === 'student' ? 'bi bi-person' : 'bi bi-people'" aria-hidden="true"></i>
      <span class="sc__ellipsis">{{ who }}</span>
    </span>

    <span v-if="badges.length" class="sc__badges">
      <span v-for="badge in badges" :key="badge.key" class="sc__badge" :class="`is-${badge.tone}`">
        <i :class="badge.icon" aria-hidden="true"></i>{{ badge.text }}
      </span>
    </span>
  </button>
</template>

<script setup>
/**
 * One lecture on a date, in its subject's colour: its kind, time and room,
 * who teaches it (to a student) or which section it is (to a teacher), and
 * what changed it this week — called off, moved, a make-up, another room,
 * every other week.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { durationLabel } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.myWeek'

const props = defineProps({
  sitting: { type: Object, required: true },
  role: { type: String, default: 'student' },
  current: { type: Boolean, default: false },
  past: { type: Boolean, default: false },
  dim: { type: Boolean, default: false },
  compact: { type: Boolean, default: false },
})
const emit = defineEmits(['open'])

const { t, locale } = useI18n()

const duration = computed(() => durationLabel(props.sitting.minutes, t))
const who = computed(() =>
  props.role === 'student'
    ? props.sitting.teacher
    : props.sitting.section
      ? t(`${KEY}.card.section`, { name: props.sitting.section })
      : '',
)

const badges = computed(() => {
  const s = props.sitting
  const out = []
  if (s.rescheduled) {
    out.push({
      key: 'moved-to',
      tone: 'bad',
      icon: 'bi bi-arrow-left-right',
      text: s.movedTo
        ? t(`${KEY}.card.movedTo`, {
            date: sayDate(s.movedTo.date, locale.value, { weekday: true }),
            time: s.movedTo.from,
          })
        : t(`${KEY}.card.moved`),
    })
  } else if (s.cancelled) {
    out.push({ key: 'off', tone: 'bad', icon: 'bi bi-x-octagon', text: t(`${KEY}.card.cancelled`) })
  }
  if (s.makeup)
    out.push({
      key: 'makeup',
      tone: 'warn',
      icon: 'bi bi-arrow-repeat',
      text: t(`${KEY}.card.makeup`),
    })
  if (s.movedIn) {
    out.push({
      key: 'moved-in',
      tone: 'warn',
      icon: 'bi bi-box-arrow-in-down',
      text: s.movedFrom
        ? t(`${KEY}.card.movedFrom`, {
            date: sayDate(s.movedFrom.date, locale.value, { weekday: true }),
          })
        : t(`${KEY}.card.movedIn`),
    })
  }
  // Someone standing in for its teacher (step 9, part 3): the reader covering for
  // a colleague, the teacher whose lecture a colleague gives, a student's substitute.
  if (s.covering) {
    out.push({
      key: 'covering',
      tone: 'info',
      icon: 'bi bi-person-check',
      text: s.insteadOf
        ? t(`${KEY}.card.covering`, { name: s.insteadOf })
        : t(`${KEY}.card.coveringPlain`),
    })
  } else if (s.covered) {
    out.push({
      key: 'covered',
      tone: 'warn',
      icon: 'bi bi-person-dash',
      text: s.taughtBy
        ? t(`${KEY}.card.coveredBy`, { name: s.taughtBy })
        : t(`${KEY}.card.coveredPlain`),
    })
  } else if (s.substitute) {
    out.push({
      key: 'substitute',
      tone: 'info',
      icon: 'bi bi-person-check',
      text: t(`${KEY}.card.substitute`),
    })
  }
  if (s.roomChanged && s.held) {
    out.push({
      key: 'room',
      tone: 'info',
      icon: 'bi bi-door-open',
      text: s.roomBefore
        ? t(`${KEY}.card.roomFrom`, { room: s.roomBefore })
        : t(`${KEY}.card.roomChanged`),
    })
  }
  if (s.weeks !== 'every')
    out.push({
      key: 'weeks',
      tone: 'plain',
      icon: 'bi bi-calendar2-range',
      text: t(`${KEY}.weeks.${s.weeks}`),
    })
  return out
})

const label = computed(() => {
  const s = props.sitting
  const parts = [
    s.code,
    s.name,
    `${s.start}–${s.end}`,
    s.room,
    who.value,
    ...badges.value.map((b) => b.text),
  ]
  return parts.filter(Boolean).join('، ')
})
</script>

<style scoped>
.sc {
  --hue: 230;
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 3px;
  width: 100%;
  height: 100%;
  min-width: 0;
  padding: 8px 10px 8px 12px;
  overflow: hidden;
  border: 1px solid hsl(var(--hue) 60% 86%);
  border-inline-start: 4px solid hsl(var(--hue) 62% 48%);
  border-radius: var(--ot-r-md);
  background: linear-gradient(160deg, hsl(var(--hue) 90% 97%), hsl(var(--hue) 80% 93%));
  box-shadow: 0 8px 18px -14px hsl(var(--hue) 60% 30%);
  font: inherit;
  color: hsl(var(--hue) 45% 18%);
  text-align: start;
  cursor: pointer;
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

html[dir='rtl'] .sc {
  padding: 8px 12px 8px 10px;
}

.sc:hover {
  transform: translateY(-2px);
  box-shadow: 0 14px 26px -14px hsl(var(--hue) 60% 30%);
}

.sc:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sc.is-lab {
  background:
    repeating-linear-gradient(135deg, transparent 0 10px, hsl(var(--hue) 70% 90% / 0.55) 10px 12px),
    linear-gradient(160deg, hsl(var(--hue) 90% 97%), hsl(var(--hue) 80% 93%));
}

.sc.is-now {
  box-shadow:
    0 0 0 2px hsl(var(--hue) 70% 50%),
    0 16px 30px -14px hsl(var(--hue) 70% 35%);
}

.sc.is-past {
  opacity: 0.62;
}

.sc.is-dim {
  opacity: 0.22;
}

.sc.is-off {
  border-color: #fecdd3;
  border-inline-start-color: #e11d48;
  background: repeating-linear-gradient(135deg, #fff1f2 0 8px, #ffe4e6 8px 16px);
  color: #881337;
}

.sc.is-off .sc__name {
  text-decoration: line-through;
  text-decoration-thickness: 2px;
}

.sc__top {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.sc__code {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  letter-spacing: var(--ot-track-wide);
}

.sc__kind {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--hue) 70% 50% / 0.12);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.sc__now {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-inline-start: auto;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--hue) 70% 45%);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: #fff;
}

.sc__pulse {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #fff;
  animation: sc-pulse 1.4s ease-in-out infinite;
}

@keyframes sc-pulse {
  50% {
    opacity: 0.3;
    transform: scale(0.7);
  }
}

.sc__name {
  display: -webkit-box;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  line-height: var(--ot-lh-tight);
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.sc__line {
  display: flex;
  align-items: center;
  gap: 5px;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  opacity: 0.86;
}

.sc__line[dir='ltr'] {
  justify-content: flex-end;
  font-family: var(--ot-font-en);
}

html[dir='ltr'] .sc__line[dir='ltr'] {
  justify-content: flex-start;
}

.sc__line small {
  flex: none;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--hue) 70% 50% / 0.14);
  font-family: var(--ot-font-ui);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.sc__ellipsis {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sc__badges {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin-top: auto;
  padding-top: 2px;
}

.sc__badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  max-width: 100%;
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.sc__badge.is-bad {
  background: #e11d48;
  color: #fff;
}

.sc__badge.is-warn {
  background: #f59e0b;
  color: #fff;
}

.sc__badge.is-info {
  background: #0ea5e9;
  color: #fff;
}

.sc__badge.is-plain {
  background: hsl(var(--hue) 50% 40% / 0.14);
}

.sc.is-compact {
  gap: 2px;
  padding-block: 5px;
}

.sc.is-compact .sc__name {
  font-size: var(--ot-t-xs);
  -webkit-line-clamp: 1;
}

@media (prefers-reduced-motion: reduce) {
  .sc,
  .sc__pulse {
    transition: none;
    animation: none;
  }
}
</style>

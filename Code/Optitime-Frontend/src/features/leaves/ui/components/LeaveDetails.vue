<template>
  <div class="ld">
    <!-- What, when, and where it stands -->
    <section class="ld__card" :class="`is-${leave.status}`">
      <span class="ld__badge" aria-hidden="true"><i :class="TYPE_ICONS[leave.type]"></i></span>
      <div class="ld__head">
        <p class="ld__type">{{ t(`${KEY}.types.${leave.type}`) }}</p>
        <p class="ld__dates">{{ rangeText(leave, locale) }}</p>
        <p class="ld__days">{{ daysText(leave.days, t) }}</p>
      </div>
      <span class="ld__status">
        <i :class="STATUS_ICONS[leave.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${leave.status}`) }}
      </span>
    </section>

    <dl class="ld__facts">
      <div v-if="team && leave.person" class="ld__fact">
        <dt><i class="bi bi-person" aria-hidden="true"></i>{{ t(`${KEY}.facts.person`) }}</dt>
        <dd>
          {{ localName(leave.person) }}
          <small v-if="leave.person.department">{{ localName(leave.person.department) }}</small>
        </dd>
      </div>
      <div v-if="leave.asked_at" class="ld__fact">
        <dt><i class="bi bi-send" aria-hidden="true"></i>{{ t(`${KEY}.facts.asked`) }}</dt>
        <dd>{{ when(leave.asked_at) }}</dd>
      </div>
      <div class="ld__fact">
        <dt>
          <i class="bi bi-chat-left-text" aria-hidden="true"></i>{{ t(`${KEY}.facts.reason`) }}
        </dt>
        <dd :class="{ 'is-muted': !leave.reason }" :dir="leave.reason ? 'auto' : undefined">
          {{ leave.reason || t(`${KEY}.facts.noReason`) }}
        </dd>
      </div>
      <div v-if="leave.suggested" class="ld__fact">
        <dt>
          <i class="bi bi-person-heart" aria-hidden="true"></i>{{ t(`${KEY}.facts.suggested`) }}
        </dt>
        <dd>{{ localName(leave.suggested) }}</dd>
      </div>
      <div v-if="leave.decided_by" class="ld__fact">
        <dt>
          <i :class="STATUS_ICONS[decisionOf(leave)]" aria-hidden="true"></i
          >{{ t(`${KEY}.facts.decided.${decisionOf(leave)}`) }}
        </dt>
        <dd>
          {{ localName(leave.decided_by) }}
          <small v-if="leave.decided_at">{{ when(leave.decided_at) }}</small>
        </dd>
      </div>
      <div v-if="leave.comment" class="ld__fact">
        <dt>
          <i class="bi bi-chat-square-quote" aria-hidden="true"></i
          >{{ t(`${KEY}.facts.${leave.status === 'rejected' ? 'whyRefused' : 'comment'}`) }}
        </dt>
        <dd dir="auto">{{ leave.comment }}</dd>
      </div>
      <div v-if="leave.cancelled_at" class="ld__fact">
        <dt>
          <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i
          >{{ t(`${KEY}.facts.withdrawn`) }}
        </dt>
        <dd>{{ when(leave.cancelled_at) }}</dd>
      </div>
    </dl>

    <!-- Who teaches its lectures -->
    <section class="ld__lectures">
      <header class="ld__lectures-head">
        <h3>
          <i class="bi bi-easel" aria-hidden="true"></i>
          {{ t(`${KEY}.facts.lectures`) }}
        </h3>
        <span class="ld__count">{{ lecturesText(sittings.length, t) }}</span>
      </header>
      <ul v-if="leave.status === 'approved' && sittings.length" class="ld__cover">
        <li
          v-for="state in ['needed', 'proposed', 'confirmed'].filter((s) => leave.cover?.[s])"
          :key="state"
          :class="`is-${state}`"
        >
          <i :class="COVER_ICONS[state]" aria-hidden="true"></i>
          {{ t(`${KEY}.coverCount.${state}`, { n: number(leave.cover?.[state] || 0) }) }}
        </li>
      </ul>
      <slot name="cover-link" />
      <LeaveLectures
        :empty-text="t(`${KEY}.lecturesNone`)"
        :show-cover="leave.status === 'approved'"
        :sittings="sittings"
      />
    </section>
  </div>
</template>

<script setup>
/**
 * One leave, as both sides see it: its kind, dates and where it stands; who
 * asked and why, the colleague suggested, who decided and what they said;
 * and the lectures it falls on with who teaches each meanwhile.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  COVER_ICONS,
  KEY,
  STATUS_ICONS,
  TYPE_ICONS,
  daysText,
  lecturesText,
  rangeText,
} from '@/features/leaves/lib/leaves'
import LeaveLectures from '@/features/leaves/ui/components/LeaveLectures.vue'
import { dateFormat, number } from '@/lib/formats'
import { localName } from '@/lib/names'

const props = defineProps({
  leave: { type: Object, required: true },
  /** A manager's view: who asked is shown. */
  team: { type: Boolean, default: false },
})

const { t, locale } = useI18n()

const sittings = computed(() => props.leave?.sittings ?? [])

/** Who decided a withdrawn leave, before it was withdrawn: approved it. */
function decisionOf(leave) {
  return leave.status === 'rejected' ? 'rejected' : 'approved'
}

function when(value) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return dateFormat(locale.value, {
    day: 'numeric',
    month: 'long',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}
</script>

<style scoped>
.ld {
  display: grid;
  gap: 16px;
}

.ld__card {
  --tone: #d97706;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 10px 14px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--tone) 28%, var(--ot-border-soft));
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    135deg,
    color-mix(in srgb, var(--tone) 10%, var(--ot-surface)),
    var(--ot-surface) 70%
  );
}

.ld__card.is-approved {
  --tone: #059669;
}

.ld__card.is-rejected {
  --tone: #dc2626;
}

.ld__card.is-cancelled {
  --tone: #64748b;
}

.ld__badge {
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 14px;
  background: color-mix(in srgb, var(--tone) 16%, var(--ot-surface));
  font-size: var(--ot-t-lg);
  color: color-mix(in srgb, var(--tone) 85%, #0f172a);
}

.ld__head {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.ld__head p {
  margin: 0;
}

.ld__type {
  font-size: var(--ot-t-base);
  font-weight: 700;
  color: var(--ot-text);
}

.ld__dates {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.ld__days {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ld__status {
  grid-column: 1 / -1;
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 14%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.ld__facts {
  display: grid;
  gap: 10px;
  margin: 0;
}

.ld__fact {
  display: grid;
  gap: 3px;
}

.ld__fact dt {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ld__fact dd {
  display: grid;
  gap: 2px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  overflow-wrap: anywhere;
  white-space: pre-line;
}

.ld__fact dd small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ld__fact dd.is-muted {
  color: var(--ot-text-faint);
}

.ld__lectures {
  display: grid;
  gap: 10px;
}

.ld__lectures-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.ld__lectures-head h3 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.ld__count {
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ld__cover {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ld__cover li {
  --tone: #d97706;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.ld__cover li.is-proposed {
  --tone: #2563eb;
}

.ld__cover li.is-confirmed {
  --tone: #059669;
}
</style>

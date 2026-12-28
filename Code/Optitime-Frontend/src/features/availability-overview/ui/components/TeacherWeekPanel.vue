<template>
  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`, { term: termName })"
    icon="bi bi-calendar2-week"
    :open="open"
    :title="title"
    tone="violet"
    @close="$emit('close')"
  >
    <template #chips>
      <span v-if="week?.instructor?.department" class="re__chip">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ localName(week.instructor.department) }}
      </span>
      <span v-if="week" class="re__chip">
        <i :class="STATUS_ICONS[week.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.status.${week.status}`) }}
        <template v-if="week.status === 'submitted' && week.submitted_at">
          · {{ sayMoment(week.submitted_at, locale, { withTime: false }) }}
        </template>
      </span>
    </template>

    <p v-if="loading" class="wp__wait">
      <i class="bi bi-arrow-repeat wp__spin" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.loading`) }}
    </p>
    <p v-else-if="error" class="wp__error" role="alert">{{ t(error) }}</p>

    <div v-else-if="week" class="wp">
      <dl class="wp__facts">
        <div>
          <dt>{{ t(`${KEY}.panel.open`) }}</dt>
          <dd>
            {{ number(summary.openHours, 1) }} <small>/ {{ number(summary.weekHours, 1) }}</small>
          </dd>
        </div>
        <div>
          <dt>{{ t(`${KEY}.panel.teaches`) }}</dt>
          <dd :class="{ 'is-bad': summary.short }">{{ number(summary.loadHours, 1) }}</dd>
        </div>
        <div>
          <dt>{{ t(`${KEY}.panel.preferred`) }}</dt>
          <dd>{{ number(summary.preferredHours, 1) }}</dd>
        </div>
        <div>
          <dt>{{ t(`${KEY}.panel.closed`) }}</dt>
          <dd>{{ number(summary.closedHours, 1) }}</dd>
        </div>
      </dl>

      <p v-if="summary.short" class="wp__warn">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        {{
          t(`${KEY}.panel.short`, {
            open: number(summary.openHours, 1),
            load: number(summary.loadHours, 1),
          })
        }}
      </p>

      <p v-if="week.status === 'none'" class="wp__none">{{ t(`${KEY}.panel.none`) }}</p>
      <AvailabilityGrid
        v-else
        :day-labels="dayLabels"
        :days="grid.days"
        disabled
        :reason-labels="reasonLabels"
        :reason-of="reasonOf"
        :slots="grid.slots"
        :state-of="stateOf"
      />

      <ClosedTimes
        v-if="blocks.length"
        :blocks="blocks"
        :day-labels="dayLabels"
        readonly
        :reasons="REASONS"
      />

      <figure v-if="week.notes" class="wp__notes">
        <figcaption>{{ t(`${KEY}.panel.notes`) }}</figcaption>
        <blockquote>{{ week.notes }}</blockquote>
      </figure>

      <section v-if="week.reminders.length" class="wp__sent">
        <h3>{{ t(`${KEY}.panel.reminders`) }}</h3>
        <ul>
          <li v-for="(item, i) in week.reminders" :key="i">
            <i :class="item.automatic ? 'bi bi-robot' : 'bi bi-bell'" aria-hidden="true"></i>
            <span>
              {{
                item.automatic
                  ? t(`${KEY}.panel.automatic`)
                  : t(`${KEY}.panel.by`, { name: localName(item.by) })
              }}
            </span>
            <small>{{ sayMoment(item.at, locale) }}</small>
          </li>
        </ul>
      </section>
    </div>

    <template v-if="week" #foot>
      <div class="wp__foot">
        <AppButton variant="quiet" @click="$emit('close')">
          {{ t(`${KEY}.panel.close`) }}
        </AppButton>
        <AppButton
          v-if="week.can?.remind"
          icon="bi bi-bell"
          :loading="busy"
          variant="primary"
          @click="$emit('remind')"
        >
          {{ t(`${KEY}.actions.remind`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * One teacher's week for the term, for whoever follows them: the week as
 * they gave it, why the closed times are closed, their word for the
 * coordinator, the hours it leaves against the hours they teach, and the
 * reminders sent.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { sayMoment } from '@/features/semesters/lib/windows'
import { KEY } from '@/features/availability-overview/lib/overview'
import {
  buildGrid,
  cellKey,
  closedBlocks,
  DAYS,
  fitToGrid,
  REASONS,
  stateAt,
  summarize,
  toCellMap,
} from '@/features/instructor-preferences/lib/availability'
import AvailabilityGrid from '@/features/instructor-preferences/ui/components/AvailabilityGrid.vue'
import ClosedTimes from '@/features/instructor-preferences/ui/components/ClosedTimes.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const STATUS_ICONS = {
  none: 'bi bi-circle',
  draft: 'bi bi-pencil-square',
  submitted: 'bi bi-check2-circle',
}

const props = defineProps({
  open: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  week: { type: Object, default: null },
  /** The overview's line, for the title while the week loads. */
  row: { type: Object, default: null },
  term: { type: Object, default: null },
  busy: { type: Boolean, default: false },
})

defineEmits(['close', 'remind'])

const { t, locale } = useI18n()

const title = computed(() => {
  const who = props.week?.instructor
  if (who) return (locale.value === 'en' && who.name_en) || who.name || ''
  return props.row?.displayName ?? ''
})

const termName = computed(() => localName(props.term))
const grid = computed(() => buildGrid(props.week?.grid))
// Laid on the grid as it is drawn now, as the teacher sees it.
const cells = computed(() => fitToGrid(toCellMap(props.week?.cells ?? []), grid.value).map)
const summary = computed(() => summarize(cells.value, grid.value, props.week?.load))
const blocks = computed(() => closedBlocks(cells.value, grid.value))

const dayLabels = computed(() =>
  Object.fromEntries(DAYS.map((day) => [day, t(`common.days.${day}`)])),
)
const reasonLabels = computed(() =>
  Object.fromEntries(
    REASONS.map((code) => [code, t(`pages.instructorSelfAvailability.reasons.${code}`)]),
  ),
)

function stateOf(day, start) {
  return stateAt(cells.value, day, start)
}

function reasonOf(day, start) {
  const cell = cells.value.get(cellKey(day, start))
  return cell?.status === 'unavailable' ? cell : null
}
</script>

<style scoped>
.wp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.wp__wait,
.wp__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.wp__error {
  color: #be123c;
  font-weight: 600;
}

.wp__spin {
  animation: ot-spin 900ms linear infinite;
}

.wp__facts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.wp__facts > div {
  display: grid;
  gap: 2px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
}

.wp__facts dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.wp__facts dd {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.wp__facts dd small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.wp__facts dd.is-bad {
  color: #be123c;
}

.wp__warn {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 13px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  color: #be123c;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.wp__none {
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.wp__notes {
  margin: 0;
  padding: 12px 14px;
  border-inline-start: 3px solid #8b5cf6;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-violet) 6%, var(--ot-surface));
}

.wp__notes figcaption {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
}

.wp__notes blockquote {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.wp__sent h3 {
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.wp__sent ul {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.wp__sent li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.wp__sent li small {
  color: var(--ot-text-faint);
}

.wp__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 520px) {
  .wp__facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .wp__spin {
    animation: none;
  }
}
</style>

<template>
  <article class="rd" :class="`is-${tone}`" :aria-busy="checking ? 'true' : 'false'">
    <header class="rd__head">
      <span class="rd__icon" aria-hidden="true"><i :class="icon"></i></span>
      <div class="rd__titles">
        <b>{{ title }}</b>
        <small>{{ subtitle }}</small>
      </div>
      <button
        type="button"
        class="rd__btn"
        :disabled="checking || !canCheck"
        @click="$emit('check')"
      >
        <i
          :class="checking ? 'bi bi-arrow-repeat rd__spin' : 'bi bi-clipboard2-check'"
          aria-hidden="true"
        ></i>
        {{ data ? t(`${KEY}.again`) : t(`${KEY}.run`) }}
      </button>
    </header>

    <template v-if="data && data.reason == null">
      <dl class="rd__figures">
        <div v-for="figure in figures" :key="figure.key" class="rd__figure">
          <dt><i :class="figure.icon" aria-hidden="true"></i>{{ figure.label }}</dt>
          <dd>{{ figure.value }}</dd>
        </div>
      </dl>

      <LabPreflight v-if="issues.length" :issues="issues" />

      <div v-if="nowhere.length" class="rd__left">
        <h5>
          <i class="bi bi-signpost-2" aria-hidden="true"></i>
          {{ t(countKey(`${KEY}.nowhere`, nowhere.length), { count: nowhere.length }) }}
        </h5>
        <ul>
          <li v-for="(row, index) in nowhere.slice(0, 5)" :key="index">
            <span class="rd__course"
              ><bdi>{{ row.course_code }}</bdi> {{ courseName(row) }}</span
            >
            <span class="rd__reasons">
              <span v-for="reason in row.reasons" :key="reason">{{
                t(`pages.timetableStudio.lab.reasons.${reason}`)
              }}</span>
            </span>
          </li>
        </ul>
        <small v-if="nowhere.length > 5">{{
          t(countKey(`${KEY}.more`, nowhere.length - 5), { count: nowhere.length - 5 })
        }}</small>
      </div>

      <div v-if="suggestions.length && !relaxed" class="rd__suggest">
        <span>{{ t(`${KEY}.suggest`) }}</span>
        <div class="rd__chips">
          <button
            v-for="item in suggestions"
            :key="item.rule"
            type="button"
            class="rd__chip"
            @click="$emit('relax', item.rule)"
          >
            <i :class="RULE_ICONS[item.rule]" aria-hidden="true"></i>
            {{ t(`pages.timetableStudio.lab.relax.rules.${item.rule}`) }}
          </button>
        </div>
      </div>
    </template>
    <p v-else-if="data && data.reason" class="rd__note is-bad">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ reasonText }}
    </p>
    <p v-else-if="state === 'failed'" class="rd__note is-bad" role="alert">
      <i class="bi bi-cloud-slash" aria-hidden="true"></i>{{ t(`${KEY}.failed`) }}
    </p>
    <p v-else-if="!checking" class="rd__note">{{ t(`${KEY}.intro`) }}</p>
  </article>
</template>

<script setup>
/**
 * What a run would start from, said before anybody waits for one (Phase 6,
 * step 7): the lectures to place and those kept, the rooms and teachers, how
 * many places the tightest lecture has, the lectures with nowhere at all to
 * go and why, what the week asks for that it does not have — and, when a rule
 * that may bend stands in the way, the rule to let bend.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { RULE_ICONS, suggestedRules } from '@/features/coordinator-schedule/lib/relaxRules'
import LabPreflight from '@/features/coordinator-schedule/ui/studio/LabPreflight.vue'
import { numberFormat } from '@/lib/formats'

const KEY = 'pages.timetableStudio.lab.check'

const props = defineProps({
  /** { state, data } of the last check. */
  check: { type: Object, default: () => ({ state: 'idle', data: null }) },
  /** The check was made for other choices than the ones now made. */
  stale: { type: Boolean, default: false },
  canCheck: { type: Boolean, default: true },
  courseName: { type: Function, default: (row) => row.course_name },
})

defineEmits(['check', 'relax'])

const { t, locale } = useI18n()

const state = computed(() => props.check?.state || 'idle')
const checking = computed(() => state.value === 'checking')
const data = computed(() => props.check?.data ?? null)
const nowhere = computed(() => (Array.isArray(data.value?.nowhere) ? data.value.nowhere : []))
const issues = computed(() => (Array.isArray(data.value?.issues) ? data.value.issues : []))
const relaxed = computed(() => data.value?.rules?.relaxed || '')
const suggestions = computed(() =>
  suggestedRules(nowhere.value, issues.value, data.value?.rules?.relaxable ?? null),
)

const tone = computed(() => {
  if (checking.value || !data.value) return 'idle'
  if (data.value.reason || nowhere.value.length) return 'bad'
  return issues.value.length ? 'warn' : 'good'
})

const icon = computed(
  () =>
    ({
      idle: 'bi bi-clipboard2-pulse',
      good: 'bi bi-check2-circle',
      warn: 'bi bi-exclamation-diamond',
      bad: 'bi bi-exclamation-octagon',
    })[tone.value],
)

const title = computed(() => {
  if (checking.value) return t(`${KEY}.checking`)
  if (!data.value) return t(`${KEY}.title`)
  if (data.value.reason) return t(`${KEY}.cannot`)
  // The lectures with nowhere to go are one thing to look at, however many they are.
  const count = issues.value.length + (nowhere.value.length ? 1 : 0)
  return count
    ? t(countKey(`${KEY}.problems`, count), { count })
    : t(relaxed.value ? `${KEY}.readyBending` : `${KEY}.ready`)
})

const subtitle = computed(() => {
  if (props.stale && data.value) return t(`${KEY}.stale`)
  if (data.value?.took_ms !== undefined) {
    return t(`${KEY}.took`, { seconds: number(Number(data.value.took_ms) / 1000, 1) })
  }
  return t(`${KEY}.subtitle`)
})

function number(value, digits = 0) {
  return numberFormat(locale.value, { maximumFractionDigits: digits }).format(value)
}

const figures = computed(() => {
  const d = data.value ?? {}
  const rows = [
    { key: 'toPlace', icon: 'bi bi-calendar2-plus', value: d.to_place },
    { key: 'kept', icon: 'bi bi-pin-angle', value: d.kept },
    { key: 'rooms', icon: 'bi bi-door-open', value: d.rooms },
    { key: 'teachers', icon: 'bi bi-person-video3', value: d.teachers },
    { key: 'fewest', icon: 'bi bi-funnel', value: d.places?.fewest },
  ]
  return rows
    .filter((row) => row.key !== 'kept' || Number(row.value) > 0)
    .map((row) => ({
      ...row,
      label: t(`${KEY}.figures.${row.key}`),
      value: number(Number(row.value) || 0),
    }))
})

/** Why no run could start at all, in words the board uses. */
const reasonText = computed(() => {
  const reason = `${data.value?.reason || ''}`
  if (data.value?.meta?.locked_conflict) {
    return t(`${KEY}.reasons.${data.value.meta.kept_only ? 'kept' : 'locked'}`)
  }
  if (reason.startsWith('no rooms')) return t(`${KEY}.reasons.rooms`)
  if (reason.startsWith('no sessions')) return t(`${KEY}.reasons.sessions`)
  if (reason.startsWith('no legal grid')) return t(`${KEY}.reasons.grid`)
  return t(`${KEY}.reasons.other`)
})
</script>

<style scoped>
.rd {
  --tone: var(--ot-brand-500);

  display: grid;
  gap: 10px;
  padding: 12px;
  border: 1px solid color-mix(in srgb, var(--tone) 35%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 5%, var(--ot-surface));
}

.rd.is-good {
  --tone: var(--ot-success);
}

.rd.is-warn {
  --tone: var(--ot-warning);
}

.rd.is-bad {
  --tone: var(--ot-danger);
}

.rd__head {
  display: flex;
  align-items: center;
  gap: 10px;
}

.rd__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--tone) 16%, var(--ot-surface));
  font-size: var(--ot-t-md);
  color: var(--tone);
}

.rd__titles {
  display: grid;
  flex: 1;
  min-width: 0;
}

.rd__titles b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.rd__titles small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.rd__btn {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  min-height: 34px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.rd__btn:disabled {
  opacity: 0.6;
  cursor: progress;
}

.rd__btn:focus-visible,
.rd__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rd__figures {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(96px, 1fr));
  gap: 6px;
  margin: 0;
}

.rd__figure {
  padding: 6px 8px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
}

.rd__figure dt {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.rd__figure dd {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.rd__left {
  display: grid;
  gap: 6px;
}

.rd__left h5 {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.rd__left ul {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rd__left li {
  display: grid;
  gap: 3px;
  padding: 6px 8px;
  border: 1px solid var(--ot-border);
  border-inline-start: 3px solid var(--ot-danger);
  border-radius: 8px;
  background: var(--ot-surface);
}

.rd__left small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rd__course {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.rd__course bdi {
  font-weight: 700;
}

.rd__reasons {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.rd__reasons span {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-warning) 16%, var(--ot-surface));
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.rd__suggest {
  display: grid;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.rd__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.rd__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 0 12px;
  border: 1px dashed color-mix(in srgb, var(--ot-warning) 70%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-warning) 10%, var(--ot-surface));
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.rd__note {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.rd__note.is-bad {
  color: var(--ot-danger);
}

.rd__spin {
  animation: ot-spin 0.9s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
  .rd__spin {
    animation: none;
  }
}
</style>

<template>
  <section class="db" :aria-labelledby="titleId">
    <h3 :id="titleId" class="db__title">
      <i class="bi bi-calculator" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.how`) }}
    </h3>

    <ol class="db__steps">
      <li class="db__step is-plan">
        <div class="db__line">
          <span class="db__label">
            <i
              :class="estimate.source === 'catalogue' ? 'bi bi-book' : 'bi bi-journals'"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.panel.fromPlans`) }}
          </span>
          <strong class="db__value">{{ estimate.plan_students }}</strong>
        </div>
        <ul v-if="cohorts.length" class="db__cohorts">
          <li v-for="(cohort, index) in cohorts" :key="index" :style="{ '--c': index }">
            <span class="db__cohort">
              <code dir="ltr">{{ cohort.program_code || '—' }}</code>
              {{ cohortLabel(cohort) }}
            </span>
            <b>{{ cohort.students }}</b>
          </li>
        </ul>
        <p v-else class="db__none">{{ t(`${KEY}.panel.noCohorts`) }}</p>
      </li>

      <li class="db__step is-returning">
        <span class="db__op" aria-hidden="true">+</span>
        <div class="db__line">
          <span class="db__label">
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
            {{ t(`${KEY}.panel.returning`) }}
          </span>
          <span class="db__formula" dir="ltr">
            {{ estimate.repeaters }} × {{ estimate.repeat_percent }}%
          </span>
          <strong class="db__value">{{ estimate.repeaters_expected }}</strong>
        </div>
      </li>

      <li class="db__step is-total">
        <span class="db__op" aria-hidden="true">=</span>
        <div class="db__line">
          <span class="db__label">
            <i class="bi bi-people-fill" aria-hidden="true"></i>
            {{ t(`${KEY}.panel.expected`) }}
          </span>
          <strong class="db__value db__value--big">{{ estimate.expected }}</strong>
        </div>
      </li>
    </ol>

    <div v-if="kinds.length" class="db__sections">
      <div v-for="kind in kinds" :key="kind" class="db__kind" :class="`is-${kind}`">
        <span class="db__kind-name">
          <i :class="kind === 'theory' ? 'bi bi-easel' : 'bi bi-pc-display'" aria-hidden="true"></i>
          {{ t(`${KEY}.kinds.${kind}`) }}
        </span>
        <span class="db__calc" dir="ltr">
          {{ estimate.expected }} ÷ {{ estimate.capacity[kind] }}
        </span>
        <strong class="db__result">{{ estimate.sections?.[kind] ?? 0 }}</strong>
        <small>{{ t(`${KEY}.panel.perSection`, { seats: estimate.capacity[kind] }) }}</small>
      </div>
      <p class="db__round">{{ t(`${KEY}.panel.roundedUp`) }}</p>
    </div>

    <p v-if="ahead > 0" class="db__note">
      <i class="bi bi-calendar-plus" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.ahead`) }}
    </p>
    <p v-if="estimate.source === 'catalogue'" class="db__note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.catalogueNote`) }}
    </p>
  </section>
</template>

<script setup>
/**
 * How a course's demand was worked out, step by step: the students the
 * study plans send (cohort by cohort), plus the earlier failures times the
 * repeat factor, make the students expected; divided by a section's seats
 * and rounded up, the sections it takes.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/offerings/lib/offerings'

const props = defineProps({
  estimate: { type: Object, required: true },
})

const { t } = useI18n()

const titleId = `db-${Math.random().toString(36).slice(2, 8)}`

const cohorts = computed(() =>
  Array.isArray(props.estimate.cohorts) ? props.estimate.cohorts : [],
)

/** Only the kinds of section the course is taught in. */
const kinds = computed(() =>
  ['theory', 'lab'].filter((kind) => Number(props.estimate.capacity?.[kind]) > 0),
)

const ahead = computed(() => Number(props.estimate.term?.years_ahead) || 0)

function cohortLabel(cohort) {
  const year = t(`${KEY}.row.year`, { year: cohort.level })
  return cohort.catalogue || !cohort.plan_semester
    ? t(`${KEY}.panel.cohortCatalogue`, { year })
    : t(`${KEY}.panel.cohort`, { year, semester: cohort.plan_semester })
}
</script>

<style scoped>
.db {
  display: grid;
  gap: 12px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, #6366f1 22%, var(--ot-border));
  border-radius: 14px;
  background:
    radial-gradient(
      circle at 100% 0,
      color-mix(in srgb, #818cf8 14%, transparent),
      transparent 55%
    ),
    var(--ot-surface);
}

.db__title {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #3730a3;
}

.db__steps {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.db__step {
  position: relative;
  display: grid;
  gap: 6px;
  padding: 10px 12px;
  border-radius: 11px;
  background: var(--ot-surface-2);
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
}

.db__step.is-returning {
  animation-delay: 80ms;
}

.db__step.is-total {
  animation-delay: 160ms;
  background: linear-gradient(135deg, #eef2ff, #e0e7ff);
}

.db__op {
  position: absolute;
  inset-block-start: -13px;
  inset-inline-start: 14px;
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: var(--ot-surface);
  box-shadow: 0 0 0 1px var(--ot-border);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #4f46e5;
}

.db__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
}

.db__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  flex: 1;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.db__formula {
  padding: 2px 8px;
  border-radius: 7px;
  background: color-mix(in srgb, var(--ot-amber) 14%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
  font-variant-numeric: tabular-nums;
}

.db__value {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.db__value--big {
  font-size: var(--ot-t-xl);
  color: #3730a3;
}

.db__cohorts {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.db__cohorts li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 5px 9px;
  border-radius: 8px;
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  animation: ot-settle 360ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--c) * 40ms + 60ms);
}

.db__cohort {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 7px;
  min-width: 0;
}

.db__cohort code {
  padding: 1px 6px;
  border-radius: 6px;
  background: #eef2ff;
  color: #3730a3;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.db__cohorts b {
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.db__none {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.db__sections {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 8px;
}

.db__kind {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 2px 10px;
  padding: 10px 12px;
  border: 1px dashed color-mix(in srgb, #6366f1 30%, var(--ot-border));
  border-radius: 11px;
}

.db__kind-name {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.db__calc {
  grid-row: 2;
  justify-self: start;
  font-family: system-ui, sans-serif;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.db__result {
  grid-row: 1 / span 2;
  grid-column: 2;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #4f46e5;
  font-variant-numeric: tabular-nums;
}

.db__kind small {
  grid-column: 1 / -1;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.db__round {
  grid-column: 1 / -1;
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.db__note {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  padding: 8px 11px;
  border-radius: 9px;
  background: color-mix(in srgb, var(--ot-cyan) 9%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: #0e7490;
}

@media (prefers-reduced-motion: reduce) {
  .db__step,
  .db__cohorts li {
    animation: none;
  }
}
</style>

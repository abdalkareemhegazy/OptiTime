<template>
  <RegisterHead :answer="answer">
    <template #line>
      <RouterLink class="back" :to="{ name: 'study-plans' }">
        <i class="bi bi-arrow-right ot-btn__back" aria-hidden="true"></i>{{ t(`${KEY}.back`) }}
      </RouterLink>
      <template v-if="plan">
        <span class="ot-code" dir="ltr">{{ plan.code }}</span>
        <PlanBadge :state="plan.status" />
      </template>
    </template>

    <template v-if="plan" #actions>
      <div class="acts">
        <PlanPageGuide />
        <p v-if="phone && mayDraw" class="acts__wider">
          <i class="bi bi-laptop" aria-hidden="true"></i>{{ t(`${KEY}.wider`) }}
        </p>
        <AppButton
          v-for="act in acts"
          :key="act.key"
          :icon="act.icon"
          :variant="act.variant"
          @click="emit('act', act.key)"
        >
          {{ t(`${KEY}.acts.${act.key}`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="plan">
      <div class="named">
        <h1 class="named__title">{{ localName(plan) }}</h1>
        <AppSelectField
          v-if="plan.versions.length > 1"
          :aria-label="t(`${KEY}.versions`)"
          class="named__versions"
          icon="bi bi-journals"
          :model-value="plan.id"
          @update:model-value="router.push({ name: 'study-plan', params: { id: $event } })"
        >
          <option v-for="one in plan.versions" :key="one.id" :value="one.id">
            {{
              t(`${KEY}.version`, { code: one.code, state: t(`pages.plans.states.${one.status}`) })
            }}
          </option>
        </AppSelectField>
      </div>
      <p class="facts">
        <span v-for="fact in facts" :key="fact">{{ fact }}</span>
      </p>
      <template v-if="own.length">
        <RegisterFigures
          :chosen="shown.kind || 'all'"
          :figures="figures"
          :label="t(`${KEY}.figures.label`)"
          @pick="pick('kind', $event === 'all' ? '' : $event)"
        />
      </template>
      <RegisterReasons
        v-if="reasons.length"
        :chosen="shown.lack"
        :reasons="reasons"
        :title="t(`${KEY}.reasonsTitle`)"
        @pick="emit('reason', $event)"
      />
    </template>
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterReasons from '@/components/register/RegisterReasons.vue'
import { usePlanReport } from '@/features/plans/model/composables/usePlanReport'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'
import PlanPageGuide from '@/features/plans/ui/components/plan/PlanPageGuide.vue'
import PlanBadge from '@/features/plans/ui/components/register/PlanBadge.vue'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import { mediumDate } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * The head of a plan: whom it is for and who follows it, whether it can be
 * approved or what holds it back, its courses by kind, and what may be done
 * with it, the next step first.
 */
const KEY = 'pages.plans.page'
const LOOKS = {
  all: { icon: 'bi bi-journal-bookmark' },
  required: { icon: 'bi bi-check2-square', tone: 'var(--ot-brand-600)' },
  elective: { icon: 'bi bi-ui-checks-grid', tone: 'var(--ot-seal)' },
}

const props = defineProps({
  /** Too narrow to draw on: where it can be done is said instead. */
  phone: { type: Boolean, default: false },
})
const emit = defineEmits(['act', 'reason'])

const router = useRouter()
const { t, counted, forWhom } = usePlanWords()
const { reason } = usePlanReport()
const { plan, map, own, kinds, shown, pick } = useRequirements()

const draft = computed(() => plan.value?.status === 'draft')
const errors = computed(() => plan.value?.report.errors.length ?? 0)
const mayDraw = computed(() => draft.value && plan.value.can.draw)

/** Until the next approved plan of the programme begins. */
const until = computed(() => {
  const { versions, effective_from_year: year } = plan.value
  const later = versions.filter((one) => one.status === 'active' && one.effective_from_year > year)
  return later.length ? Math.min(...later.map((one) => one.effective_from_year)) - 1 : null
})
const view = computed(() => ({
  state: plan.value.status,
  year: plan.value.effective_from_year,
  until: until.value,
}))

const answer = computed(() => {
  if (!plan.value) return null
  const { status, students } = plan.value
  if (status === 'archived') return said('archived', 'quiet', 'bi bi-archive')
  if (status === 'active') {
    return {
      ...said('active', 'ready', 'bi bi-patch-check'),
      title: counted(`${KEY}.head.active`, students, { zero: true }),
      text: t(`${KEY}.head.activeText`, { whom: forWhom(view.value) }),
    }
  }
  if (!own.value.length)
    return said(mayDraw.value ? 'emptyDraw' : 'empty', 'quiet', 'bi bi-journal-plus')
  if (errors.value) {
    return {
      key: 'errors',
      tone: 'held',
      icon: 'bi bi-exclamation-lg',
      title: counted('pages.plans.standing.errors', errors.value),
      text: t(`${KEY}.head.errorsText`),
    }
  }
  const warnings = plan.value.report.warnings.length
  return {
    ...said('ready', 'ready', 'bi bi-check-lg'),
    text: warnings ? counted(`${KEY}.head.readyWarnings`, warnings) : t(`${KEY}.head.readyText`),
  }
})
const said = (key, tone, icon) => ({
  key,
  tone,
  icon,
  title: t(`${KEY}.head.${key}`),
  text: t(`${KEY}.head.${key}Text`),
})

const facts = computed(() => {
  const {
    program,
    total_credit_hours: hours,
    cloned_from: from,
    approved_by: by,
    approved_at: at,
  } = plan.value
  return [
    localName(program),
    forWhom(view.value),
    t(`${KEY}.holds`, {
      hours: counted('pages.plans.hours', hours),
      courses: counted('pages.plans.courses', own.value.length, { zero: true }),
    }),
    from && t('pages.plans.clonedFrom', { code: from.code }),
    by && t(`${KEY}.approved`, { name: localName(by), date: mediumDate(at) }),
  ].filter(Boolean)
})

const acts = computed(() => {
  const { status, can } = plan.value
  const ready = draft.value && !errors.value && own.value.length > 0
  const list = [
    ready && can.activate && { key: 'activate', icon: 'bi bi-patch-check' },
    mayDraw.value && !props.phone && { key: 'draw', icon: 'bi bi-pencil' },
    status !== 'draft' && can.clone && { key: 'clone', icon: 'bi bi-copy' },
    can.update && { key: 'details', icon: 'bi bi-card-text' },
    status === 'active' && can.activate && { key: 'archive', icon: 'bi bi-archive' },
    can.delete && { key: 'delete', icon: 'bi bi-trash3' },
  ].filter(Boolean)
  // The next step is the one in colour; taking something away is said in red.
  return list.map((act, at) => ({
    ...act,
    variant:
      at === 0 && act.key !== 'details' ? 'primary' : act.key === 'delete' ? 'danger' : 'ghost',
  }))
})

const figures = computed(() =>
  [{ key: 'all', count: own.value.length }, ...kinds.value].map(({ key, count }) => ({
    key,
    count,
    ...LOOKS[key],
    label: t(`${KEY}.figures.${key}`),
    note: t(`${KEY}.figures.${key}Note`),
  })),
)
const reasons = computed(() => {
  const counts = new Map()
  for (const row of map.value?.rows ?? []) counts.set(row.code, (counts.get(row.code) ?? 0) + 1)
  return [...counts].map(([key, count]) => ({ key, count, label: reason(key) }))
})
</script>

<style scoped>
.back {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  color: var(--ot-brand-700);
  text-decoration: none;
}

.back:focus-visible {
  border-radius: var(--ot-r-xs);
  outline: none;
  box-shadow: var(--ot-ring);
}

.named {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-2) var(--ot-s-4);
}

.named__title {
  margin: 0;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-3);
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.facts > span + span::before {
  content: '·';
  margin-inline-end: var(--ot-s-3);
  color: var(--ot-text-faint);
}

.acts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: var(--ot-s-2);
}

.named__versions {
  flex: 0 1 240px;
}

.acts__wider {
  display: flex;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (hover: hover) and (pointer: fine) {
  .back:hover {
    text-decoration: underline;
  }
}
</style>

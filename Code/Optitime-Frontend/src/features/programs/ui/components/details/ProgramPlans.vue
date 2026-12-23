<template>
  <AppEmpty
    v-if="!view.plans.length"
    icon="bi bi-journals"
    :text="t(`${KEY}.plansNoneText`)"
    :title="t(`${KEY}.plansNone`)"
  />
  <div v-else class="plans">
    <p v-if="view.lacks.includes('noPlan')" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ t(`${KEY}.lacks.noPlan`) }}
    </p>
    <ul class="ot-lines">
      <li v-for="plan in view.plans" :key="plan.id">
        <component
          :is="can.plans.value ? 'router-link' : 'div'"
          class="plan"
          :to="can.plans.value ? `/admin/study-plans/${plan.id}` : undefined"
        >
          <span class="plan__name">
            <b>{{ localName(plan) }}</b>
            <small>
              {{ t(`${KEY}.planFrom`, { year: plan.effective_from_year }) }} ·
              {{ counted('pages.programs.hours', plan.total_credit_hours) }}
            </small>
          </span>
          <span class="ot-badge" :class="LOOKS[plan.status]">
            {{ t(`pages.plans.states.${plan.status}`) }}
          </span>
          <i v-if="can.plans.value" class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
        </component>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { usePrograms } from '@/features/programs/model/composables/useProgramRegister'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/** A programme's study plans, the newest first, each a press from its own page. */
const KEY = 'pages.programs.details'
const LOOKS = { active: 'is-success', draft: 'is-warning', archived: 'is-plain' }

defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can } = usePrograms()
</script>

<style scoped>
.plans {
  display: grid;
  gap: var(--ot-s-4);
}

.plan {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  min-block-size: var(--ot-control-lg);
  padding: var(--ot-s-3) var(--ot-s-4);
  color: inherit;
  text-decoration: none;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.plan__name {
  display: grid;
  flex: 1;
  min-inline-size: 0;
}

.plan__name b {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.plan__name small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

a.plan:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  a.plan:hover {
    background: var(--ot-surface-2);
  }
}
</style>

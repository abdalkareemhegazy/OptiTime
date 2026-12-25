<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.plan`) }}</th>
        <th scope="col" class="is-for">{{ t(`${KEY}.facts.for`) }}</th>
        <th scope="col" class="is-students is-num">{{ t(`${KEY}.facts.students`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
        <th scope="col" class="is-standing">{{ t(`${KEY}.facts.standing`) }}</th>
      </tr>
    </thead>
    <tbody v-for="{ program, rows } in groups" :key="program.id">
      <tr class="ot-reg__group">
        <th
          colspan="6"
          scope="rowgroup"
          :style="{ '--tint': program.color || 'var(--ot-border-strong)' }"
        >
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <span class="ot-code" dir="ltr">{{ program.code }}</span>
            <span class="ot-reg__heading">{{ program.name }}</span>
            <span v-if="!program.isOpen" class="ot-reg__sub">{{ t(`${KEY}.closed`) }}</span>
            <span v-else-if="program.uncovered" class="ot-lack">{{ t(`${KEY}.noApproved`) }}</span>
            <span class="ot-reg__tally">
              {{ counted(`${KEY}.shown`, program.count, { zero: true }) }} ·
              {{ counted(`${KEY}.students`, program.students, { zero: true }) }}
            </span>
            <AppButton
              v-if="canCreate"
              :aria-label="t(`${KEY}.newFor`, { name: program.name })"
              icon="bi bi-plus-lg"
              size="small"
              @click="emit('create', program.id)"
            >
              {{ t(`${KEY}.new`) }}
            </AppButton>
          </div>
        </th>
      </tr>
      <tr
        v-for="(view, index) in rows"
        :key="view.id"
        class="ot-reg__row"
        :data-row="view.id"
        :style="{ '--i': index }"
        @click="emit('open', view.id)"
      >
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openPlan`, { plan: `${view.code} ${view.name}` })"
          >
            {{ view.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span class="ot-reg__under">{{ holds(view) }}</span>
        </td>
        <td class="is-for">{{ forWhom(view) }}</td>
        <td class="is-students is-num">
          <span v-if="view.state === 'active'">{{ number(view.students) }}</span>
          <span v-else class="ot-reg__under">{{ t(`${KEY}.nobody`) }}</span>
        </td>
        <td><PlanBadge :state="view.state" /></td>
        <td><PlanStanding :view="view" /></td>
      </tr>
      <tr v-if="!rows.length" class="ot-reg__bare">
        <td colspan="6">{{ t(`${KEY}.noPlans`) }}</td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'
import PlanBadge from '@/features/plans/ui/components/register/PlanBadge.vue'
import PlanStanding from '@/features/plans/ui/components/register/PlanStanding.vue'
import { number } from '@/lib/formats'

/**
 * The plans as a table: a row each under its programme, newest first, its
 * values said in words. A programme's heading has the press for a new plan of
 * it; a row pressed opens the plan.
 */
const KEY = 'pages.plans'

defineProps({
  /** @type {Array<{ program: any, rows: any[], bare: boolean }>} */
  groups: { type: Array, required: true },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, forWhom, holds } = usePlanWords()
</script>

<style scoped>
.is-code {
  inline-size: 150px;
}

.is-for {
  inline-size: 210px;
}

.is-students {
  inline-size: 96px;
}

.is-state {
  inline-size: 128px;
}

.is-standing {
  inline-size: 200px;
}

/* Narrower: what its page says anyway leaves the table. */
@container register (max-width: 1000px) {
  .is-for {
    display: none;
  }
}

@container register (max-width: 800px) {
  .is-students {
    display: none;
  }
}
</style>

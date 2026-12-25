<template>
  <section v-for="{ program, rows } in groups" :key="program.id">
    <h3 class="ot-cards__head" :style="{ '--tint': program.color || 'var(--ot-border-strong)' }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ program.name }}</span>
      <span class="ot-reg__tally">{{
        counted(`${KEY}.shown`, program.count, { zero: true })
      }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in rows" :key="view.id" :style="{ '--i': index }">
        <button type="button" class="ot-card" :data-row="view.id" @click="emit('open', view.id)">
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ forWhom(view) }}</span>
            <span v-if="view.state === 'active'">{{
              counted(`${KEY}.students`, view.students, { zero: true })
            }}</span>
            <span>{{ holds(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <PlanBadge :state="view.state" />
            <PlanStanding :view="view" />
          </span>
        </button>
      </li>
      <li class="ot-cards__more">
        <span v-if="!program.isOpen" class="ot-cards__why">{{ t(`${KEY}.closed`) }}</span>
        <span v-else-if="program.uncovered" class="ot-cards__why ot-lack">{{
          t(`${KEY}.noApproved`)
        }}</span>
        <span v-else-if="!rows.length" class="ot-cards__why">{{ t(`${KEY}.noPlans`) }}</span>
        <AppButton
          v-if="canCreate"
          :aria-label="t(`${KEY}.newFor`, { name: program.name })"
          icon="bi bi-plus-lg"
          size="small"
          @click="emit('create', program.id)"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'
import PlanBadge from '@/features/plans/ui/components/register/PlanBadge.vue'
import PlanStanding from '@/features/plans/ui/components/register/PlanStanding.vue'

/** The plans on a phone: a short card each under its programme, then what it lacks and the press for another. */
const KEY = 'pages.plans'

defineProps({
  groups: { type: Array, required: true },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, forWhom, holds } = usePlanWords()
</script>

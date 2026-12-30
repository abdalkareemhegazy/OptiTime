<template>
  <div class="ot-about">
    <RegisterWait v-if="loading" :rows="5" />
    <p v-else-if="failed" class="ot-note is-danger" role="alert">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.failed`) }}</span>
      <AppButton class="ot-note__press" size="small" variant="quiet" @click="reload()">
        {{ t('pages.equipment.empty.retry') }}
      </AppButton>
    </p>

    <ol v-else class="story">
      <li
        v-for="(step, index) in steps"
        :key="step.id || step.kind"
        class="story__step"
        :style="{ '--i': index, '--ink': step.ink }"
      >
        <span class="story__mark" aria-hidden="true"><i :class="step.icon"></i></span>
        <span class="ot-entry__words">
          <RouterLink
            v-if="step.report && can.upkeep.value"
            class="ot-link"
            :to="{ name: 'maintenance-management', query: { report: step.report } }"
          >
            {{ step.title }}
          </RouterLink>
          <b v-else>{{ step.title }}</b>
          <span v-if="step.note">{{ step.note }}</span>
          <small v-if="step.more">{{ step.more }}</small>
          <small>{{ step.when }}</small>
        </span>
      </li>
    </ol>
  </div>
</template>

<script setup>
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useReading } from '@/api/useFresh'
import AppButton from '@/components/common/AppButton.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { equipmentService } from '@/features/equipment/api/equipment.service'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useStoryWords } from '@/features/equipment/model/composables/useStoryWords'

/**
 * Everything that happened to a unit, the latest first: bought, moved, lent
 * and brought back, broken and mended, given to a lecture, looked for in
 * each stock-take, each with when, who did it and what they wrote.
 */
const KEY = 'pages.equipment.story'

const props = defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()
const { can } = useEquipment()
const line = useStoryWords()

const { data, loading, failed, reload } = useReading(
  (get) => equipmentService.getStory(props.view.id, get),
  { of: () => props.view.id },
)
// Something was done to it from here, or it came changed.
watch(() => props.view.row, reload)

const steps = computed(() =>
  (data.value ?? []).map((step) => ({
    id: step.id,
    kind: step.kind,
    report: step.report_id,
    ...line(step, props.view),
  })),
)
</script>

<style scoped>
.story {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* One line runs down through the marks, from the latest to the day it came. */
.story__step {
  position: relative;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  gap: var(--ot-s-3);
  padding-block-end: var(--ot-s-5);
  font-size: var(--ot-t-sm);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 10) * 40ms);
}

.story__step:not(:last-child)::before {
  content: '';
  position: absolute;
  inset-block: var(--ot-control-sm) 0;
  inset-inline-start: calc(var(--ot-control-sm) / 2);
  inline-size: 1px;
  background: var(--ot-border);
}

.story__mark {
  display: grid;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border: 1px solid var(--ot-border);
  border-radius: 50%;
  background: var(--ot-surface);
  color: var(--ink, var(--ot-brand-600));
}

.story__step .ot-entry__words {
  align-content: start;
  padding-block-start: var(--ot-s-1);
}

@media (prefers-reduced-motion: reduce) {
  .story__step {
    animation: none;
  }
}
</style>

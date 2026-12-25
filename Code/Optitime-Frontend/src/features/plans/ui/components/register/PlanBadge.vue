<template>
  <span class="ot-badge" :class="LOOKS[state]">{{ t(`pages.plans.states.${state}`) }}</span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATE_LOOKS as LOOKS } from '@/features/plans/lib/planView'

/** Whether a plan is followed, still drawn, or replaced. */
defineProps({ state: { type: String, required: true } })
const { t } = useI18n()
</script>

<template>
  <span class="ot-badge" :class="STATUS_LOOKS[unit.status]">
    {{ t(`pages.equipment.statuses.${unit.status}`) }}
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATUS_LOOKS } from '@/features/equipment/lib/equipment'

/** The state a unit is in: a word and its colour. */
defineProps({ unit: { type: Object, required: true } })
const { t } = useI18n()
</script>

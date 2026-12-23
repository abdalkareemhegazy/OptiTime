<template>
  <span class="ot-badge" :class="LOOKS[view.state]">
    {{ t(`pages.programs.badge.${view.state}`) }}
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATE_LOOKS as LOOKS } from '@/features/programs/lib/programView'

/** Whether a programme takes students, and has what they need. */
defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()
</script>

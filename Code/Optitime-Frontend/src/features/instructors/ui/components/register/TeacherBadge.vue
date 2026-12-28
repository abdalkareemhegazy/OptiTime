<template>
  <span class="ot-badge" :class="LOOKS[state]">{{ t(`pages.teachers.badge.${state}`) }}</span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATE_LOOKS as LOOKS } from '@/features/instructors/lib/teacherView'

/** How a teacher's hours stand against what was agreed, or that the account is off. */
defineProps({ state: { type: String, required: true } })
const { t } = useI18n()
</script>

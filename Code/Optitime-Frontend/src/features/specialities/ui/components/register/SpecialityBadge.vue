<template>
  <span class="ot-badge" :class="LOOKS[state]">{{ t(`pages.specialities.state.${state}`) }}</span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATE_LOOKS as LOOKS } from '@/features/specialities/lib/specialityView'

/** Whether a speciality is in use, waiting for its first teacher, or switched off, with teachers still under it or none. */
defineProps({ state: { type: String, required: true } })
const { t } = useI18n()
</script>

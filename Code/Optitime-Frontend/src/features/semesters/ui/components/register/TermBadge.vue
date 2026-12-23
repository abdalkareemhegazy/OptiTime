<template>
  <span class="ot-badge" :class="LOOKS[state]">{{
    t(`pages.semestersManagement.state.${state}`)
  }}</span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { TERM_LOOKS as LOOKS } from '@/features/semesters/lib/termView'

/** Where a term stands: the current one, running, still to come, over, or with no days yet. */
defineProps({ state: { type: String, required: true } })
const { t } = useI18n()
</script>

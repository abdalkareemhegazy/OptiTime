<template>
  <span class="ot-badge" :class="STATE_LOOKS[view.state]">
    {{ t(`pages.organization.badge.${view.state}.${view.kind}`) }}
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATE_LOOKS } from '@/features/organization/lib/structureView'

/** Whether a faculty, department or office is open, and led by someone who holds the post. */
defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()
</script>

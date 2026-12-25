<template>
  <span v-if="view.archived" class="offer is-none">—</span>
  <span v-else-if="view.confirmed" class="ot-badge offer" :class="LOOKS.confirmed">
    <i class="bi bi-lock-fill" aria-hidden="true"></i>{{ t(`${KEY}.confirmed`) }}
  </span>
  <span v-else-if="view.offered" class="ot-badge offer" :class="LOOKS.draft">{{
    t(`${KEY}.draft`)
  }}</span>
  <span v-else class="ot-badge offer">{{ t(`${KEY}.none`) }}</span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { OFFER_LOOKS as LOOKS } from '@/features/courses/lib/courseView'

/** Whether a course is offered this term, in words: offered, offered and confirmed, or not. */
const KEY = 'pages.coursesManagement.register.offer'

defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()
</script>

<style scoped>
.offer.is-none {
  color: var(--ot-text-faint);
}
</style>

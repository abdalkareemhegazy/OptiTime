<template>
  <span class="ready">
    <span class="ot-badge" :class="LOOKS[view.state]">{{ said }}</span>
    <small v-if="view.state === 'blocked' && view.blockers.length > 1" class="ready__more">
      {{ t(`${KEY}.more`, { count: view.blockers.length - 1 }) }}
    </small>
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { READINESS_LOOKS as LOOKS } from '@/features/courses/lib/courseView'

/**
 * Whether the timetable will take a course, in words: ready, ready once
 * offered, out of use, or the first thing that keeps it out (and how many
 * more there are).
 */
const KEY = 'pages.coursesManagement.register.readiness'

const props = defineProps({ view: { type: Object, required: true } })
const { t } = useI18n()

const said = computed(() =>
  props.view.state === 'blocked'
    ? t(`pages.coursesManagement.register.reasons.${props.view.blockers[0].key}`)
    : t(`${KEY}.${props.view.state}`),
)
</script>

<style scoped>
.ready {
  display: inline-grid;
  justify-items: start;
  gap: var(--ot-s-half);
}

.ready__more {
  padding-inline: var(--ot-s-2);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-danger);
}
</style>

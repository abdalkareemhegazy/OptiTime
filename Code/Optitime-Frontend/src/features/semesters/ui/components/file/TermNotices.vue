<template>
  <TransitionGroup
    v-if="editor.notices.length"
    tag="div"
    name="ot-list"
    class="notices"
    role="status"
  >
    <p
      v-for="notice in editor.notices"
      :key="notice.key"
      class="ot-note"
      :class="LOOKS[notice.tone]"
    >
      <i :class="ICONS[notice.tone]" aria-hidden="true"></i>{{ say(notice) }}
    </p>
  </TransitionGroup>
</template>

<script setup>
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'

/**
 * What saving the term would change beyond it, said before it is saved:
 * another term switched off, none left current, days shared with another
 * term, lectures already placed on days that move.
 */
const KEY = 'pages.semestersManagement.editor.notices'
const LOOKS = { hard: 'is-danger', warn: 'is-warning', info: '' }
const ICONS = {
  hard: 'bi bi-exclamation-octagon',
  warn: 'bi bi-exclamation-triangle',
  info: 'bi bi-info-circle',
}

defineProps({
  /** The reactive object useSemesterEditor returns. */
  editor: { type: Object, required: true },
})

const { t, counted } = useTermWords()

const say = (notice) =>
  notice.key === 'datesWithWork'
    ? counted(`${KEY}.datesWithWork`, notice.count)
    : t(`${KEY}.${notice.key}`, { code: notice.code ?? '' })
</script>

<style scoped>
.notices {
  display: grid;
  gap: var(--ot-s-2);
}
</style>

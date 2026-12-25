<template>
  <section v-for="group in groups" :key="group.key" class="cards">
    <h3 class="ot-cards__head">
      <span class="ot-reg__heading">{{ group.name }}</span>
      <span class="ot-reg__tally">{{ counted(COURSES, group.courses.length) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(course, index) in group.courses" :key="course.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === course.id }"
          @click="emit('open', course.id)"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ course.code }}</span>
            <span class="ot-card__name">{{ course.name }}</span>
          </span>
          <span v-for="lack in course.lacks" :key="lack" class="ot-lack">
            {{ t(`pages.requirements.lacks.${lack}`) }}
          </span>
          <span class="cards__needs">
            <span class="cards__label">{{ t(`${KEY}.needs`) }}</span>
            <span><NeedsSaid :course="course" /></span>
          </span>
          <span v-if="course.opens.length" class="cards__needs">
            <span class="cards__label">{{ t(`${KEY}.opens`) }}</span>
            <span>{{ counted(COURSES, course.opens.length) }}</span>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import NeedsSaid from '@/features/requirements/ui/components/table/NeedsSaid.vue'
import { useCounted } from '@/lib/useCounted'

/** The courses on a phone, a short card each: what it needs before it, and how many it opens. */
const KEY = 'pages.requirements.table'
const COURSES = 'pages.requirements.courses'

defineProps({
  /** As for the table. */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t } = useI18n()
const counted = useCounted()
</script>

<style scoped>
.cards {
  --tint: var(--ot-brand-500);
}

.cards__needs {
  display: grid;
  grid-template-columns: 5.5em minmax(0, 1fr);
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
}

.cards__label {
  color: var(--ot-text-faint);
}
</style>

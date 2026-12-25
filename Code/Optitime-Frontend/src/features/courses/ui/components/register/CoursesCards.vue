<template>
  <section v-for="group in groups" :key="`${page}-${group.key}`">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ group.title }}</span>
      <span class="ot-reg__tally">{{ counted(SHOWN, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === view.id }"
          :data-row="view.id"
          @click="emit('open', view.id)"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ year(view) }}</span>
            <span>{{ credits(view) }}</span>
            <span :class="{ 'ot-lack': !view.sectionsCount }">
              {{ counted(`${ROW}.sections`, view.sectionsCount) }}
            </span>
            <span :class="{ 'ot-lack': view.sectionsCount && !view.teachersCount }">
              {{ counted(`${ROW}.teachers`, view.teachersCount) }}
            </span>
          </span>
          <span class="ot-card__badges">
            <OfferBadge :view="view" />
            <ReadinessBadge :view="view" />
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { useRegisterWords } from '@/features/courses/model/composables/useRegisterWords'
import OfferBadge from '@/features/courses/ui/components/register/OfferBadge.vue'
import ReadinessBadge from '@/features/courses/ui/components/register/ReadinessBadge.vue'

/**
 * The register's page on a phone: a short card a course, under its
 * department; the same values as the table's, in a sentence. Pressed, it
 * opens the course's details.
 */
const SHOWN = 'pages.coursesManagement.register.bar.shown'
const ROW = 'pages.coursesManagement.register.row'

defineProps({
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  page: { type: Number, default: 1 },
})
const emit = defineEmits(['open'])

const { counted, year, credits } = useRegisterWords()
</script>

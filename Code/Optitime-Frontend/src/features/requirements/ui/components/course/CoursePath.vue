<template>
  <ol class="path">
    <li
      v-for="(year, at) in years"
      :key="year.key"
      class="path__year"
      :class="{ 'is-here': year.here }"
      :style="{ '--i': at }"
    >
      <h4 class="path__title">{{ year.name }}</h4>
      <ul class="ot-lines">
        <li v-for="one in year.courses" :key="one.id">
          <CourseRow
            :course="one"
            :note="relation(one, course)"
            :side="sideOf(one, course)"
            :still="one.id === course.id"
            @click="one.id !== course.id && choose(one.id)"
          />
        </li>
      </ul>
    </li>
  </ol>
</template>

<script setup>
import { computed } from 'vue'
import { pathOf, sideOf } from '@/features/requirements/lib/mapData'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'

/**
 * A course's path down a phone: year after year, what it hangs on, the course
 * itself, and what hangs on it, each saying what it is to it.
 */
const props = defineProps({ course: { type: Object, required: true } })

const { map, choose } = useRequirements()
const { stageOf, relation } = useRequirementWords()
const ORDER = { before: 0, itself: 1, after: 2 }

const years = computed(() => {
  const { course } = props
  const path = pathOf(course)
  const courses = map.value.courses.filter((one) => path.has(one.id))
  const order = (one) => ORDER[sideOf(one, course)]
  return [...new Set(courses.map((one) => one.stage))]
    .sort((a, b) => (a ?? Infinity) - (b ?? Infinity))
    .map((year) => ({
      key: year ?? 'none',
      name: stageOf(year),
      here: year === course.stage,
      courses: courses.filter((one) => one.stage === year).sort((a, b) => order(a) - order(b)),
    }))
})
</script>

<style scoped>
.path {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
  margin: 0;
  padding: 0;
  padding-inline-start: var(--ot-s-5);
  list-style: none;
}

/* The line the years stand on. */
.path::before {
  content: '';
  position: absolute;
  inset-block: var(--ot-s-2);
  inset-inline-start: calc(var(--ot-s-2) - 1px);
  inline-size: 2px;
  background: var(--ot-border);
  transform-origin: top;
  animation: ot-margin var(--ot-d-scene) var(--ot-ease-out) both;
}

.path__year {
  position: relative;
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 70ms);
}

.path__year::before {
  content: '';
  position: absolute;
  inset-block-start: var(--ot-s-1);
  inset-inline-start: calc(var(--ot-s-5) * -1 + var(--ot-s-half));
  inline-size: var(--ot-s-3);
  block-size: var(--ot-s-3);
  border: 2px solid var(--ot-border-strong);
  border-radius: 50%;
  background: var(--ot-surface);
}

.path__year.is-here::before {
  border-color: var(--ot-brand-700);
  background: var(--ot-brand-700);
}

.path__title {
  margin: 0 0 var(--ot-s-2);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

@media (prefers-reduced-motion: reduce) {
  .path::before,
  .path__year {
    animation: none;
  }
}
</style>

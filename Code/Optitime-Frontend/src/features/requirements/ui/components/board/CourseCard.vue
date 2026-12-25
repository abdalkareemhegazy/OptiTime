<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <span class="ot-code" dir="ltr">{{ course.code }}</span>
        <h3 class="ot-form__title">{{ localName(course) }}</h3>
        <p v-if="isFixed(course)" class="ot-form__hint">
          {{ t(`${KEY}.why.theirs`, { to: localName(course) }) }}
        </p>
      </header>
      <YearField v-if="!isStill(course)" :course="course" />
      <component :is="board.sheet.courseFields" v-if="board.sheet.courseFields" :course="course" />
      <AppButton v-if="course.brought" class="back" icon="bi bi-x-lg" @click="board.erase()">
        {{ t(`${KEY}.course.unbring`) }}
      </AppButton>
    </section>

    <section v-for="list in lists" :key="list.key" class="ot-form__group">
      <h4 class="part">{{ t(`${KEY}.course.${list.key}`) }}</h4>
      <ul class="ot-lines">
        <li v-for="one in list.ties" :key="one.tie.key">
          <CourseRow
            :course="one.course"
            :note="t(`${KEY}.pens.${penOf(one.tie)}`)"
            @click="board.choose(one.tie.key)"
          />
        </li>
      </ul>
    </section>
    <p v-if="!lists.length" class="ot-paper__sub">
      {{ t(`${KEY}.course.${course.brought ? 'broughtHint' : 'noLines'}`) }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { isFixed, isStill, penOf } from '@/features/requirements/lib/drawing'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import YearField from '@/features/requirements/ui/components/board/YearField.vue'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'
import { localName } from '@/lib/names'

/** The card of a course on the board: its year, and each of its lines, pressed to open the line's own card. */
const KEY = 'pages.requirements.board'

const props = defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const board = useBoard()

const lists = computed(() => {
  const { id } = props.course
  const { courses, lines, pairs } = board.drawing
  const named = (tie, other) => ({
    tie,
    course: { code: courses.get(other).code, name: board.nameOf(other) },
  })
  return [
    {
      key: 'before',
      ties: lines.filter((line) => line.to === id).map((line) => named(line, line.from)),
    },
    {
      key: 'after',
      ties: lines.filter((line) => line.from === id).map((line) => named(line, line.to)),
    },
    {
      key: 'equals',
      ties: pairs
        .filter((pair) => [pair.from, pair.to].includes(id))
        .map((pair) => named(pair, pair.from === id ? pair.to : pair.from)),
    },
  ].filter((list) => list.ties.length)
})
</script>

<style scoped>
.back {
  justify-self: start;
}

.part {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}
</style>

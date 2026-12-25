<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ title }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.hint`) }}</p>
      </header>
      <AppTextField
        ref="box"
        v-model="text"
        :aria-label="title"
        class="sheet"
        :placeholder="t(`${KEY}.placeholder`)"
        :rows="7"
        spellcheck="false"
        wrap="off"
      />
      <AppButton
        v-if="plan.courses.length"
        block
        icon="bi bi-check2"
        variant="primary"
        @click="board.paste(plan)"
      >
        {{ t(`${KEY}.${plan.lines ? 'addBoth' : 'add'}`, { courses, lines }) }}
      </AppButton>
      <AppButton
        v-else-if="!text.trim()"
        block
        icon="bi bi-table"
        @click="text = t(`${KEY}.sample`)"
      >
        {{ t(`${KEY}.trySample`) }}
      </AppButton>

      <ul v-if="notes.length" class="ot-form__notes">
        <li v-for="note in notes" :key="note" class="ot-note is-seal">
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ note }}
        </li>
      </ul>
    </section>

    <section v-if="plan.courses.length" class="ot-form__group">
      <h4 class="read">{{ t(`${KEY}.read`) }}</h4>
      <ul class="ot-lines">
        <li v-for="one in listed" :key="one.id">
          <CourseRow :course="one" :note="one.note" still />
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { codeIn, readPlan } from '@/features/requirements/lib/pastedPlan'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'
import { localName } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'

/**
 * A plan copied from a sheet or a document, pasted as it is: what was read of
 * it is shown before any of it is put on the board.
 */
const BOARD = 'pages.requirements.board'
const KEY = `${BOARD}.paste`
/** As many of one thing as are named; the rest are counted. */
const NAMED = 3

const { t } = useI18n()
const { stageOf, counted } = useRequirementWords()
const board = useBoard()
const { stage } = board.adding

const title = stage === null ? t(`${KEY}.title`) : t(`${KEY}.titleTo`, { year: stageOf(stage) })
const text = ref('')
const box = ref(null)
onMounted(() => box.value.focus())

const read = computed(() => readPlan(text.value))
/** The drawing as it would be with them. */
const plan = computed(() => board.pasted(read.value.rows, board.elsewhere?.courses ?? []))

const courses = computed(() => counted('pages.requirements.courses', plan.value.courses.length))
const lines = computed(() => counted(`${BOARD}.lines`, plan.value.lines))
const together = (names) => names.join(t(`${KEY}.comma`))
const some = (names) => together(names.slice(0, NAMED))

/** What was read: each course as it would be on the board, and what would be before it. */
const listed = computed(() => {
  const { courses: all, lines: ties } = plan.value.drawing
  return plan.value.courses.map(({ id, how }) => {
    const course = all.get(id)
    const before = ties.filter((line) => line.to === id).map((line) => all.get(line.from).code)
    return {
      id,
      code: course.code,
      name: localName({ ...course, code: '' }) || t(`${KEY}.noName`),
      note: [
        how === 'theirs' ? localName(course.department) : t(`${KEY}.how.${how}`),
        stageOf(course.stage),
        before.length && t(`${KEY}.after`, { courses: together(before.map(isolateCode)) }),
      ]
        .filter(Boolean)
        .join(' · '),
    }
  })
})

/** What would not be on the board, and why. */
const notes = computed(() => {
  const { missing, refused, drawing } = plan.value
  const { unread } = read.value
  const nameOf = (id) => localName(drawing.courses.get(id))
  return [
    missing.length &&
      t(`${KEY}.missing`, {
        courses: some(missing.map((one) => (codeIn(one) ? isolateCode(one) : `«${one}»`))),
      }),
    unread.length &&
      plan.value.courses.length &&
      counted(`${KEY}.unread`, unread.length).concat(' ', some(unread.map((one) => `«${one}»`))),
    !plan.value.courses.length && text.value.trim() && t(`${KEY}.nothing`),
    ...refused.slice(0, NAMED).map(({ from, to, why }) =>
      t(`${KEY}.refused`, {
        why: t(`${BOARD}.why.${why}`, { from: nameOf(from), to: nameOf(to) }),
      }),
    ),
  ].filter(Boolean)
})
</script>

<style scoped>
.sheet :deep(.ot-input) {
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  tab-size: 4;
  white-space: pre;
  overflow-x: auto;
}

.read {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}
</style>

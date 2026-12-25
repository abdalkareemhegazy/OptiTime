<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ board.nameOf(course.id) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.course.newHint`) }}</p>
      </header>
      <AppTextField
        ref="code"
        :error="errorOf('code')"
        :label="t(`${KEY}.course.code`)"
        ltr
        :maxlength="50"
        :model-value="course.code"
        @update:model-value="write('code', codeText($event))"
      >
        <template v-if="next && !course.code" #aside>
          <button
            type="button"
            class="ot-link"
            :title="t(`${KEY}.course.nextHint`)"
            @click="useNext"
          >
            {{ t(`${KEY}.course.next`, { code: isolateCode(next) }) }}
          </button>
        </template>
      </AppTextField>
      <AppTextField
        v-for="field in NAMES"
        :key="field.name"
        :error="errorOf(field.name)"
        :label="t(`${KEY}.course.${field.label}`)"
        :ltr="field.ltr"
        :maxlength="MAX_NAME"
        :model-value="course[field.name]"
        @update:model-value="write(field.name, $event)"
      />
      <AppSelectField
        :label="t(`${KEY}.course.category`)"
        :model-value="course.category"
        @update:model-value="write('category', $event)"
      >
        <option v-for="kind in CATEGORIES" :key="kind" :value="kind">
          {{ t(`pages.coursesManagement.categories.${kind}`) }}
        </option>
      </AppSelectField>
      <div class="hours">
        <AppTextField
          v-for="field in HOURS"
          :key="field.name"
          :error="errorOf(field.name)"
          :label="t(`${KEY}.course.${field.label}`)"
          ltr
          :maxlength="2"
          :model-value="String(course[field.name])"
          type="number"
          @update:model-value="write(field.name, $event)"
        />
      </div>
      <YearField :course="course" />
      <div class="acts">
        <AppButton icon="bi bi-plus-lg" @click="board.another(course)">
          {{ t(`${KEY}.course.another`) }}
        </AppButton>
        <AppButton icon="bi bi-trash3" variant="danger" @click="board.erase()">
          {{ t(`${KEY}.course.remove`) }}
        </AppButton>
      </div>
      <AppButton v-if="others.length" block variant="quiet" @click="board.choose(others[0])">
        {{ counted(`${KEY}.course.others`, others.length) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { CATEGORIES, MAX_NAME } from '@/features/courses/lib/courseRules'
import { isBlank, nextCode } from '@/features/requirements/lib/drawing'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import YearField from '@/features/requirements/ui/components/board/YearField.vue'
import { codeText } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

/**
 * The card of a course added in the drawing: what it takes to be a course.
 * Its sections, teachers and syllabus are written on the courses page later.
 */
const KEY = 'pages.requirements.board'
const NAMES = [
  { name: 'name_ar', label: 'nameAr', ltr: false },
  { name: 'name_en', label: 'nameEn', ltr: true },
]
const HOURS = [
  { name: 'credit_hours', label: 'credits' },
  { name: 'required_hours', label: 'hours' },
]

const props = defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const board = useBoard()

const write = (field, value) => board.write(props.course.id, { [field]: value })
/** The drawing's own reasons, and whatever else the server says of a field. */
const REASONS = ['required', 'taken', 'hours']
const errorOf = (field) => {
  const reason = board.refused[props.course.id]?.[field]
  return reason && t(`${KEY}.course.errors.${REASONS.includes(reason) ? reason : 'invalid'}`)
}

// Just added, it waits for its code: the next one of its year, or another.
const code = ref(null)
onMounted(() => isBlank(props.course) && code.value.focus())
const next = computed(() => nextCode(board.drawing, props.course, board.among))
function useNext() {
  write('code', next.value)
  code.value.focus()
}

/** The others that lack something, to go on to. */
const others = computed(() => Object.keys(board.unfinished).filter((id) => id !== props.course.id))
</script>

<style scoped>
.hours {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--ot-s-3);
}

.acts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}
</style>

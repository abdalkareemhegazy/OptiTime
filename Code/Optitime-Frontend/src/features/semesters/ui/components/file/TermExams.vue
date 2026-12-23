<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.fields.exams`) }}</h3>
      <p class="ot-form__hint">{{ t(`${KEY}.periods.hint`) }}</p>
    </header>
    <TransitionGroup
      v-if="editor.draft.exam_periods.length"
      tag="ol"
      name="ot-list"
      class="ot-lines"
    >
      <ExamLine
        v-for="(period, index) in editor.draft.exam_periods"
        :key="period.key"
        :editor="editor"
        :index="index"
        :open="opened === period.key"
        :period="period"
        @toggle="opened = opened === period.key ? '' : period.key"
      />
    </TransitionGroup>
    <p v-else class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.fields.examsLater`) }}
    </p>
    <p v-if="editor.errors.exam_periods" class="ot-field__error">
      {{ editor.errors.exam_periods }}
    </p>

    <div
      v-if="editor.draft.exam_periods.length < MAX_EXAM_PERIODS"
      class="ot-presses"
      role="group"
      :aria-label="t(`${KEY}.periods.add`)"
    >
      <AppButton
        v-for="type in EXAM_TYPES"
        :key="type"
        icon="bi bi-plus-lg"
        size="small"
        @click="add(type)"
      >
        {{ t(`${KEY}.periods.types.${type}`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { EXAM_TYPES, MAX_EXAM_PERIODS } from '@/features/semesters/lib/examPeriods'
import ExamLine from '@/features/semesters/ui/components/file/ExamLine.vue'

/** A term's exam periods, a line each, earliest first; another of any kind added where they are listed. */
const KEY = 'pages.semestersManagement.editor'

const props = defineProps({
  /** The reactive object useSemesterEditor returns. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const opened = ref('')

/** A period added opens, to be checked. */
function add(type) {
  props.editor.addPeriod(type)
  opened.value = props.editor.draft.exam_periods.at(-1)?.key ?? ''
}
</script>
